"""Match Software CPEs against NVD and propose Exposures (ADR 0034)."""

import hashlib
import json
import re
from collections.abc import Callable, Sequence
from dataclasses import dataclass
from typing import Any
from urllib.parse import quote

import httpx

from imladris.cli.enrichment.agent import Prior, Report, Upload, ago, keep_evidence, recent_evidence
from imladris.cli.enrichment.config import Config
from imladris.cli.enrichment.sources import NVD, NvdThresholds
from imladris.cli.output import State

NVD_URL = "https://services.nvd.nist.gov/rest/json/cves/2.0"
LABEL = "NVD"
# NVD allows 5 requests per 30 seconds, 50 with a key.
_WINDOW_SECONDS = 30
_PER_WINDOW = {False: 5, True: 50}
_UNESCAPED_COLON = re.compile(r"(?<!\\):")


def title_of(cpe: str, code: str) -> str:
    return f"NVD lookup of {cpe} ({code})"


def _cpe_parts(cpe: str) -> list[str]:
    return _UNESCAPED_COLON.split(cpe.lower())


def _concrete_version(cpe: str) -> bool:
    parts = _cpe_parts(cpe)
    return len(parts) > 5 and parts[5] not in ("", "*", "-")


def _product(criteria: str) -> tuple[str, ...]:
    return tuple(_cpe_parts(criteria)[3:5])


@dataclass(frozen=True)
class Match:
    cve: str
    confidence: int


def _confidence(cve: dict[str, Any], cpe: str, thresholds: NvdThresholds) -> int:
    """NVD marks a required platform `vulnerable: false`; no such entry makes a match direct."""
    for configuration in cve.get("configurations", []):
        entries = [m for node in configuration.get("nodes", []) for m in node.get("cpeMatch", [])]
        if any(not m.get("vulnerable") for m in entries):
            continue
        if any(_product(m["criteria"]) == _product(cpe) for m in entries):
            return thresholds.direct
    return thresholds.platform


def matches(content: bytes, cpe: str, config: Config) -> list[Match]:
    """Matches in a stored NVD response, `Rejected` CVEs dropped."""
    try:
        parsed = json.loads(content)
    except ValueError:
        return []
    found = []
    for item in parsed.get("vulnerabilities", []) if isinstance(parsed, dict) else []:
        cve = item["cve"]
        if cve.get("vulnStatus") != "Rejected":
            found.append(Match(cve["id"], _confidence(cve, cpe, config.nvd)))
    return found


class LookupFailedError(Exception):
    pass


@dataclass
class _Run:
    st: State
    incident: str
    config: Config
    lookup: httpx.Client
    report: Report
    records: list[dict[str, Any]]
    existing: set[tuple[str, str]]
    timeout: int
    requests: int = 0

    def fetch(self, cpe: str) -> bytes:
        """All pages of NVD's answer for one CPE as one document."""
        key = self.config.sources[NVD].key
        headers = {"apiKey": key} if key else {}
        pages: list[dict[str, Any]] = []
        raw = b""
        start = 0
        while True:
            if self.requests:
                self.st.sleep(_WINDOW_SECONDS / _PER_WINDOW[bool(key)])
            self.requests += 1
            url = f"{NVD_URL}?cpeName={quote(cpe, safe=':*')}&isVulnerable"
            if start:
                url += f"&startIndex={start}"
            try:
                response = self.lookup.get(url, headers=headers)
            except httpx.HTTPError as exc:
                raise LookupFailedError(type(exc).__name__) from exc
            if response.status_code != 200:
                raise LookupFailedError(str(response.status_code))
            page, raw = response.json(), response.content
            pages.append(page)
            start += len(page.get("vulnerabilities", []))
            if not page.get("vulnerabilities") or start >= page.get("totalResults", 0):
                break
        if len(pages) == 1:
            return raw
        merged = {**pages[0], "vulnerabilities": [v for p in pages for v in p["vulnerabilities"]]}
        return json.dumps(merged, sort_keys=True).encode()


def run(
    st: State,
    incident: str,
    config: Config,
    lookup: httpx.Client,
    *,
    observations: Sequence[str],
    refresh: bool,
    timeout: int,
    on_import: Callable[[dict[str, Any]], dict[str, Any]],
) -> Report:
    report = Report()
    everything: list[dict[str, Any]] = st.api.get(f"/incidents/{incident}/observations")
    existing = {
        (o["attributes"]["target"], o["attributes"]["vulnerability"])
        for o in everything
        if o["kind"] == "exposure" and not o.get("merged_into")
    }
    recent = (
        {} if refresh else recent_evidence(st.api.get(f"/incidents/{incident}/evidence"), st.now())
    )
    job = _Run(st, incident, config, lookup, report, [], existing, timeout)
    try:
        for obs in everything:
            if obs["kind"] != "software" or obs.get("merged_into"):
                continue
            if observations and obs["code"] not in observations:
                continue
            _one(job, obs, recent)
    finally:
        if job.records:
            result = on_import(
                {
                    "bundle_version": "2.0",
                    "source": "imladris enrich software",
                    "records": job.records,
                }
            )
            report.import_code = result["code"]
    return report


def _one(job: _Run, obs: dict[str, Any], recent: dict[str, Prior]) -> None:
    code, report = obs["code"], job.report
    cpe = (obs.get("attributes") or {}).get("cpe")
    if not cpe:
        report.note(f"{code}: no CPE, not checked")
        return
    if not _concrete_version(cpe):
        report.note(f"{code}: CPE has no concrete version, not checked")
        return
    if obs["pap"] == "RED":
        report.note(f"{code}: PAP RED, not looked up")
        return
    prior = recent.get(title_of(cpe, code))
    if prior is not None:
        content = _reuse(job, code, prior)
        evidence, sha = prior.code, prior.sha256
    else:
        try:
            content = job.fetch(cpe)
        except LookupFailedError as exc:
            report.failed = True
            report.note(f"{code}, {LABEL}: lookup failed ({exc})")
            return
        evidence = keep_evidence(
            Upload(job.st, job.incident, job.timeout),
            title=title_of(cpe, code),
            url=NVD_URL,
            label=LABEL,
            filename=f"nvd-{code}.json",
            obs=obs,
            passive=True,
            content=content,
        )
        sha = hashlib.sha256(content).hexdigest()
        report.evidence.append(evidence)
    if content is None:
        return
    new = [m for m in matches(content, cpe, job.config) if (code, m.cve) not in job.existing]
    report.note(f"{code}, {LABEL}: {len(new)} new matching CVEs ({evidence})")
    for match in new:
        cve = match.cve
        bundle_id = re.sub(r"\W", "_", f"enr_nvd_{code}_{cve}").lower()
        record = {
            "type": "observation",
            "id": bundle_id,
            "data": {
                "kind": "exposure",
                "target": code,
                "vulnerability": cve,
                "status": "suspected",
                "confidence": match.confidence,
            },
            "citations": [
                {
                    "evidence": evidence,
                    "sha256": sha,
                    "stance": "supports",
                    "locator": cve,
                    "excerpt": f"NVD lists {cve} as applying to {cpe}",
                }
            ],
        }
        job.records.append(record)
        report.exposures.append(bundle_id)


def _reuse(job: _Run, code: str, prior: Prior) -> bytes | None:
    note = f"{code}, {LABEL}: looked up {ago(prior.age)} ({prior.code})"
    if prior.status != "registered":
        job.report.note(note)
        return None
    content = job.st.api.download(f"/incidents/{job.incident}/evidence/{prior.code}/content")
    if hashlib.sha256(content).hexdigest() != prior.sha256:
        job.report.failed = True
        job.report.note(f"{note}; content does not match its hash, not proposed")
        return None
    job.report.note(note)
    return content
