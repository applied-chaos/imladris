"""`imladris enrich`: the Enrichment Agent (ADR 0018) with the lookup services faked at HTTP."""

import hashlib
import json
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import Any

import httpx
import pytest
from jsonschema import Draft202012Validator
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.commands import imports as imports_command
from imladris.cli.main import app
from imladris.cli.output import State

DATA = Path(__file__).parent / "data" / "enrichment"
SCHEMA = json.loads(
    (Path(__file__).parents[2] / "resources/schemas/import-bundle.schema.json").read_text()
)
NOW = datetime(2026, 12, 4, 12, 0, tzinfo=UTC)
IP = "198.51.100.7"
EVIL = "evil.example.org"


def body(name: str) -> bytes:
    return (DATA / name).read_bytes()


def observation(
    code: str, kind: str, name: str, pap: str = "AMBER", **extra: Any
) -> dict[str, Any]:
    return {"code": code, "kind": kind, "name": name, "pap": pap, "merged_into": None, **extra}


def evidence_item(
    code: str, source: str, title: str, age: timedelta, status: str = "registered"
) -> dict[str, Any]:
    return {
        "code": code,
        "view": "full",
        "source_system": source,
        "title": title,
        "status": status,
        "collected_at": (NOW - age).isoformat(),
        "sha256": "ab" * 32,
    }


class World:
    """The imladris API and the lookup services, both answered in memory."""

    def __init__(
        self,
        observations: list[dict[str, Any]],
        services: dict[str, tuple[int, bytes]],
        evidence: list[dict[str, Any]] | None = None,
    ) -> None:
        self.observations = observations
        self.services = services
        self.evidence = evidence or []
        self.lookups: list[httpx.Request] = []
        self.uploads: list[httpx.Request] = []
        self.bundles: list[dict[str, Any]] = []
        self.api_requests: list[httpx.Request] = []

    def lookup(self, request: httpx.Request) -> httpx.Response:
        self.lookups.append(request)
        status, content = self.services[request.url.host]
        return httpx.Response(status, content=content)

    def imladris(self, request: httpx.Request) -> httpx.Response:
        self.api_requests.append(request)
        path, method = request.url.path, request.method
        if method == "GET" and path.endswith("/observations"):
            return httpx.Response(200, json=self.observations)
        if method == "GET" and path.endswith("/evidence"):
            return httpx.Response(200, json=self.evidence)
        if method == "POST" and path.endswith("/evidence"):
            self.uploads.append(request)
            code = f"EV-{len(self.evidence) + 1:03d}"
            sha = hashlib.sha256(request.content).hexdigest()
            self.evidence.append(evidence_item(code, "x", "x", timedelta(0)))
            return httpx.Response(201, json={"code": code, "status": "registered", "sha256": sha})
        if method == "POST" and path.endswith("/imports"):
            self.bundles.append(json.loads(request.content))
            return httpx.Response(
                201,
                json={
                    "batch": {"code": f"IM-{len(self.bundles):03d}", "status": "succeeded"},
                    "already_imported": False,
                },
            )
        return httpx.Response(404, json={"message": f"unexpected {method} {path}"})

    def run(self, tmp_path: Path, *args: str, config: str = "") -> tuple[int, str]:
        cfg = tmp_path / "enrichment.yaml"
        cfg.write_text(config)
        state = State(
            api_factory=lambda *_: CliApi(
                httpx.Client(transport=httpx.MockTransport(self.imladris), base_url="http://t")
            ),
            lookup_factory=lambda: httpx.Client(transport=httpx.MockTransport(self.lookup)),
            now=lambda: NOW,
        )
        result = CliRunner().invoke(
            app, ["enrich", "run", "INC-0001", "--config", str(cfg), *args], obj=state
        )
        return result.exit_code, result.output

    def verdicts(self) -> list[dict[str, Any]]:
        return [r for b in self.bundles for r in b["records"] if r["type"] == "verdict"]

    def uploaded_sources(self) -> list[str]:
        return sorted(u.url.path for u in self.uploads)


FREE = {
    "rdap.org": (200, body("rdap_ip.json")),
    "internetdb.shodan.io": (200, body("internetdb.json")),
    "api.mnemonic.no": (200, body("mnemonic.json")),
    "api.greynoise.io": (404, body("greynoise_not_observed.json")),
    "api.abuseipdb.com": (200, body("abuseipdb_malicious.json")),
}
KEYED = "sources:\n  abuseipdb:\n    key: k-abuse\n"


@pytest.fixture(autouse=True)
def fast_polling(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(imports_command, "POLL_SECONDS", 0)


def custody_notes(world: World) -> list[str]:
    return [
        part.split(b"\r\n\r\n", 1)[1].split(b"\r\n", 1)[0].decode()
        for u in world.uploads
        for part in u.content.split(b"--")
        if b'name="custody_note"' in part
    ]


def test_every_lookup_response_becomes_evidence_and_a_threshold_proposes_a_verdict(
    tmp_path: Path,
) -> None:
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert len(world.lookups) == 5
    assert len(world.uploads) == 5
    assert b'"abuseConfidenceScore":96' in b"".join(u.content for u in world.uploads)
    [verdict] = world.verdicts()
    assert verdict["observation"] == "IP-001"
    assert verdict["verdict"] == "malicious"
    [citation] = verdict["citations"]
    assert citation["evidence"].startswith("EV-")
    assert citation["sha256"] == hashlib.sha256(body("abuseipdb_malicious.json")).hexdigest()
    assert "96%" in citation["excerpt"]
    assert not list(Draft202012Validator(SCHEMA).iter_errors(world.bundles[0]))
    assert "IM-001" in out


def test_lookups_are_made_with_the_configured_keys_only_where_a_source_takes_one(
    tmp_path: Path,
) -> None:
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE)
    world.run(tmp_path, config=KEYED + "  greynoise:\n    key: k-grey\n")
    by_host = {r.url.host: r for r in world.lookups}
    assert by_host["api.abuseipdb.com"].headers["Key"] == "k-abuse"
    assert by_host["api.greynoise.io"].headers["key"] == "k-grey"
    assert "key" not in by_host["rdap.org"].headers


def test_clean_results_propose_nothing_but_are_still_kept_as_evidence(tmp_path: Path) -> None:
    services = {**FREE, "api.abuseipdb.com": (200, body("abuseipdb_clean.json"))}
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], services)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert len(world.uploads) == 5
    assert world.bundles == []
    assert "nothing to propose" in out


def test_thresholds_come_from_the_config(tmp_path: Path) -> None:
    services = {**FREE, "api.abuseipdb.com": (200, body("abuseipdb_malicious.json"))}
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], services)
    world.run(
        tmp_path,
        config=KEYED + "thresholds:\n  abuseipdb:\n    malicious: 99\n    suspicious: 90\n",
    )
    assert [v["verdict"] for v in world.verdicts()] == ["suspicious"]


def test_tags_and_classifications_set_verdicts_per_source(tmp_path: Path) -> None:
    services = {
        **FREE,
        "internetdb.shodan.io": (200, body("internetdb_c2.json")),
        "api.greynoise.io": (200, body("greynoise_malicious.json")),
        "api.abuseipdb.com": (200, body("abuseipdb_clean.json")),
    }
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], services)
    world.run(tmp_path, config=KEYED)
    assert len(world.verdicts()) == 2
    assert {v["verdict"] for v in world.verdicts()} == {"malicious"}
    assert len({v["id"] for v in world.verdicts()}) == 2


def test_pap_red_is_never_looked_up(tmp_path: Path) -> None:
    world = World([observation("IP-001", "ip_address", IP, "RED")], FREE)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert world.lookups == []
    assert world.uploads == []
    assert "IP-001: PAP RED, not looked up" in out


def test_pap_amber_uses_passive_sources_only(tmp_path: Path) -> None:
    world = World([observation("IP-001", "ip_address", IP, "AMBER")], FREE)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert sorted(r.url.host for r in world.lookups) == [
        "api.mnemonic.no",
        "internetdb.shodan.io",
        "rdap.org",
    ]
    assert "AbuseIPDB: PAP AMBER allows passive sources only" in out
    assert world.bundles == []


def test_the_pap_that_allowed_each_lookup_is_recorded_in_custody(tmp_path: Path) -> None:
    world = World([observation("IP-001", "ip_address", IP, "AMBER")], FREE)
    world.run(tmp_path)
    notes = custody_notes(world)
    assert len(notes) == 3
    assert all("PAP AMBER" in n and "IP-001" in n for n in notes)


def test_a_source_looked_up_within_seven_days_is_skipped_unless_refreshed(tmp_path: Path) -> None:
    recent = evidence_item(
        "EV-001", "RDAP", f"RDAP lookup of {IP} (IP-001)", timedelta(days=6, hours=23)
    )
    world = World([observation("IP-001", "ip_address", IP, "AMBER")], FREE, [recent])
    code, out = world.run(tmp_path)
    assert code == 0, out
    assert sorted(r.url.host for r in world.lookups) == ["api.mnemonic.no", "internetdb.shodan.io"]
    assert "RDAP: looked up 6 days ago (EV-001)" in out

    again = World([observation("IP-001", "ip_address", IP, "AMBER")], FREE, [recent])
    again.run(tmp_path, "--refresh")
    assert len(again.lookups) == 3


def test_a_lookup_older_than_seven_days_or_failed_does_not_count(tmp_path: Path) -> None:
    title = f"RDAP lookup of {IP} (IP-001)"
    old = evidence_item("EV-001", "RDAP", title, timedelta(days=7, minutes=1))
    failed = evidence_item("EV-002", "RDAP", title, timedelta(days=1), status="failed")
    other = evidence_item(
        "EV-003", "RDAP", "RDAP lookup of 203.0.113.1 (IP-002)", timedelta(days=1)
    )
    restricted = {
        "code": "EV-004",
        "view": "restricted",
        "collected_at": NOW.isoformat(),
        "sha256": "cd" * 32,
    }
    world = World(
        [observation("IP-001", "ip_address", IP, "AMBER")], FREE, [old, failed, other, restricted]
    )
    world.run(tmp_path)
    assert "rdap.org" in {r.url.host for r in world.lookups}


def test_domains_use_the_sources_that_take_them_and_virustotal_is_off_unless_enabled(
    tmp_path: Path,
) -> None:
    services = {**FREE, "www.virustotal.com": (200, body("virustotal_domain.json"))}
    world = World([observation("DN-001", "domain_name", EVIL, "GREEN")], services)
    code, out = world.run(tmp_path)
    assert code == 0, out
    assert sorted(r.url.host for r in world.lookups) == ["api.mnemonic.no", "rdap.org"]

    enabled = World([observation("DN-001", "domain_name", EVIL, "GREEN")], services)
    code, out = enabled.run(
        tmp_path, config="sources:\n  virustotal:\n    enabled: true\n    key: k-vt\n"
    )
    assert code == 0, out
    assert "terms restrict business use" in out
    [verdict] = enabled.verdicts()
    assert verdict["verdict"] == "malicious"
    assert verdict["observation"] == "DN-001"


def test_naming_virustotal_while_it_is_disabled_is_refused_with_the_terms(tmp_path: Path) -> None:
    world = World([observation("DN-001", "domain_name", EVIL, "GREEN")], FREE)
    code, out = world.run(tmp_path, "--source", "virustotal")
    assert code == 1
    assert "virustotal is not enabled" in out
    assert "terms restrict business use" in out
    assert world.lookups == []


def test_a_source_that_needs_a_key_is_skipped_without_one(tmp_path: Path) -> None:
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE)
    code, out = world.run(tmp_path)
    assert code == 0, out
    assert "api.abuseipdb.com" not in {r.url.host for r in world.lookups}
    assert "AbuseIPDB: no key configured" in out


def test_private_addresses_other_kinds_and_merged_observations_are_not_looked_up(
    tmp_path: Path,
) -> None:
    observations = [
        observation("IP-001", "ip_address", "10.0.0.5", "GREEN"),
        observation("HO-001", "host", "web-01", "GREEN"),
        observation("IP-002", "ip_address", IP, "GREEN", merged_into="IP-003"),
    ]
    world = World(observations, FREE)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert world.lookups == []
    assert "IP-001: private address, not looked up" in out


def test_named_observations_only(tmp_path: Path) -> None:
    observations = [
        observation("IP-001", "ip_address", IP, "GREEN"),
        observation("IP-002", "ip_address", "203.0.113.9", "GREEN"),
    ]
    world = World(observations, FREE)
    world.run(tmp_path, "--observation", "IP-002", "--source", "rdap")
    assert [r.url.path for r in world.lookups] == ["/ip/203.0.113.9"]


def test_a_failed_lookup_is_reported_and_the_rest_still_proposed(tmp_path: Path) -> None:
    services = {**FREE, "rdap.org": (429, b'{"error":"rate limited"}')}
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], services)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 1
    assert "RDAP: lookup failed (429)" in out
    assert len(world.uploads) == 4
    assert [v["verdict"] for v in world.verdicts()] == ["malicious"]


def test_rerunning_proposes_the_same_records(tmp_path: Path) -> None:
    first = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE)
    first.run(tmp_path, config=KEYED)
    second = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE)
    second.run(tmp_path, config=KEYED)
    assert first.bundles == second.bundles


def test_bad_config_is_refused(tmp_path: Path) -> None:
    world = World([], FREE)
    code, out = world.run(tmp_path, config="sources:\n  nonesuch: {}\n")
    assert code == 1
    assert "Unknown source 'nonesuch'" in out
    code, out = world.run(tmp_path, config="thresholds:\n  abuseipdb:\n    malicius: 1\n")
    assert code == 1
    assert "Unknown threshold for abuseipdb: malicius" in out
