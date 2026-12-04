"""The Enrichment Agent (ADR 0018): look up, keep each response as Evidence, propose."""

import hashlib
import io
import ipaddress
import json
import re
from collections.abc import Callable, Sequence
from dataclasses import dataclass, field
from datetime import datetime, timedelta
from typing import Any

import httpx

from imladris.cli.enrichment.config import Config
from imladris.cli.enrichment.sources import DOMAIN, IP, SOURCES, Source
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
_EVIDENCE_PATH = "/incidents/{incident}/evidence"


@dataclass
class Report:
    lines: list[str] = field(default_factory=list)
    failed: bool = False
    verdicts: list[dict[str, Any]] = field(default_factory=list)
    evidence: list[str] = field(default_factory=list)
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


def _age(delta: timedelta) -> str:
    days = delta.days
    return f"{days} day{'s' if days != 1 else ''} ago" if days else "today"


def _recent(evidence: Sequence[dict[str, Any]], now: datetime) -> dict[str, tuple[str, timedelta]]:
    """Title to (code, age) of the Incident's lookups still inside the reuse window."""
    found: dict[str, tuple[str, timedelta]] = {}
    for item in evidence:
        title, collected = item.get("title"), item.get("collected_at")
        if title is None or collected is None or item.get("status") == "failed":
            continue
        age = now - datetime.fromisoformat(collected)
        if age <= REUSE_WINDOW and (title not in found or age < found[title][1]):
            found[title] = (item["code"], age)
    return found


def _decision(source: Source, obs: dict[str, Any], config: Config) -> str | None:
    """Why this lookup must not happen, or None when it may (RED is filtered before this)."""
    if obs["pap"] == "AMBER" and not source.passive:
        return "PAP AMBER allows passive sources only"
    if source.needs_key and not config.sources[source.name].key:
        return "no key configured"
    return None


def run(
    st: State,
    incident: str,
    config: Config,
    lookup: httpx.Client,
    *,
    observations: Sequence[str],
    sources: Sequence[str],
    refresh: bool,
    on_import: Callable[[dict[str, Any]], dict[str, Any]],
) -> Report:
    report = Report()
    everything: list[dict[str, Any]] = st.api.get(f"/incidents/{incident}/observations")
    wanted = [o for o in everything if not observations or o["code"] in observations]
    recent = {} if refresh else _recent(st.api.get(f"/incidents/{incident}/evidence"), st.now())
    chosen = [
        s for n, s in SOURCES.items() if (n in sources if sources else config.sources[n].enabled)
    ]
    records: list[dict[str, Any]] = []
    try:
        for obs in wanted:
            if obs["kind"] not in (IP, DOMAIN) or obs.get("merged_into"):
                continue
            if obs["kind"] == IP and _is_internal(obs["name"]):
                report.note(f"{obs['code']}: private address, not looked up")
                continue
            if obs["pap"] == "RED":
                report.note(f"{obs['code']}: PAP RED, not looked up")
                continue
            for source in (s for s in chosen if obs["kind"] in s.kinds):
                _one(st, incident, config, lookup, source, obs, recent, report, records)
    finally:
        if records:
            result = on_import(
                {"bundle_version": "2.0", "source": "imladris enrich", "records": records}
            )
            report.import_code = result["code"]
    return report


def _one(
    st: State,
    incident: str,
    config: Config,
    lookup: httpx.Client,
    source: Source,
    obs: dict[str, Any],
    recent: dict[str, tuple[str, timedelta]],
    report: Report,
    records: list[dict[str, Any]],
) -> None:
    code = obs["code"]
    why = _decision(source, obs, config)
    if why is not None:
        report.note(f"{code}, {source.label}: {why}")
        return
    title = title_of(source, obs)
    if title in recent:
        evidence_code, age = recent[title]
        report.note(f"{code}, {source.label}: looked up {_age(age)} ({evidence_code})")
        return
    spec = source.request(obs["kind"], obs["name"], config.sources[source.name].key)
    try:
        response = lookup.get(spec.url, headers=spec.headers, params=spec.params)
    except httpx.HTTPError as exc:
        report.failed = True
        report.note(f"{code}, {source.label}: lookup failed ({type(exc).__name__})")
        return
    answered = response.status_code == 200 or (source.answers_404 and response.status_code == 404)
    if not answered:
        report.failed = True
        report.note(f"{code}, {source.label}: lookup failed ({response.status_code})")
        return
    content = response.content
    sha = hashlib.sha256(content).hexdigest()
    pap = obs["pap"]
    created = st.api.upload(
        _EVIDENCE_PATH.format(incident=incident),
        {
            "title": title,
            "type": "command_output",
            "description": f"Response of {spec.url} to the Enrichment Agent",
            "source_system": source.label,
            "collection_method": f"HTTP lookup by imladris enrich under PAP {pap}",
            "collected_at": st.now().isoformat(),
            "sha256": sha,
            "custody_note": (
                f"Looked up for {code} under PAP {pap} "
                f"({'passive' if source.passive else 'active'} source)."
            ),
        },
        f"{source.name}-{code}.json",
        io.BytesIO(content),
    )
    report.evidence.append(created["code"])
    assessment = source.judge(_json(content), config.thresholds.get(source.name, {}))
    if assessment.verdict is None:
        report.note(
            f"{code}, {source.label}: {assessment.summary}; nothing to propose ({created['code']})"
        )
        return
    report.note(
        f"{code}, {source.label}: {assessment.summary}; "
        f"proposing {assessment.verdict} ({created['code']})"
    )
    record = {
        "type": "verdict",
        "id": re.sub(r"\W", "_", f"enr_{source.name}_{code}_{sha[:8]}").lower(),
        "observation": code,
        "verdict": assessment.verdict,
        "citations": [
            {
                "evidence": created["code"],
                "sha256": sha,
                "stance": "supports",
                "excerpt": assessment.summary,
            }
        ],
    }
    records.append(record)
    report.verdicts.append(record)


def _json(content: bytes) -> dict[str, Any]:
    try:
        parsed = json.loads(content)
    except ValueError:
        return {}
    return parsed if isinstance(parsed, dict) else {}
