"""The CLI's tag commands and --tag options against the Laravel API contract."""

from pathlib import Path
from typing import Any

import pytest
from cli_server import Server
from test_cli_actions_api import DETAIL as ACTION_DETAIL
from test_cli_claims_api import LINK, RELATIONSHIP, VERDICT
from test_cli_contract_remaining import EVIDENCE
from test_cli_findings_api import DETAIL as FINDING_DETAIL
from test_cli_findings_api import SUMMARY as FINDING_SUMMARY
from test_cli_indicators_api import DETAIL as INDICATOR_DETAIL
from test_cli_timeline_api import SKEW

BASE = "/api/incidents/INC-0001"
TAGS: list[dict[str, Any]] = [{"name": "lateral", "color": "teal", "scope": "incident"}]
EVENT: dict[str, Any] = {
    "code": "EVT-001",
    "kind": "other",
    "title": "Logon",
    "description": "",
    "time": "2026-11-28T02:29:00Z",
    "end_time": None,
    "recorded_time": "2026-11-28T02:29:00Z",
    "precision": "second",
    "original_timestamp": "",
    "source_zone": "UTC",
    "skew": None,
    "observations": [],
    "threat_actors": [],
    "author": "ann",
    "recorded_at": "2026-12-04T10:00:00Z",
    "uncited": True,
    "review_state": "accepted",
    "version": 1,
    "tags": TAGS,
}
OBS: dict[str, Any] = {
    "code": "HO-001",
    "kind": "host",
    "name": "fs-01",
    "attributes": {"name": "fs-01"},
    "created_by": "ann",
    "created_at": "2026-12-04T10:00:00+00:00",
    "review_state": "accepted",
    "outgoing": [],
    "incoming": [],
    "version": 2,
    "tags": TAGS,
}


def test_apply_picks_events_by_prefix_and_sends_colour() -> None:
    server = Server((200, TAGS))
    out = server.ok("tags", "apply", "INC-0001", "EVT-001", "lateral", "--colour", "teal")
    assert server.requests[0].method == "POST"
    assert server.requests[0].url.path == f"{BASE}/events/EVT-001/tags"
    assert server.sent() == {"name": "lateral", "color": "teal"}
    assert "lateral" in out


def test_apply_to_an_observation_omits_colour_when_not_given() -> None:
    server = Server((200, TAGS))
    server.ok("tags", "apply", "INC-0001", "HO-001", "lateral")
    assert server.requests[0].url.path == f"{BASE}/observations/HO-001/tags"
    assert server.sent() == {"name": "lateral"}


def test_remove_and_list() -> None:
    server = Server((200, []), (200, TAGS))
    server.ok("tags", "untag", "INC-0001", "EVT-001", "lateral")
    assert server.requests[0].method == "DELETE"
    assert server.requests[0].url.path == f"{BASE}/events/EVT-001/tags/lateral"
    out = server.ok("tags", "list", "INC-0001")
    assert server.requests[1].url.path == f"{BASE}/tags"
    assert all(w in out for w in ("lateral", "teal", "incident"))


def test_event_add_and_edit_apply_each_tag_after_saving() -> None:
    server = Server((201, EVENT), (200, TAGS), (200, TAGS))
    server.ok(
        "events", "add", "INC-0001", "2026-11-28T02:29:00Z", "--title", "Logon",
        "--tag", "a", "--tag", "b", "--tag-colour", "red",
    )  # fmt: skip
    assert [r.method for r in server.requests] == ["POST"] * 3
    assert server.requests[1].url.path == f"{BASE}/events/EVT-001/tags"
    assert server.sent(1) == {"name": "a", "color": "red"}
    assert server.sent(2)["name"] == "b"
    assert "tags" not in server.sent(0)

    server = Server((200, EVENT), (200, TAGS))
    server.ok("events", "edit", "INC-0001", "EVT-001", "--version", "1", "--tag", "a")
    assert [r.method for r in server.requests] == ["PATCH", "POST"]
    assert "tags" not in server.sent(0)


def test_observation_add_and_edit_apply_tags() -> None:
    server = Server((201, OBS), (200, TAGS))
    server.ok("observations", "add", "INC-0001", "host", "fs-01", "--tag", "a")
    assert server.requests[1].url.path == f"{BASE}/observations/HO-001/tags"

    server = Server((200, OBS), (200, TAGS))
    server.ok(
        "observations", "edit", "INC-0001", "HO-001", "--version", "2", "--name", "x", "--tag", "a"
    )
    assert [r.method for r in server.requests] == ["PATCH", "POST"]


def test_show_prints_tags() -> None:
    assert "Tags         lateral" in Server((200, EVENT)).ok(
        "events", "show", "INC-0001", "EVT-001"
    )
    assert "Tags" in Server((200, OBS)).ok("observations", "show", "INC-0001", "HO-001")


SEGMENTS = {
    "FD-001": "findings",
    "IN-001": "indicators",
    "CA-001": "actions",
    "RL-001": "relationships",
    "VD-001": "verdicts",
    "LK-001": "reference-links",
    "EV-001": "evidence",
    "CS-001": "clock-skews",
}


@pytest.mark.parametrize(("record", "segment"), SEGMENTS.items())
def test_apply_and_remove_route_every_taggable_type_by_code_prefix(
    record: str, segment: str
) -> None:
    server = Server((200, TAGS), (200, []))
    server.ok("tags", "apply", "INC-0001", record, "lateral")
    server.ok("tags", "untag", "INC-0001", record, "lateral")
    assert server.requests[0].url.path == f"{BASE}/{segment}/{record}/tags"
    assert server.requests[1].url.path == f"{BASE}/{segment}/{record}/tags/lateral"


def _with_tags(record: dict[str, Any]) -> dict[str, Any]:
    for wrapper in ("indicator", "action"):
        if wrapper in record:
            return {**record, wrapper: {**record[wrapper], "tags": TAGS}}
    return {**record, "tags": TAGS}


def _tagged(count: int = 1) -> list[tuple[int, Any]]:
    return [(200, TAGS)] * count


def test_finding_add_and_edit_apply_tags() -> None:
    server = Server((201, FINDING_SUMMARY), *_tagged())
    server.ok("findings", "add", "INC-0001", "Initial access", "--tag", "a", "--tag-colour", "red")
    assert server.requests[1].url.path == f"{BASE}/findings/FD-001/tags"
    assert server.sent(1) == {"name": "a", "color": "red"}
    assert "tags" not in server.sent(0)

    server = Server((200, FINDING_SUMMARY), *_tagged())
    server.ok(
        "findings", "edit", "INC-0001", "FD-001", "--version", "3", "--statement", "x", "--tag", "a"
    )
    assert [r.method for r in server.requests] == ["PATCH", "POST"]


def test_tag_alone_is_enough_for_a_finding_edit() -> None:
    server = Server((200, TAGS))
    server.ok("findings", "edit", "INC-0001", "FD-001", "--version", "3", "--tag", "a")
    assert [r.method for r in server.requests] == ["POST"]


def test_indicator_add_and_edit_apply_tags() -> None:
    server = Server((201, INDICATOR_DETAIL), *_tagged())
    server.ok("indicators", "add", "INC-0001", "c2", "[ipv4-addr:value = '1.2.3.4']", "--tag", "a")
    assert server.requests[1].url.path == f"{BASE}/indicators/IN-001/tags"
    server = Server((200, INDICATOR_DETAIL), *_tagged())
    server.ok(
        "indicators", "edit", "INC-0001", "IN-001", "--version", "1", "--name", "x", "--tag", "a"
    )
    assert [r.method for r in server.requests] == ["PATCH", "POST"]


def test_action_add_and_edit_apply_tags() -> None:
    server = Server((201, ACTION_DETAIL), *_tagged())
    server.ok("actions", "add", "INC-0001", "Isolate", "--tag", "a")
    assert server.requests[1].url.path == f"{BASE}/actions/CA-001/tags"
    server = Server((200, ACTION_DETAIL), *_tagged())
    server.ok(
        "actions", "edit", "INC-0001", "CA-001", "--version", "1", "--name", "x", "--tag", "a"
    )
    assert [r.method for r in server.requests] == ["PATCH", "POST"]


def test_relationship_verdict_and_link_add_apply_tags() -> None:
    server = Server((201, RELATIONSHIP), *_tagged())
    server.ok("relationships", "add", "INC-0001", "DN-001", "resolves-to", "IP-001", "--tag", "a")
    assert server.requests[1].url.path == f"{BASE}/relationships/{RELATIONSHIP['code']}/tags"

    server = Server((201, VERDICT), *_tagged())
    server.ok(
        "verdicts", "add", "INC-0001", "IP-001", "malicious", "--cite", "EV-001", "--tag", "a"
    )
    assert server.requests[1].url.path == f"{BASE}/verdicts/{VERDICT['code']}/tags"

    server = Server((201, LINK), *_tagged())
    server.ok("reference-links", "add", "INC-0001", "TA-001", "uses", "T1566", "--tag", "a")
    assert server.requests[1].url.path == f"{BASE}/reference-links/{LINK['code']}/tags"


def test_clock_skew_set_applies_tags() -> None:
    server = Server((200, SKEW), *_tagged())
    server.ok(
        "clock-skew", "set", "INC-0001", "HO-001", "--offset=+3m12s", "--cite", "EV-001",
        "--tag", "a",
    )  # fmt: skip
    assert server.requests[1].url.path == f"{BASE}/clock-skews/CS-001/tags"


def test_evidence_add_and_redact_apply_tags(tmp_path: Path) -> None:
    log = tmp_path / "x.log"
    log.write_text("a\n")
    meta = ("--title", "t", "--source", "s", "--method", "m", "--tag", "a")
    server = Server((200, {"path": "inline", "threshold_bytes": 64}), (201, EVIDENCE), *_tagged())
    server.ok("evidence", "add", "INC-0001", str(log), *meta)
    assert server.requests[-1].url.path == f"{BASE}/evidence/EV-001/tags"

    server = Server((201, EVIDENCE), *_tagged())
    server.ok("evidence", "redact", "INC-0001", "EV-001", str(log), *meta)
    assert server.requests[-1].url.path == f"{BASE}/evidence/EV-001/tags"


@pytest.mark.parametrize(
    ("args", "record"),
    [
        (("findings", "show", "INC-0001", "FD-001"), FINDING_DETAIL),
        (("indicators", "show", "INC-0001", "IN-001"), INDICATOR_DETAIL),
        (("actions", "show", "INC-0001", "CA-001"), ACTION_DETAIL),
        (("relationships", "show", "INC-0001", "RL-001"), RELATIONSHIP),
        (("verdicts", "show", "INC-0001", "VD-001"), VERDICT),
        (("evidence", "show", "INC-0001", "EV-001"), EVIDENCE),
        (("clock-skew", "show", "INC-0001", "HO-001"), SKEW),
    ],
)
def test_show_prints_tags_on_every_type(args: tuple[str, ...], record: dict[str, Any]) -> None:
    with_tags = _with_tags(record)
    assert "lateral" in Server((200, with_tags)).ok(*args)
    assert "lateral" not in Server((200, record)).ok(*args)


RESULT = {"matched": 3, "changed": 2, "skipped": 1}


def test_bulk_add_by_codes_derives_type() -> None:
    server = Server((200, RESULT))
    out = server.ok(
        "tags", "add", "lateral", "--incident", "INC-0001", "FD-001", "FD-002", "--colour", "teal"
    )
    assert server.requests[0].url.path == f"{BASE}/bulk/tags"
    assert server.sent() == {
        "type": "findings",
        "codes": ["FD-001", "FD-002"],
        "action": "add",
        "name": "lateral",
        "color": "teal",
    }
    assert "3 matched, 2 changed, 1 skipped" in out


def test_bulk_remove_by_filter_defaults_to_observations() -> None:
    server = Server((200, RESULT))
    server.ok("tags", "remove", "lateral", "--incident", "INC-0001", "--filter", "kind:host")
    assert server.sent() == {
        "type": "observations",
        "filter": "kind:host",
        "action": "remove",
        "name": "lateral",
    }


def test_bulk_refuses_mixed_types_and_missing_selection() -> None:
    server = Server()
    assert server.run("tags", "add", "x", "--incident", "INC-0001", "FD-001", "EVT-001")[0] != 0
    assert server.run("tags", "add", "x", "--incident", "INC-0001")[0] != 0
    assert server.requests == []
