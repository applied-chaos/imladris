"""CISA KEV catalogue to a STIX 2.1 bundle of Vulnerabilities for Reference Data (ADR 0011).

`app/ReferenceData/Sources/KevCatalogue.php` does the same on the server; both must produce
`tests/Fixtures/reference/kev-sample.stix.json` from `kev-sample.json`.
"""

import json
import re
import uuid
from typing import Any

STIX_NAMESPACE = uuid.UUID("00abedb4-aa42-466c-9c01-fed23315a9b7")
NAMESPACE = uuid.uuid5(STIX_NAMESPACE, "imladris")
CATALOGUE_URL = "https://www.cisa.gov/known-exploited-vulnerabilities-catalog"
_CVE = re.compile(r"^CVE-\d{4}-\d{4,}$")


class KevError(Exception):
    pass


def _id(kind: str, key: str) -> str:
    return f"{kind}--{uuid.uuid5(NAMESPACE, f'{kind}|{key}')}"


def _text(entry: dict[str, Any], key: str) -> str:
    value = entry.get(key)
    return value.strip() if isinstance(value, str) else ""


def _vulnerability(entry: dict[str, Any]) -> dict[str, Any] | None:
    cve = _text(entry, "cveID").upper()
    if not _CVE.match(cve):
        return None
    added = _text(entry, "dateAdded")
    timestamp = (
        f"{added}T00:00:00.000Z"
        if re.match(r"^\d{4}-\d{2}-\d{2}$", added)
        else "1970-01-01T00:00:00.000Z"
    )
    product = " ".join(p for p in (_text(entry, "vendorProject"), _text(entry, "product")) if p)
    facts = [f"Added to the CISA KEV catalogue on {added}." if added else ""]
    if ransomware := _text(entry, "knownRansomwareCampaignUse"):
        facts.append(f"Known ransomware campaign use: {ransomware}.")
    description = "\n\n".join(
        p
        for p in (
            _text(entry, "vulnerabilityName"),
            _text(entry, "shortDescription"),
            " ".join(f for f in facts if f),
        )
        if p
    )
    return {
        "type": "vulnerability",
        "spec_version": "2.1",
        "id": _id("vulnerability", cve),
        "created": timestamp,
        "modified": timestamp,
        "name": cve,
        "description": description,
        "external_references": [
            {
                "source_name": "cve",
                "external_id": cve,
                "url": f"https://www.cve.org/CVERecord?id={cve}",
            },
            {"source_name": "cisa-kev", "url": CATALOGUE_URL},
        ],
        **({"products": [product]} if product else {}),
    }


def convert(raw: bytes) -> dict[str, Any]:
    try:
        catalogue = json.loads(raw)
    except ValueError as exc:
        raise KevError(f"Not valid JSON: {exc}") from exc
    entries = catalogue.get("vulnerabilities") if isinstance(catalogue, dict) else None
    if not isinstance(entries, list):
        raise KevError("This is not the CISA KEV catalogue (no vulnerabilities list)")
    objects = [v for e in entries if isinstance(e, dict) and (v := _vulnerability(e)) is not None]
    version = (
        catalogue.get("catalogVersion") if isinstance(catalogue.get("catalogVersion"), str) else ""
    )
    return {"type": "bundle", "id": _id("bundle", f"cisa-kev|{version}"), "objects": objects}
