"""`imladris enrich`: the Enrichment Agent (ADR 0018) with the lookup services faked at HTTP."""

import hashlib
import json
import re
from datetime import UTC, datetime, timedelta
from email.parser import BytesParser
from email.policy import default as email_policy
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
EVIL = "evil.attacker.net"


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


def _form(request: httpx.Request) -> tuple[dict[str, str], bytes]:
    header = b"Content-Type: " + request.headers["content-type"].encode() + b"\r\n\r\n"
    fields: dict[str, str] = {}
    content = b""
    for part in BytesParser(policy=email_policy).parsebytes(header + request.content).iter_parts():
        name = part.get_param("name", header="content-disposition")
        payload = part.get_content()
        if name == "file":
            content = payload if isinstance(payload, bytes) else str(payload).encode()
        else:
            fields[str(name)] = str(payload)
    return fields, content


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
        self.contents: dict[str, bytes] = {}
        self.verdict_rows: list[dict[str, Any]] = []
        self.relationship_rows: list[dict[str, Any]] = []
        self.fail_imports = False
        self.multipart = False
        self.begun: list[dict[str, Any]] = []
        self.sleeps: list[float] = []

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
        if path == "/api/evidence/upload-policy":
            kind = "multipart" if self.multipart else "inline"
            return httpx.Response(200, json={"path": kind, "threshold_bytes": 1})
        if path.endswith("/evidence/uploads"):
            fields = json.loads(request.content)
            self.begun.append(fields)
            code = f"EV-{len(self.evidence) + 1:03d}"
            self.evidence.append(
                {
                    **evidence_item(code, fields["source_system"], fields["title"], timedelta(0)),
                    "sha256": fields["sha256"],
                    "status": "pending",
                }
            )
            part = {"number": 1, "url": f"https://store.example/{code}"}
            return httpx.Response(
                201, json={"evidence": {"code": code}, "parts": [part], "part_bytes": 10**6}
            )
        if request.url.host == "store.example":
            self.contents[path.lstrip("/")] = request.content
            return httpx.Response(200, headers={"ETag": '"e1"'})
        if path.endswith("/complete"):
            return httpx.Response(202, json={"code": path.split("/")[-2], "status": "pending"})
        if method == "GET" and re.search(r"/evidence/EV-\d+$", path):
            item = next(e for e in self.evidence if e["code"] == path.split("/")[-1])
            item["status"] = "registered"
            return httpx.Response(200, json=item)
        if method == "GET" and path.endswith("/relationships"):
            return httpx.Response(200, json=self.relationship_rows)
        if method == "GET" and path.endswith("/verdicts"):
            return httpx.Response(200, json=self.verdict_rows)
        if method == "GET" and path.endswith("/content"):
            return httpx.Response(200, content=self.contents[path.split("/")[-2]])
        if method == "POST" and path.endswith("/evidence"):
            self.uploads.append(request)
            fields, content = _form(request)
            code = f"EV-{len(self.evidence) + 1:03d}"
            sha = hashlib.sha256(content).hexdigest()
            self.contents[code] = content
            self.evidence.append(
                {
                    **evidence_item(code, fields["source_system"], fields["title"], timedelta(0)),
                    "sha256": sha,
                }
            )
            return httpx.Response(201, json={"code": code, "status": "registered", "sha256": sha})
        if method == "POST" and path.endswith("/imports") and self.fail_imports:
            return httpx.Response(500, json={"message": "boom"})
        if method == "POST" and path.endswith("/imports"):
            self.bundles.append(json.loads(request.content))
            for r in self.bundles[-1]["records"]:
                rows = self.relationship_rows if r["type"] == "relationship" else self.verdict_rows
                if "citations" in r:
                    rows.append({"code": f"X-{len(rows) + 1:03d}", "citations": r["citations"]})
            return httpx.Response(
                201,
                json={
                    "batch": {"code": f"IM-{len(self.bundles):03d}", "status": "succeeded"},
                    "already_imported": False,
                },
            )
        return httpx.Response(404, json={"message": f"unexpected {method} {path}"})

    def run(
        self, tmp_path: Path, *args: str, config: str = "", command: str = "run"
    ) -> tuple[int, str]:
        cfg = tmp_path / "enrichment.yaml"
        cfg.write_text(config)
        state = State(
            api_factory=lambda *_: CliApi(
                httpx.Client(transport=httpx.MockTransport(self.imladris), base_url="http://t"),
                storage=httpx.Client(transport=httpx.MockTransport(self.imladris)),
            ),
            lookup_factory=lambda: httpx.Client(transport=httpx.MockTransport(self.lookup)),
            now=lambda: NOW,
            sleep=self.sleeps.append,
        )
        result = CliRunner().invoke(
            app, ["enrich", command, "INC-0001", "--config", str(cfg), *args], obj=state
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
    world.relationship_rows = [{"code": "RL-001", "citations": [{"evidence": "EV-001"}]}]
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
    services = {
        **FREE,
        "rdap.org": (200, body("rdap_domain.json")),
        "www.virustotal.com": (200, body("virustotal_domain.json")),
    }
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


@pytest.mark.parametrize(
    "name",
    [
        "fileserver",
        "printer.local",
        "app.INTERNAL.",
        "nas.lan",
        "x.home.arpa",
        "foo.test",
        "a.example",
        "foo.invalid",
        "localhost",
        "www.example.com",
        "hidden.onion",
        "4.3.2.10.in-addr.arpa",
    ],
)
def test_internal_and_reserved_domain_names_are_not_looked_up(tmp_path: Path, name: str) -> None:
    world = World([observation("DN-001", "domain_name", name, "GREEN")], FREE)
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert world.lookups == []
    assert "DN-001: internal or reserved domain name, not looked up" in out


def test_a_public_domain_is_still_looked_up(tmp_path: Path) -> None:
    world = World([observation("DN-001", "domain_name", "notlocal.example.org.uk", "GREEN")], FREE)
    code, out = world.run(tmp_path)
    assert code == 0, out
    assert world.lookups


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


def test_a_rerun_after_a_failed_push_proposes_the_same_verdicts_without_new_lookups(
    tmp_path: Path,
) -> None:
    observations = [observation("IP-001", "ip_address", IP, "GREEN")]
    world = World(observations, FREE)
    world.fail_imports = True
    code, _ = world.run(tmp_path, config=KEYED)
    assert code == 1
    assert world.bundles == []
    assert len(world.lookups) == len(world.uploads) == 5

    world.fail_imports = False
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert len(world.lookups) == len(world.uploads) == 5

    reference = World(observations, FREE)
    reference.run(tmp_path, config=KEYED)
    assert world.bundles == reference.bundles
    [verdict] = world.verdicts()
    abuse = next(e for e in world.evidence if e["source_system"] == "AbuseIPDB")
    assert verdict["citations"][0]["evidence"] == abuse["code"]

    world.run(tmp_path, config=KEYED)
    assert len(world.bundles) == 1


def test_evidence_a_verdict_already_cites_is_not_proposed_again(tmp_path: Path) -> None:
    title = f"AbuseIPDB lookup of {IP} (IP-001)"
    kept = evidence_item("EV-001", "AbuseIPDB", title, timedelta(days=1))
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE, [kept])
    world.verdict_rows = [{"code": "VD-001", "citations": [{"evidence": "EV-001"}]}]
    world.contents["EV-001"] = body("abuseipdb_malicious.json")
    code, out = world.run(tmp_path, config=KEYED)
    assert code == 0, out
    assert world.bundles == []
    assert "api.abuseipdb.com" not in {r.url.host for r in world.lookups}


def test_a_multipart_upload_carries_the_custody_note_and_is_awaited(tmp_path: Path) -> None:
    world = World([observation("IP-001", "ip_address", IP, "AMBER")], FREE)
    world.multipart = True
    code, out = world.run(tmp_path, "--source", "rdap")
    assert code == 0, out
    [begun] = world.begun
    assert begun["custody_note"] == "Looked up for IP-001 under PAP AMBER (passive source)."
    assert begun["sha256"] == hashlib.sha256(body("rdap_ip.json")).hexdigest()
    assert world.contents[["store.example", "EV-001"][1]] == body("rdap_ip.json")
    assert world.evidence[0]["status"] == "registered"


def test_bad_config_is_refused(tmp_path: Path) -> None:
    world = World([], FREE)
    code, out = world.run(tmp_path, config="sources:\n  nonesuch: {}\n")
    assert code == 1
    assert "Unknown source 'nonesuch'" in out
    code, out = world.run(tmp_path, config="thresholds:\n  abuseipdb:\n    malicius: 1\n")
    assert code == 1
    assert "Unknown threshold for abuseipdb: malicius" in out


def rdap_with_as(number: int = 64496) -> bytes:
    """The recorded ARIN response with an origin AS added (the recorded one lists none)."""
    return json.dumps(
        {**json.loads(body("rdap_ip.json")), "arin_originas0_originautnums": [number]}
    ).encode()


def test_rdap_proposes_the_as_and_a_belongs_to_relationship_citing_its_evidence(
    tmp_path: Path,
) -> None:
    world = World(
        [observation("IP-001", "ip_address", IP, "GREEN")],
        {**FREE, "rdap.org": (200, rdap_with_as())},
    )
    code, out = world.run(tmp_path, "--source", "rdap")
    assert code == 0, out
    [bundle] = world.bundles
    assert not list(Draft202012Validator(SCHEMA).iter_errors(bundle))
    [as_record] = [r for r in bundle["records"] if r["type"] == "observation"]
    assert as_record["id"] == "enr_as64496"
    assert as_record["data"] == {"kind": "autonomous_system", "number": 64496, "rir": "ARIN"}
    [rel] = [r for r in bundle["records"] if r["type"] == "relationship"]
    assert (rel["relationship_type"], rel["source"], rel["target"]) == (
        "belongs-to",
        "IP-001",
        "enr_as64496",
    )
    [citation] = rel["citations"]
    assert citation["evidence"] == "EV-001"
    assert citation["sha256"] == hashlib.sha256(rdap_with_as()).hexdigest()


def test_a_response_without_an_as_proposes_nothing(tmp_path: Path) -> None:
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE)
    world.run(tmp_path, "--source", "rdap", "--source", "internetdb")
    assert world.bundles == []


def test_domain_names_get_no_as(tmp_path: Path) -> None:
    services = {**FREE, "rdap.org": (200, rdap_with_as())}
    world = World(
        [observation("DN-001", "domain_name", "notlocal.example.org.uk", "GREEN")], services
    )
    world.run(tmp_path, "--source", "rdap")
    assert world.bundles == []


def test_two_ips_in_one_as_share_one_as_record_and_rerun_matches(tmp_path: Path) -> None:
    observations = [
        observation("IP-001", "ip_address", IP, "GREEN"),
        observation("IP-002", "ip_address", "203.0.113.9", "GREEN"),
    ]
    services = {**FREE, "rdap.org": (200, rdap_with_as())}
    first, second = World(observations, services), World(observations, services)
    first.run(tmp_path, "--source", "rdap")
    second.run(tmp_path, "--source", "rdap")
    [bundle] = first.bundles
    kinds = [r["type"] for r in bundle["records"]]
    assert kinds.count("observation") == 1
    assert kinds.count("relationship") == 2
    assert len({r["id"] for r in bundle["records"]}) == 3
    assert first.bundles == second.bundles


def test_evidence_a_relationship_already_cites_is_not_proposed_again(tmp_path: Path) -> None:
    title = f"RDAP lookup of {IP} (IP-001)"
    kept = evidence_item("EV-001", "RDAP", title, timedelta(days=1))
    world = World([observation("IP-001", "ip_address", IP, "GREEN")], FREE, [kept])
    world.relationship_rows = [{"code": "RL-001", "citations": [{"evidence": "EV-001"}]}]
    world.contents["EV-001"] = rdap_with_as()
    code, out = world.run(tmp_path, "--source", "rdap")
    assert code == 0, out
    assert world.bundles == []


def test_a_rerun_after_a_failed_push_proposes_the_as_from_kept_evidence(tmp_path: Path) -> None:
    services = {**FREE, "rdap.org": (200, rdap_with_as())}
    observations = [observation("IP-001", "ip_address", IP, "GREEN")]
    world = World(observations, services)
    world.fail_imports = True
    assert world.run(tmp_path, "--source", "rdap")[0] == 1
    world.fail_imports = False
    code, out = world.run(tmp_path, "--source", "rdap")
    assert code == 0, out
    assert len(world.lookups) == 1
    assert [r["type"] for r in world.bundles[0]["records"]] == ["observation", "relationship"]
