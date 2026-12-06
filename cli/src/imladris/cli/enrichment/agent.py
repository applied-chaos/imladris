"""The Enrichment Agent (ADR 0018): look up, keep each response as Evidence, propose."""

import hashlib
import ipaddress
import json
import re
import tempfile
import time
from collections.abc import Callable, Sequence
from dataclasses import dataclass, field
from datetime import datetime, timedelta
from pathlib import Path
from typing import Any, NamedTuple

import httpx

from imladris.cli.client import fail
from imladris.cli.commands.evidence import _upload
from imladris.cli.enrichment.config import Config
from imladris.cli.enrichment.sources import DOMAIN, IP, SOURCES, AutonomousSystem, Source
from imladris.cli.output import State

REUSE_WINDOW = timedelta(days=7)
# Not routable on the internet: never sent to a third party.
_INTERNAL = [
    ipaddress.ip_network(n)
    for n in (
        "0.0.0.0/8", "10.0.0.0/8", "100.64.0.0/10", "127.0.0.0/8", "169.254.0.0/16",
        "172.16.0.0/12", "192.168.0.0/16", "224.0.0.0/4", "::/128", "::1/128", "fc00::/7",
        "fe80::/10", "ff00::/8",
    )
]  # fmt: skip


# RFC 6761 / 6762 / 7686 / 8375 special-use names plus the usual private-network suffixes.
_RESERVED_SUFFIXES = (
    "local", "localhost", "internal", "lan", "home", "corp", "intranet", "private",
    "home.arpa", "invalid", "test", "example", "example.com", "example.net", "example.org",
    "onion", "in-addr.arpa", "ip6.arpa",
)  # fmt: skip


@dataclass
class Report:
    lines: list[str] = field(default_factory=list)
    failed: bool = False
    verdicts: list[dict[str, Any]] = field(default_factory=list)
    evidence: list[str] = field(default_factory=list)
    exposures: list[str] = field(default_factory=list)
    import_code: str | None = None

    def note(self, line: str) -> None:
        self.lines.append(line)


def title_of(source: Source, observation: dict[str, Any]) -> str:
    return f"{source.label} lookup of {observation['name']} ({observation['code']})"


def _is_internal(value: str) -> bool:
    try:
        address = ipaddress.ip_address(value)
    except ValueError:
        return True
    return any(address in net for net in _INTERNAL if net.version == address.version)


def _is_internal_domain(value: str) -> bool:
    name = value.lower().rstrip(".")
    return "." not in name or any(
        name == suffix or name.endswith(f".{suffix}") for suffix in _RESERVED_SUFFIXES
    )


def ago(delta: timedelta) -> str:
    days = delta.days
    return f"{days} day{'s' if days != 1 else ''} ago" if days else "today"


class Prior(NamedTuple):
    code: str
    age: timedelta
    sha256: str
    status: str


def recent_evidence(evidence: Sequence[dict[str, Any]], now: datetime) -> dict[str, Prior]:
    """Title to the newest lookup Evidence still inside the reuse window."""
    found: dict[str, Prior] = {}
    for item in evidence:
        title, collected = item.get("title"), item.get("collected_at")
        if title is None or collected is None or item.get("status") == "failed":
            continue
        age = now - datetime.fromisoformat(collected)
        if age <= REUSE_WINDOW and (title not in found or age < found[title].age):
            found[title] = Prior(item["code"], age, item["sha256"], item["status"])
    return found


def _decision(source: Source, obs: dict[str, Any], config: Config) -> str | None:
    """Why this lookup must not happen, or None when it may (RED is filtered before this)."""
    if obs["pap"] == "AMBER" and not source.passive:
        return "PAP AMBER allows passive sources only"
    if source.needs_key and not config.sources[source.name].key:
        return "no key configured"
    return None


@dataclass(frozen=True)
class Upload:
    st: State
    incident: str
    timeout: int


def keep_evidence(
    up: Upload,
    *,
    title: str,
    url: str,
    label: str,
    filename: str,
    obs: dict[str, Any],
    passive: bool,
    content: bytes,
) -> str:
    """Upload a response as Evidence by whichever path the server names, and wait for it."""
    st, incident, timeout = up.st, up.incident, up.timeout
    pap = obs["pap"]
    fields = {
        "title": title,
        "type": "command_output",
        "description": f"Response of {url} to the Enrichment Agent",
        "source_system": label,
        "collection_method": f"HTTP lookup by imladris enrich under PAP {pap}",
        "collected_at": st.now().isoformat(),
        "custody_note": (
            f"Looked up for {obs['code']} under PAP {pap} "
            f"({'passive' if passive else 'active'} source)."
        ),
    }
    with tempfile.TemporaryDirectory() as tmp:
        path = Path(tmp) / filename
        path.write_bytes(content)
        item = _upload(st, incident, path, fields)
    deadline = time.monotonic() + timeout
    while item["status"] != "registered":
        if item["status"] == "failed" or time.monotonic() >= deadline:
            fail(f"{item['code']} is {item['status']} and cannot be cited")
        st.sleep(1)
        item = st.api.get(f"/incidents/{incident}/evidence/{item['code']}")
    return str(item["code"])


def run(
    st: State,
    incident: str,
    config: Config,
    lookup: httpx.Client,
    *,
    observations: Sequence[str],
    sources: Sequence[str],
    refresh: bool,
    timeout: int,
    on_import: Callable[[dict[str, Any]], dict[str, Any]],
) -> Report:
    report = Report()
    everything: list[dict[str, Any]] = st.api.get(f"/incidents/{incident}/observations")
    wanted = [o for o in everything if not observations or o["code"] in observations]
    recent = (
        {} if refresh else recent_evidence(st.api.get(f"/incidents/{incident}/evidence"), st.now())
    )
    chosen = [
        s for n, s in SOURCES.items() if (n in sources if sources else config.sources[n].enabled)
    ]
    records: list[dict[str, Any]] = []
    job = _Job(st, incident, config, lookup, recent, report, records, timeout)
    try:
        for obs in wanted:
            if obs["kind"] not in (IP, DOMAIN) or obs.get("merged_into"):
                continue
            if obs["kind"] == IP and _is_internal(obs["name"]):
                report.note(f"{obs['code']}: private address, not looked up")
                continue
            if obs["kind"] == DOMAIN and _is_internal_domain(obs["name"]):
                report.note(f"{obs['code']}: internal or reserved domain name, not looked up")
                continue
            if obs["pap"] == "RED":
                report.note(f"{obs['code']}: PAP RED, not looked up")
                continue
            for source in (s for s in chosen if obs["kind"] in s.kinds):
                job.one(source, obs)
    finally:
        if records:
            result = on_import(
                {"bundle_version": "2.1", "source": "imladris enrich", "records": records}
            )
            report.import_code = result["code"]
    return report


@dataclass
class _Job:
    st: State
    incident: str
    config: Config
    lookup: httpx.Client
    recent: dict[str, Prior]
    report: Report
    records: list[dict[str, Any]]
    timeout: int
    _cited: set[str] | None = None

    def cited(self) -> set[str]:
        """Evidence a Verdict or Relationship already cites, whoever proposed it, whatever came."""
        if self._cited is None:
            claims = [
                *self.st.api.get(f"/incidents/{self.incident}/verdicts"),
                *self.st.api.get(f"/incidents/{self.incident}/relationships"),
            ]
            self._cited = {c["evidence"] for v in claims for c in v["citations"]}
        return self._cited

    def one(self, source: Source, obs: dict[str, Any]) -> None:
        code = obs["code"]
        why = _decision(source, obs, self.config)
        if why is not None:
            self.report.note(f"{code}, {source.label}: {why}")
            return
        prior = self.recent.get(title_of(source, obs))
        if prior is not None:
            self._reuse(source, obs, prior)
        else:
            self._look_up(source, obs)

    def _reuse(self, source: Source, obs: dict[str, Any], prior: Prior) -> None:
        note = f"{obs['code']}, {source.label}: looked up {ago(prior.age)} ({prior.code})"
        if not source.proposes or prior.status != "registered" or prior.code in self.cited():
            self.report.note(note)
            return
        content = self.st.api.download(f"/incidents/{self.incident}/evidence/{prior.code}/content")
        if hashlib.sha256(content).hexdigest() != prior.sha256:
            self.report.failed = True
            self.report.note(f"{note}; content does not match its hash, not proposed")
            return
        self.report.note(f"{note}; not yet cited by a Verdict or Relationship")
        self._propose(source, obs, prior.code, content)

    def _look_up(self, source: Source, obs: dict[str, Any]) -> None:
        code = obs["code"]
        spec = source.request(obs["kind"], obs["name"], self.config.sources[source.name].key)
        try:
            response = self.lookup.get(spec.url, headers=spec.headers, params=spec.params)
        except httpx.HTTPError as exc:
            self.report.failed = True
            self.report.note(f"{code}, {source.label}: lookup failed ({type(exc).__name__})")
            return
        ok = response.status_code == 200 or (source.answers_404 and response.status_code == 404)
        if not ok:
            self.report.failed = True
            self.report.note(f"{code}, {source.label}: lookup failed ({response.status_code})")
            return
        evidence = self._keep(source, obs, spec.url, response.content)
        self.report.evidence.append(evidence)
        self._propose(source, obs, evidence, response.content)

    def _keep(self, source: Source, obs: dict[str, Any], url: str, content: bytes) -> str:
        return keep_evidence(
            Upload(self.st, self.incident, self.timeout),
            title=title_of(source, obs),
            url=url,
            label=source.label,
            filename=f"{source.name}-{obs['code']}.json",
            obs=obs,
            passive=source.passive,
            content=content,
        )

    def _propose(self, source: Source, obs: dict[str, Any], evidence: str, content: bytes) -> None:
        code = obs["code"]
        sha = hashlib.sha256(content).hexdigest()
        body = _json(content)
        assessment = source.judge(body, self.config.thresholds.get(source.name, {}))
        if assessment.verdict is None:
            self.report.note(
                f"{code}, {source.label}: {assessment.summary}; nothing to propose ({evidence})"
            )
        else:
            self.report.note(
                f"{code}, {source.label}: {assessment.summary}; "
                f"proposing {assessment.verdict} ({evidence})"
            )
            record = {
                "type": "verdict",
                "id": _bundle_id(source.name, code, sha),
                "observation": code,
                "verdict": assessment.verdict,
                "citations": [_citation(evidence, sha, assessment.summary)],
            }
            self.records.append(record)
            self.report.verdicts.append(record)
        if source.autonomous_system is not None and obs["kind"] == IP:
            found = source.autonomous_system(body)
            if found is not None:
                self._propose_as(source, code, evidence, sha, found)

    def _propose_as(
        self, source: Source, code: str, evidence: str, sha: str, found: AutonomousSystem
    ) -> None:
        local = f"enr_as{found.number}"
        data: dict[str, Any] = {"kind": "autonomous_system", "number": found.number}
        if found.name:
            data["name"] = found.name
        if found.rir:
            data["rir"] = found.rir
        if not any(r["id"] == local for r in self.records):
            self.records.append({"type": "observation", "id": local, "data": data})
        excerpt = f"{source.label}: {code} originates from AS{found.number}"
        self.report.note(
            f"{code}, {source.label}: proposing belongs-to AS{found.number} ({evidence})"
        )
        self.records.append(
            {
                "type": "relationship",
                "id": _bundle_id(source.name, code, sha, f"as{found.number}"),
                "relationship_type": "belongs-to",
                "source": code,
                "target": local,
                "citations": [_citation(evidence, sha, excerpt)],
            }
        )


def _bundle_id(source: str, code: str, sha: str, *extra: str) -> str:
    return re.sub(r"\W", "_", "_".join(["enr", source, code, *extra, sha[:8]])).lower()


def _citation(evidence: str, sha: str, excerpt: str) -> dict[str, str]:
    return {"evidence": evidence, "sha256": sha, "stance": "supports", "excerpt": excerpt}


def _json(content: bytes) -> dict[str, Any]:
    try:
        parsed = json.loads(content)
    except ValueError:
        return {}
    return parsed if isinstance(parsed, dict) else {}
