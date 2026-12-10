"""The CLI observation commands against the Laravel API contract."""

import json
from pathlib import Path
from typing import Any, ClassVar

from cli_server import Server

from imladris.cli.commands.observation import BATCH_BYTES, _batch_key, _batches

TIME = {
    "earliest": "2026-10-14T02:14:07+00:00",
    "latest": "2026-10-14T02:14:07+00:00",
    "source_timestamp": "Oct 14 03:14:07",
    "source_timezone": "Europe/London",
    "timezone_assumed": True,
    "recorded_at": None,
    "discovered_at": None,
    "imported_at": "2026-12-10T09:00:00+00:00",
    "effective_earliest": "2026-10-14T02:14:07+00:00",
    "effective_latest": "2026-10-14T02:14:07+00:00",
    "skew": None,
}
OBSERVATION: dict[str, Any] = {
    "id": "0a1b",
    "reference": "OBS-1",
    "incident_id": "inc",
    "kind": "ocsf",
    "class_uid": 3002,
    "class_name": "Authentication",
    "category_name": "Identity & Access Management",
    "class_deprecated": False,
    "ocsf_version": "1.10.0",
    "summary": None,
    "content_withheld": False,
    "event": {"class_uid": 3002},
    "source_fields": {"raw": "Accepted publickey for deploy"},
    "time": TIME,
    "evidence": [
        {"evidence_item_id": "e1", "evidence_reference": "EVD-42", "reference": "lines:1-1"}
    ],
    "method": "parser",
    "tool": "sshd-parser",
    "tool_version": "1.0",
    "agent_run_id": None,
    "submitted_by": "priya",
    "track": "attacker",
    "entities": [{"id": "n1", "reference": "ENT-3", "name": "WEB-03", "role": "target"}],
    "purged": False,
    "retraction": None,
}


class ObservationServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("observation",)


def item(user: str) -> dict[str, Any]:
    return {
        "kind": "ocsf",
        "event": {"class_uid": 3002, "user": {"name": user}},
        "source_fields": {"u": user},
    }


def result(index: int, status: str, **extra: Any) -> dict[str, Any]:
    return {
        "index": index,
        "status": status,
        "observation": None,
        "warnings": [],
        "errors": {},
        **extra,
    }


def test_list_follows_the_cursor_and_passes_filters() -> None:
    server = ObservationServer(
        (200, {"data": [OBSERVATION], "next_cursor": "abc"}),
        (200, {"data": [{**OBSERVATION, "reference": "OBS-2"}], "next_cursor": None}),
    )
    out = server.ok("list", "INC-1", "--evidence", "EVD-42", "--class-uid", "3002")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/observations"
    assert server.params(0) == {"evidence": "EVD-42", "class_uid": "3002"}
    assert server.params(1) == {"evidence": "EVD-42", "class_uid": "3002", "cursor": "abc"}
    assert "OBS-1" in out
    assert "OBS-2" in out
    assert "Authentication" in out


def test_show_prints_time_citations_provenance_and_event() -> None:
    out = ObservationServer((200, OBSERVATION)).ok("show", "INC-1", "OBS-1")
    assert "OCSF 1.10.0 Authentication (3002)" in out
    assert "Source time: Oct 14 03:14:07 (Europe/London, assumed)" in out
    assert "Cites: EVD-42 lines:1-1" in out
    assert "About: ENT-3 WEB-03 (target)" in out
    assert "Provenance: parser by sshd-parser 1.0, submitted by priya" in out
    assert "Track: attacker" in out
    assert '"class_uid": 3002' in out


def test_show_says_when_content_is_withheld_and_time_is_unknown() -> None:
    withheld = {
        **OBSERVATION,
        "content_withheld": True,
        "event": None,
        "source_fields": None,
        "time": {
            **TIME,
            "earliest": None,
            "latest": None,
            "effective_earliest": None,
            "effective_latest": None,
            "source_timestamp": None,
        },
    }
    out = ObservationServer((200, withheld)).ok("show", "INC-1", "OBS-1")
    assert "content withheld" in out
    assert "time unknown" in out
    assert "Event:" not in out


def test_show_marks_a_skew_corrected_time_and_a_retraction() -> None:
    skewed = {
        **OBSERVATION,
        "time": {
            **TIME,
            "effective_earliest": "2026-10-14T02:10:07+00:00",
            "effective_latest": "2026-10-14T02:10:07+00:00",
            "skew": {
                "correction_id": "c1",
                "source": "EVD-42",
                "offset_seconds": -240,
                "rationale": "ran fast",
                "partial": False,
            },
        },
        "retraction": {
            "id": "r1",
            "reason": "timezone misread",
            "replaced_by": "OBS-2",
            "retracted_by": "priya",
        },
    }
    out = ObservationServer((200, skewed), (200, {"data": [skewed], "next_cursor": None})).ok(
        "show", "INC-1", "OBS-1"
    )
    assert "OBS-1  OCSF 1.10.0 Authentication (3002)  RETRACTED" in out
    assert "Time: 2026-10-14 02:10 UTC (skew corrected)" in out
    assert "Stored time: 2026-10-14 02:14 UTC; corrected by -240 s (EVD-42: ran fast)" in out
    assert "Retracted by priya: timezone misread; replaced by OBS-2" in out
    partly = {
        **skewed,
        "time": {**skewed["time"], "skew": {**skewed["time"]["skew"], "partial": True}},
    }
    out = ObservationServer((200, partly)).ok("show", "INC-1", "OBS-1")
    assert "(partly corrected)" in out
    assert "corrected by -240 s at one end only (EVD-42: ran fast)" in out


def test_retract_posts_the_reason_and_replacement() -> None:
    server = ObservationServer(
        (
            201,
            {
                "id": "r1",
                "observation": "OBS-1",
                "reason": "timezone misread",
                "replaced_by": "OBS-2",
            },
        ),
        (
            201,
            {"id": "r2", "observation": "OBS-1", "reason": "dup", "replaced_by": None},
        ),
    )
    out = server.ok(
        "retract", "INC-1", "OBS-1", "--reason", "timezone misread", "--replaced-by", "OBS-2"
    )
    assert "Retracted OBS-1: timezone misread (replaced by OBS-2)" in out
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/observations/OBS-1/retraction"
    assert server.sent(0) == {"reason": "timezone misread", "replaced_by": "OBS-2"}
    server.ok("retract", "INC-1", "OBS-1", "--reason", "dup")
    assert server.sent(1) == {"reason": "dup"}


def test_retract_needs_a_reason() -> None:
    code, _ = ObservationServer().run("retract", "INC-1", "OBS-1")
    assert code != 0


def test_add_posts_the_item_and_names_a_duplicate(tmp_path: Path) -> None:
    file = tmp_path / "one.json"
    file.write_text(json.dumps(item("deploy")))
    server = ObservationServer(
        (201, result(0, "created", observation=OBSERVATION)),
        (200, result(0, "duplicate", observation=OBSERVATION)),
    )
    assert "OBS-1  created" in server.ok("add", "INC-1", str(file))
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/observations"
    assert server.sent(0) == item("deploy")
    assert "OBS-1  duplicate" in server.ok("add", "INC-1", str(file))
    assert (
        server.requests[0].headers["Idempotency-Key"]
        == server.requests[1].headers["Idempotency-Key"]
    )


def test_add_prints_the_pointer_of_a_refusal(tmp_path: Path) -> None:
    file = tmp_path / "one.json"
    file.write_text(json.dumps(item("deploy")))
    server = ObservationServer(
        (
            422,
            {
                "message": "invalid",
                "code": "validation.failed",
                "errors": {"/event/user": ["must be object (OCSF authentication.user)"]},
            },
        )
    )
    code, out = server.run("add", "INC-1", str(file))
    assert code == 1
    assert "/event/user" in out


def test_import_batches_reports_per_item_and_exits_1_on_an_invalid_item(tmp_path: Path) -> None:
    items = [item(f"u{n}") for n in range(150)]
    manifest = tmp_path / "m.ndjson"
    manifest.write_text("\n".join(json.dumps(i) for i in items) + "\n")
    first = [result(n, "created", observation=OBSERVATION) for n in range(100)]
    second = [result(n, "duplicate", observation=OBSERVATION) for n in range(49)]
    second.append(
        result(
            49,
            "error",
            errors={"/event/class_uid": ["required (OCSF base_event.class_uid)"]},
            warnings=[{"pointer": "/event/class_uid", "message": "class x is deprecated"}],
        )
    )
    server = ObservationServer(
        (200, {"results": first, "created": 100, "duplicates": 0, "failed": 0}),
        (200, {"results": second, "created": 0, "duplicates": 49, "failed": 1}),
    )
    code, out = server.run("import", "INC-1", str(manifest))
    assert code == 1
    assert "150 items: 100 created, 49 already stored, 1 invalid" in out
    assert "item 150: /event/class_uid: required (OCSF base_event.class_uid)" in out
    assert "item 150: warning /event/class_uid: class x is deprecated" in out
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/observations/bulk"
    assert len(server.sent(0)["items"]) == 100
    assert len(server.sent(1)["items"]) == 50


def test_import_reads_json_lists_and_item_objects_and_repeats_under_the_same_keys(
    tmp_path: Path,
) -> None:
    items = [item("a"), item("b")]
    as_list = tmp_path / "list.json"
    as_list.write_text(json.dumps(items))
    wrapped = tmp_path / "wrapped.json"
    wrapped.write_text(json.dumps({"items": items}))
    done = {
        "results": [result(0, "duplicate"), result(1, "duplicate")],
        "created": 0,
        "duplicates": 2,
        "failed": 0,
    }
    server = ObservationServer((200, done), (200, done))
    assert "2 items: 0 created, 2 already stored, 0 invalid" in server.ok(
        "import", "INC-1", str(as_list)
    )
    server.ok("import", "INC-1", str(wrapped))
    assert (
        server.requests[0].headers["Idempotency-Key"]
        == server.requests[1].headers["Idempotency-Key"]
    )
    assert server.requests[0].headers["Idempotency-Key"] == _batch_key("INC-1", items)
    assert _batch_key("INC-2", items) != _batch_key("INC-1", items)


def test_import_rejects_a_manifest_that_is_not_a_list_of_objects(tmp_path: Path) -> None:
    bad = tmp_path / "bad.json"
    bad.write_text('["not an object"]')
    code, out = ObservationServer().run("import", "INC-1", str(bad))
    assert code == 1
    assert "list of Observation objects" in out


def test_batches_stop_at_the_item_count_and_the_byte_budget() -> None:
    small = [item(f"u{n}") for n in range(250)]
    assert [len(b) for b in _batches(small)] == [100, 100, 50]
    big = [{"source_fields": {"raw": "x" * (BATCH_BYTES // 3)}} for _ in range(7)]
    assert [len(b) for b in _batches(big)] == [2, 2, 2, 1]
    assert _batches([]) == []


def test_show_marks_a_purged_observation_and_hides_its_text() -> None:
    server = ObservationServer((200, {**OBSERVATION, "purged": True, "summary": None}))
    out = server.ok("show", "INC-1", "OBS-1")
    assert "PURGED" in out
    assert "(content purged by an Administrator)" in out
