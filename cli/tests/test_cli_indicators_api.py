"""The CLI's indicators commands against the Laravel API contract."""

from pathlib import Path
from typing import Any

from cli_server import Server

BASE = "/api/incidents/INC-0001"
LINK = {
    "relation": "based-on",
    "code": "IP-001",
    "kind": "ip_address",
    "name": "203.0.113.9",
    "reference": False,
}
INDICATOR: dict[str, Any] = {
    "code": "IN-001",
    "name": "C2 address",
    "description": "",
    "pattern_type": "stix",
    "pattern": "[ipv4-addr:value = '203.0.113.9']",
    "pattern_version": "2.1",
    "valid_from": "2026-12-01T00:00:00Z",
    "valid_until": "2026-12-02T00:00:00Z",
    "expired": True,
    "indicator_types": ["malicious-activity"],
    "kill_chain_phases": ["command-and-control"],
    "links": [LINK],
    "confidence": None,
    "review_state": "accepted",
    "support": "supported",
    "citation_count": 1,
    "author": "ann",
    "author_kind": "human",
    "recorded_at": "2026-12-04T10:00:00Z",
    "updated_at": "2026-12-04T10:00:00Z",
    "version": 3,
}
DETAIL: dict[str, Any] = {
    "indicator": INDICATOR,
    "cited_by": ["FD-001"],
    "citations": [
        {
            "id": "c1c1",
            "evidence": "EV-001",
            "stance": "supports",
            "locator": "line 4",
            "excerpt": "",
            "version": 2,
        }
    ],
}
LIST: dict[str, Any] = {
    "items": [INDICATOR],
    "counts": {"all": 1, "current": 0, "expired": 1},
}


class Indicators(Server):
    prefix = ("indicators",)


def test_list_filters_and_shows_expiry() -> None:
    server = Indicators((200, LIST))
    out = server.ok("list", "INC-0001", "--pattern-type", "stix", "--valid", "expired")
    assert server.requests[0].url.path == f"{BASE}/indicators"
    assert server.params() == {"pattern_type": "stix", "valid": "expired"}
    assert "(expired)" in out
    assert "1 indicators: 0 current, 1 expired" in out


def test_list_sends_the_filter_string_untouched() -> None:
    server = Indicators((200, LIST))
    flt = 'valid:current -pattern_type:sigma tag:c2 "203.0.113"'
    server.ok("list", "INC-0001", "--filter", flt)
    assert server.params() == {"filter": flt}


def test_show_prints_pattern_links_version_and_citation_ids() -> None:
    out = Indicators((200, DETAIL)).ok("show", "INC-0001", "IN-001")
    assert "Pattern      [ipv4-addr:value = '203.0.113.9']" in out
    assert "Based-on     IP-001 203.0.113.9" in out
    assert "Phases       command-and-control" in out
    assert "Version      3" in out
    assert "Cited by     FD-001" in out
    assert "c1c1" in out


def test_add_sends_links_lists_and_citations() -> None:
    server = Indicators((201, DETAIL))
    server.ok(
        "add",
        "INC-0001",
        "C2 address",
        "[ipv4-addr:value = '203.0.113.9']",
        "--based-on",
        "IP-001",
        "--indicates",
        "T1566",
        "--type",
        "malicious-activity",
        "--phase",
        "command-and-control",
        "--valid-until",
        "2026-12-02T00:00:00Z",
        "--cite",
        "EV-001",
    )
    assert server.requests[0].url.path == f"{BASE}/indicators"
    sent = server.sent()
    assert sent["pattern_type"] == "stix"
    assert sent["links"] == [
        {"relation": "based-on", "code": "IP-001"},
        {"relation": "indicates", "code": "T1566"},
    ]
    assert sent["indicator_types"] == ["malicious-activity"]
    assert sent["kill_chain_phases"] == ["command-and-control"]
    assert sent["citations"] == [{"evidence": "EV-001", "locator": "", "excerpt": ""}]
    assert "confidence" not in sent


def test_add_reads_a_rule_from_a_file(tmp_path: Path) -> None:
    rule = tmp_path / "rule.yml"
    rule.write_text("title: x\n", encoding="utf-8")
    server = Indicators((201, DETAIL))
    server.ok("add", "INC-0001", "Rule", f"@{rule}", "--pattern-type", "sigma")
    assert server.sent()["pattern"] == "title: x\n"
    assert server.sent()["pattern_type"] == "sigma"


def test_edit_uncite_and_delete_need_the_version() -> None:
    server = Indicators()
    for args in (
        ("edit", "INC-0001", "IN-001", "--name", "x"),
        ("uncite", "INC-0001", "IN-001", "c1c1"),
        ("delete", "INC-0001", "IN-001"),
    ):
        code, _ = server.run(*args)
        assert code == 2
    assert server.requests == []


def test_edit_sends_only_given_fields_and_clears_the_end() -> None:
    server = Indicators((200, DETAIL), (200, DETAIL))
    server.ok("edit", "INC-0001", "IN-001", "--version", "3", "--name", "Better")
    assert server.requests[0].method == "PATCH"
    assert server.sent() == {"name": "Better", "version": 3}
    server.ok("edit", "INC-0001", "IN-001", "--version", "3", "--valid-until", "")
    assert server.sent(1) == {"valid_until": None, "version": 3}


def test_cite_uncite_and_delete() -> None:
    server = Indicators(
        (201, {"evidence": "EV-002", "stance": "supports"}), (204, None), (204, None)
    )
    server.ok("cite", "INC-0001", "IN-001", "EV-002", "--locator", "line 2")
    assert server.requests[0].url.path == f"{BASE}/indicators/IN-001/citations"
    assert server.sent()["locator"] == "line 2"
    server.ok("uncite", "INC-0001", "IN-001", "c1c1", "--version", "2")
    assert server.requests[1].url.path == f"{BASE}/indicators/IN-001/citations/c1c1"
    assert server.requests[1].url.params["version"] == "2"
    server.ok("delete", "INC-0001", "IN-001", "--version", "3")
    assert server.requests[2].url.params["version"] == "3"
