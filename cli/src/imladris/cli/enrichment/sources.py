"""The third-party lookups of the Enrichment Agent (ADR 0018): request, and judge by threshold."""

from collections.abc import Callable, Mapping
from dataclasses import dataclass, field
from typing import Any
from urllib.parse import quote

IP = "ip_address"
DOMAIN = "domain_name"

MALICIOUS = "malicious"
SUSPICIOUS = "suspicious"

Thresholds = Mapping[str, Any]

DEFAULT_THRESHOLDS: dict[str, dict[str, Any]] = {
    "abuseipdb": {"malicious": 75, "suspicious": 25},
    "greynoise": {"suspicious_noise": False},
    "internetdb": {
        "malicious_tags": ["malware", "c2"],
        "suspicious_tags": ["compromised", "doppelganger"],
    },
    "virustotal": {"malicious": 5, "suspicious": 1},
}

# Not an IP/domain source: `enrich software` (ADR 0034) uses it, so it is not in SOURCES.
NVD = "nvd"


@dataclass(frozen=True)
class NvdThresholds:
    """Exposure confidence: `direct` for a plain match, `platform` when a platform is required."""

    direct: int = 70
    platform: int = 40


@dataclass(frozen=True)
class Lookup:
    url: str
    headers: dict[str, str] = field(default_factory=dict)
    params: dict[str, str] = field(default_factory=dict)


@dataclass(frozen=True)
class Assessment:
    """What a response says: a one-line summary, and a verdict only when a threshold is met."""

    summary: str
    verdict: str | None = None


@dataclass(frozen=True)
class AutonomousSystem:
    number: int
    name: str
    rir: str


@dataclass(frozen=True)
class Source:
    name: str
    label: str
    passive: bool
    kinds: frozenset[str]
    request: Callable[[str, str, str | None], Lookup]
    judge: Callable[[dict[str, Any], Thresholds], Assessment]
    needs_key: bool = False
    default_enabled: bool = True
    # A 404 that carries a body is an answer ("not observed"), not a failure.
    answers_404: bool = False
    # Whether a response can meet a threshold; others are kept as Evidence only.
    proposes: bool = False
    autonomous_system: Callable[[dict[str, Any]], AutonomousSystem | None] | None = None


def _rdap(kind: str, value: str, _key: str | None) -> Lookup:
    path = "ip" if kind == IP else "domain"
    return Lookup(
        f"https://rdap.org/{path}/{quote(value, safe=':')}", {"Accept": "application/rdap+json"}
    )


def _judge_rdap(body: dict[str, Any], _t: Thresholds) -> Assessment:
    name = body.get("name") or body.get("ldhName") or body.get("handle") or "registration found"
    country = body.get("country")
    return Assessment(f"RDAP: {name}" + (f" ({country})" if country else ""))


_RIRS = {
    "whois.arin.net": "ARIN",
    "whois.ripe.net": "RIPE NCC",
    "whois.apnic.net": "APNIC",
    "whois.lacnic.net": "LACNIC",
    "whois.afrinic.net": "AFRINIC",
}


def _rdap_as(body: dict[str, Any]) -> AutonomousSystem | None:
    """The origin AS ARIN lists for the network; other registries' RDAP does not carry one."""
    numbers = body.get("arin_originas0_originautnums")
    if not isinstance(numbers, list):
        return None
    for n in numbers:
        if isinstance(n, int) and not isinstance(n, bool) and 0 < n <= 4294967295:
            return AutonomousSystem(n, "", _RIRS.get(str(body.get("port43", "")).lower(), ""))
    return None


def _internetdb(_kind: str, value: str, _key: str | None) -> Lookup:
    return Lookup(f"https://internetdb.shodan.io/{quote(value, safe=':')}")


def _judge_internetdb(body: dict[str, Any], t: Thresholds) -> Assessment:
    if "ports" not in body:
        return Assessment("Shodan InternetDB has no information")
    tags = [str(x) for x in body.get("tags", [])]
    ports = body.get("ports", [])
    summary = f"InternetDB: {len(ports)} open ports, tags {', '.join(tags) or 'none'}"
    if set(tags) & set(t["malicious_tags"]):
        return Assessment(summary, MALICIOUS)
    if set(tags) & set(t["suspicious_tags"]):
        return Assessment(summary, SUSPICIOUS)
    return Assessment(summary)


def _mnemonic(_kind: str, value: str, _key: str | None) -> Lookup:
    return Lookup(
        f"https://api.mnemonic.no/pdns/v3/{quote(value, safe=':')}", {"Accept": "application/json"}
    )


def _judge_mnemonic(body: dict[str, Any], _t: Thresholds) -> Assessment:
    return Assessment(f"Mnemonic passive DNS: {len(body.get('data', []))} records")


def _abuseipdb(_kind: str, value: str, key: str | None) -> Lookup:
    return Lookup(
        "https://api.abuseipdb.com/api/v2/check",
        {"Key": key or "", "Accept": "application/json"},
        {"ipAddress": value, "maxAgeInDays": "90"},
    )


def _judge_abuseipdb(body: dict[str, Any], t: Thresholds) -> Assessment:
    data = body.get("data", {})
    score = int(data.get("abuseConfidenceScore", 0))
    summary = f"AbuseIPDB: confidence {score}% from {data.get('totalReports', 0)} reports"
    if score >= t["malicious"]:
        return Assessment(summary, MALICIOUS)
    if score >= t["suspicious"]:
        return Assessment(summary, SUSPICIOUS)
    return Assessment(summary)


def _greynoise(_kind: str, value: str, key: str | None) -> Lookup:
    headers = {"Accept": "application/json"}
    if key:
        headers["key"] = key
    return Lookup(f"https://api.greynoise.io/v3/community/{quote(value, safe=':')}", headers)


def _judge_greynoise(body: dict[str, Any], t: Thresholds) -> Assessment:
    classification = body.get("classification") or "not observed"
    summary = f"GreyNoise Community: {classification}, noise {bool(body.get('noise'))}"
    if classification == "malicious":
        return Assessment(summary, MALICIOUS)
    if t["suspicious_noise"] and body.get("noise") and classification != "benign":
        return Assessment(summary, SUSPICIOUS)
    return Assessment(summary)


def _virustotal(kind: str, value: str, key: str | None) -> Lookup:
    path = "ip_addresses" if kind == IP else "domains"
    return Lookup(
        f"https://www.virustotal.com/api/v3/{path}/{quote(value, safe=':')}",
        {"x-apikey": key or "", "Accept": "application/json"},
    )


def _judge_virustotal(body: dict[str, Any], t: Thresholds) -> Assessment:
    stats = body.get("data", {}).get("attributes", {}).get("last_analysis_stats", {})
    bad, doubtful = int(stats.get("malicious", 0)), int(stats.get("suspicious", 0))
    summary = f"VirusTotal: {bad} engines malicious, {doubtful} suspicious"
    if bad >= t["malicious"]:
        return Assessment(summary, MALICIOUS)
    if bad + doubtful >= t["suspicious"]:
        return Assessment(summary, SUSPICIOUS)
    return Assessment(summary)


BOTH = frozenset({IP, DOMAIN})
ONLY_IP = frozenset({IP})

# Passive sources answer from data they already hold; the others log who asked about what.
SOURCES: dict[str, Source] = {
    s.name: s
    for s in (
        Source(
            "rdap",
            "RDAP",
            True,
            BOTH,
            _rdap,
            _judge_rdap,
            proposes=True,
            autonomous_system=_rdap_as,
        ),
        Source(
            "internetdb",
            "Shodan InternetDB",
            True,
            ONLY_IP,
            _internetdb,
            _judge_internetdb,
            answers_404=True,
            proposes=True,
        ),
        Source("mnemonic", "Mnemonic passive DNS", True, BOTH, _mnemonic, _judge_mnemonic),
        Source(
            "abuseipdb",
            "AbuseIPDB",
            False,
            ONLY_IP,
            _abuseipdb,
            _judge_abuseipdb,
            needs_key=True,
            proposes=True,
        ),
        Source(
            "greynoise",
            "GreyNoise Community",
            False,
            ONLY_IP,
            _greynoise,
            _judge_greynoise,
            answers_404=True,
            proposes=True,
        ),
        Source(
            "virustotal",
            "VirusTotal",
            False,
            BOTH,
            _virustotal,
            _judge_virustotal,
            needs_key=True,
            default_enabled=False,
            proposes=True,
        ),
    )
}

VIRUSTOTAL_TERMS = (
    "VirusTotal's public API terms restrict business use; "
    "use it only with a licence that allows it."
)
