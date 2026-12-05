"""`imladris enrich software` (ADR 0034): NVD faked at HTTP, the API in memory."""

import hashlib
import json
from datetime import timedelta
from pathlib import Path
from typing import Any
from urllib.parse import parse_qs

import httpx
import pytest
from jsonschema import Draft202012Validator
from test_cli_enrich import SCHEMA, World, body, evidence_item, observation

SSH = "cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*"
APACHE = "cpe:2.3:a:apache:http_server:2.4.57:*:*:*:*:*:*:*"
NVD = "services.nvd.nist.gov"
TITLE = f"NVD lookup of {SSH} (SW-001)"


def software(code: str, cpe: str | None, pap: str = "AMBER", **extra: Any) -> dict[str, Any]:
    attributes = {"product": "OpenSSH"} | ({"cpe": cpe} if cpe else {})
    return observation(code, "software", "OpenSSH 9.2", pap, attributes=attributes, **extra)


class NvdWorld(World):
    """NVD answers per (cpeName, startIndex); everything else is World's."""

    def __init__(self, observations: list[dict[str, Any]], pages: dict[tuple[str, int], str]):
        super().__init__(observations, {})
        self.pages = dict(pages)
        self.refuse_with: str | None = None

    def imladris(self, request: httpx.Request) -> httpx.Response:
        if self.refuse_with and request.method == "POST" and request.url.path.endswith("/imports"):
            return httpx.Response(
                422, json={"message": "Invalid", "errors": {"bundle": [self.refuse_with]}}
            )
        return super().imladris(request)

    def lookup(self, request: httpx.Request) -> httpx.Response:
        self.lookups.append(request)
        query = parse_qs(request.url.query.decode())
        name = query["cpeName"][0]
        start = int(query.get("startIndex", ["0"])[0])
        if (name, start) not in self.pages:
            return httpx.Response(404, content=b"{}")
        return httpx.Response(200, content=body(self.pages[(name, start)]))

    def exposures(self) -> list[dict[str, Any]]:
        return [
            r
            for b in self.bundles
            for r in b["records"]
            if r["type"] == "observation" and r["data"]["kind"] == "exposure"
        ]

    def soft(self, tmp_path: Path, *args: str, config: str = "") -> tuple[int, str]:
        return self.run(tmp_path, *args, config=config, command="software")


ONE = {(SSH, 0): "nvd_openssh.json"}


def world(*observations: dict[str, Any], pages: dict[tuple[str, int], str] = ONE) -> NvdWorld:
    return NvdWorld(list(observations) or [software("SW-001", SSH)], pages)


def test_matches_become_proposed_exposures_citing_the_nvd_response(tmp_path: Path) -> None:
    w = world()
    code, out = w.soft(tmp_path)
    assert code == 0, out
    [lookup] = w.lookups
    assert lookup.url.host == NVD
    assert parse_qs(lookup.url.query.decode())["cpeName"] == [SSH]
    assert b"isVulnerable" in lookup.url.query
    [upload] = w.uploads
    assert b'name="title"\r\n\r\n' + TITLE.encode() in upload.content
    by_cve = {e["data"]["vulnerability"]: e for e in w.exposures()}
    assert sorted(by_cve) == ["CVE-2023-38408", "CVE-2023-48795"]
    direct, platform = by_cve["CVE-2023-38408"], by_cve["CVE-2023-48795"]
    assert direct["id"] == "enr_nvd_sw_001_cve_2023_38408"
    assert direct["data"] == {
        "kind": "exposure",
        "target": "SW-001",
        "vulnerability": "CVE-2023-38408",
        "status": "suspected",
        "confidence": 70,
    }
    assert platform["data"]["confidence"] == 40
    [citation] = direct["citations"]
    assert citation["evidence"].startswith("EV-")
    assert citation["sha256"] == hashlib.sha256(w.contents["EV-001"]).hexdigest()
    assert w.contents["EV-001"] == body("nvd_openssh.json")
    assert citation["locator"] == "CVE-2023-38408"
    assert w.bundles[0]["source"] == "imladris enrich software"
    assert not list(Draft202012Validator(SCHEMA).iter_errors(w.bundles[0]))
    assert "IM-001" in out


def test_confidence_comes_from_the_config(tmp_path: Path) -> None:
    w = world()
    w.soft(tmp_path, config="thresholds:\n  nvd:\n    direct: 80\n    platform: 20\n")
    assert sorted(e["data"]["confidence"] for e in w.exposures()) == [20, 80]


def test_paged_responses_are_concatenated_into_one_evidence_item(tmp_path: Path) -> None:
    pages = {(SSH, 0): "nvd_openssh_page1.json", (SSH, 2): "nvd_openssh_page2.json"}
    w = world(pages=pages)
    code, out = w.soft(tmp_path)
    assert code == 0, out
    assert len(w.lookups) == 2
    assert len(w.uploads) == 1
    stored = json.loads(w.contents["EV-001"])
    assert [v["cve"]["id"] for v in stored["vulnerabilities"]] == [
        "CVE-2023-38408",
        "CVE-2023-48795",
        "CVE-2020-0001",
    ]
    assert len(w.exposures()) == 2


def test_rejected_cves_are_dropped(tmp_path: Path) -> None:
    w = world()
    w.soft(tmp_path)
    assert "CVE-2020-0001" not in {e["data"]["vulnerability"] for e in w.exposures()}


def test_software_without_a_concrete_version_cpe_is_listed_as_not_checked(
    tmp_path: Path,
) -> None:
    w = world(
        software("SW-001", None),
        software("SW-002", "cpe:2.3:a:openbsd:openssh:*:*:*:*:*:*:*:*"),
        software("SW-003", "cpe:2.3:a:openbsd:openssh:-:*:*:*:*:*:*:*"),
        software("SW-004", SSH, merged_into="SW-005"),
        observation("HO-001", "host", "web-01"),
    )
    code, out = w.soft(tmp_path)
    assert code == 0, out
    assert w.lookups == []
    assert "SW-001: no CPE, not checked" in out
    assert "SW-002: CPE has no concrete version, not checked" in out
    assert "SW-003: CPE has no concrete version, not checked" in out
    assert "SW-004" not in out
    assert "Nothing to propose" in out


def test_pap_red_is_refused_and_amber_is_recorded_in_custody(tmp_path: Path) -> None:
    from test_cli_enrich import custody_notes

    w = world(software("SW-001", SSH, "RED"), software("SW-002", APACHE, "AMBER"))
    w.pages[(APACHE, 0)] = "nvd_none.json"
    code, out = w.soft(tmp_path)
    assert code == 0, out
    assert "SW-001: PAP RED, not looked up" in out
    assert [parse_qs(r.url.query.decode())["cpeName"][0] for r in w.lookups] == [APACHE]
    [note] = custody_notes(w)
    assert "PAP AMBER" in note
    assert "SW-002" in note
    assert w.bundles == []


def test_the_api_key_is_sent_and_pacing_follows_nvd_limits(tmp_path: Path) -> None:
    pages = {(SSH, 0): "nvd_none.json", (APACHE, 0): "nvd_none.json"}
    two = [software("SW-001", SSH), software("SW-002", APACHE)]
    keyless = world(*two, pages=pages)
    keyless.soft(tmp_path)
    assert "apiKey" not in keyless.lookups[0].headers
    assert keyless.sleeps == [6.0]

    keyed = world(*two, pages=pages)
    keyed.soft(tmp_path, config="sources:\n  nvd:\n    key: k-nvd\n")
    assert keyed.lookups[0].headers["apiKey"] == "k-nvd"
    assert keyed.sleeps == [0.6]


def test_a_lookup_within_seven_days_is_reused_not_repeated(tmp_path: Path) -> None:
    w = world()
    w.soft(tmp_path)
    again = world()
    again.evidence = w.evidence
    again.contents = w.contents
    again.relationship_rows = []
    code, out = again.soft(tmp_path)
    assert code == 0, out
    assert again.lookups == []
    assert again.uploads == []
    assert "looked up today (EV-001)" in out
    assert again.exposures() == w.exposures()


def test_exposures_that_already_exist_are_not_proposed_again(tmp_path: Path) -> None:
    w = world()
    w.soft(tmp_path)
    present = [
        observation(
            f"EX-00{i}",
            "exposure",
            f"{e['data']['vulnerability']} on SW-001",
            attributes={"target": "SW-001", "vulnerability": e["data"]["vulnerability"]},
        )
        for i, e in enumerate(w.exposures(), 1)
    ]
    again = world(software("SW-001", SSH), *present)
    again.evidence = w.evidence
    again.contents = w.contents
    code, out = again.soft(tmp_path)
    assert code == 0, out
    assert again.bundles == []
    assert "Nothing to propose" in out


@pytest.mark.parametrize("state", ["proposed", "accepted", "rejected"])
def test_an_exposure_in_any_review_state_is_not_proposed_again(tmp_path: Path, state: str) -> None:
    held = observation(
        "EX-001",
        "exposure",
        "CVE-2023-38408 on SW-001",
        review_state=state,
        attributes={"target": "SW-001", "vulnerability": "CVE-2023-38408"},
    )
    w = world(software("SW-001", SSH), held)
    code, out = w.soft(tmp_path)
    assert code == 0, out
    assert [e["data"]["vulnerability"] for e in w.exposures()] == ["CVE-2023-48795"]


def test_a_refused_push_is_fixed_by_a_rerun_that_reuses_the_evidence(tmp_path: Path) -> None:
    w = world()
    w.refuse_with = "record enr_nvd_sw_001_cve_2023_38408: vulnerability: CVE-2023-38408 is unknown"
    code, out = w.soft(tmp_path)
    assert code == 1
    assert "CVE-2023-38408 is unknown" in out
    assert w.bundles == []
    assert len(w.lookups) == len(w.uploads) == 1

    w.refuse_with = None
    code, out = w.soft(tmp_path)
    assert code == 0, out
    assert len(w.lookups) == len(w.uploads) == 1
    assert len(w.exposures()) == 2


def test_refresh_looks_up_again_and_old_or_failed_evidence_does_not_count(
    tmp_path: Path,
) -> None:
    recent = evidence_item("EV-001", "NVD", TITLE, timedelta(days=1))
    w = world()
    w.evidence = [recent]
    w.soft(tmp_path, "--refresh")
    assert len(w.lookups) == 1

    old = evidence_item("EV-001", "NVD", TITLE, timedelta(days=8))
    failed = evidence_item("EV-002", "NVD", TITLE, timedelta(days=1), status="failed")
    other = world()
    other.evidence = [old, failed]
    other.soft(tmp_path)
    assert len(other.lookups) == 1


def test_a_failed_lookup_is_reported_and_the_rest_still_proposed(tmp_path: Path) -> None:
    w = world(software("SW-001", SSH), software("SW-002", APACHE))
    code, out = w.soft(tmp_path)
    assert code == 1
    assert "SW-002, NVD: lookup failed (404)" in out
    assert len(w.exposures()) == 2


def test_a_rerun_after_a_failed_push_proposes_the_same_records_without_a_new_lookup(
    tmp_path: Path,
) -> None:
    w = world()
    w.fail_imports = True
    code, _ = w.soft(tmp_path)
    assert code == 1
    assert w.bundles == []
    w.fail_imports = False
    w.lookups.clear()
    code, out = w.soft(tmp_path)
    assert code == 0, out
    assert w.lookups == []
    assert len(w.uploads) == 1
    assert len(w.exposures()) == 2


def test_named_observations_only(tmp_path: Path) -> None:
    pages = {**ONE, (APACHE, 0): "nvd_none.json"}
    w = world(software("SW-001", SSH), software("SW-002", APACHE), pages=pages)
    w.soft(tmp_path, "--observation", "SW-002")
    assert [parse_qs(r.url.query.decode())["cpeName"][0] for r in w.lookups] == [APACHE]


def test_the_nvd_source_can_be_disabled_in_the_config(tmp_path: Path) -> None:
    w = world()
    code, out = w.soft(tmp_path, config="sources:\n  nvd:\n    enabled: false\n")
    assert code == 1
    assert "nvd is not enabled" in out
    assert w.lookups == []


@pytest.mark.parametrize("config", ["sources:\n  nvd:\n    enabled: true\n", ""])
def test_the_ip_enrichment_run_ignores_nvd(tmp_path: Path, config: str) -> None:
    w = world()
    code, out = w.run(tmp_path, config=config)
    assert code == 0, out
    assert w.lookups == []


def _cve(*configurations: list[list[tuple[bool, str]]]) -> bytes:
    """One CVE whose configurations hold nodes of (vulnerable, criteria) cpeMatch entries."""
    configs = [
        {
            "nodes": [
                {
                    "operator": "OR",
                    "cpeMatch": [{"vulnerable": v, "criteria": c} for v, c in node],
                }
                for node in nodes
            ]
        }
        for nodes in configurations
    ]
    return json.dumps(
        {"vulnerabilities": [{"cve": {"id": "CVE-2024-1", "configurations": configs}}]}
    ).encode()


OPENSSH = (True, "cpe:2.3:a:openbsd:openssh:*:*:*:*:*:*:*:*")
OTHER = (True, "cpe:2.3:a:other:thing:*:*:*:*:*:*:*:*")
DEBIAN = (False, "cpe:2.3:o:debian:debian_linux:11.0:*:*:*:*:*:*:*")


@pytest.mark.parametrize(
    ("configurations", "confidence"),
    [
        ([[[OPENSSH]]], 70),
        ([[[OPENSSH, OTHER]]], 70),
        ([[[OPENSSH, DEBIAN]]], 40),
        ([[[OPENSSH], [DEBIAN]]], 40),
        ([[[OPENSSH], [OTHER]]], 70),
        ([[[OPENSSH, DEBIAN]], [[OPENSSH]]], 70),
        ([[[OTHER]]], 40),
    ],
)
def test_confidence_follows_the_platform_entries_of_each_configuration(
    configurations: list[list[list[tuple[bool, str]]]], confidence: int
) -> None:
    from imladris.cli.enrichment import config as cfg
    from imladris.cli.enrichment.software import Match, matches

    found = matches(_cve(*configurations), SSH, cfg.parse(""))
    assert found == [Match("CVE-2024-1", confidence)]
