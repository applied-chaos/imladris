"""The CLI action commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server

OBSERVATION: dict[str, Any] = {"id": "o1", "reference": "OBS-3"}
ACTION: dict[str, Any] = {
    "id": "a1",
    "reference": "ACT-1",
    "incident_id": "i1",
    "incident_reference": "INC-1",
    "summary": "Isolate WEB-03",
    "actor": "SOC on-call",
    "purpose": "containment",
    "status": "planned",
    "next_statuses": ["attempted", "completed", "failed", "cancelled"],
    "outcome": None,
    "occurred_earliest": None,
    "occurred_latest": None,
    "source_timestamp": None,
    "targets": [{"id": "e1", "reference": "ENT-1", "name": "WEB-03", "kind": "server"}],
    "supporting": [],
    "verification_unsupported": False,
    "revision_id": "r1",
    "revision_number": 1,
    "recorded_at": "2026-12-10T09:00:00+00:00",
    "recorded_by": "priya",
    "agent_run_id": None,
    "reason": None,
    "created_at": "2026-12-10T09:00:00+00:00",
}


class ActionServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("action",)


def test_list_follows_the_cursor_and_passes_filters() -> None:
    server = ActionServer(
        (200, {"data": [ACTION], "next_cursor": "abc"}),
        (200, {"data": [{**ACTION, "reference": "ACT-2"}], "next_cursor": None}),
    )
    out = server.ok("list", "INC-1", "--status", "planned", "--entity", "ENT-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/actions"
    assert server.params(0) == {"status": "planned", "entity": "ENT-1"}
    assert server.params(1)["cursor"] == "abc"
    assert "ACT-1" in out
    assert "ACT-2" in out
    assert "WEB-03" in out


def test_for_entity_lists_across_incidents() -> None:
    server = ActionServer((200, {"data": [ACTION], "next_cursor": None}))
    server.ok("for-entity", "ENT-1")
    assert server.requests[0].url.path == "/api/v1/entities/ENT-1/actions"


def test_show_prints_the_state_and_what_may_follow() -> None:
    server = ActionServer((200, ACTION))
    out = server.ok("show", "INC-1", "ACT-1", "--as-of", "2026-12-10T10:00:00Z")
    assert server.params(0) == {"as_of": "2026-12-10T10:00:00Z"}
    assert "Status planned, purpose containment, by SOC on-call" in out
    assert "When: time unknown" in out
    assert "May become: attempted, completed, failed, cancelled" in out


def test_show_warns_when_the_verification_lost_its_support() -> None:
    server = ActionServer(
        (
            200,
            {
                **ACTION,
                "status": "verified",
                "next_statuses": ["failed"],
                "supporting": [OBSERVATION],
                "verification_unsupported": True,
            },
        )
    )
    out = server.ok("show", "INC-1", "ACT-1")
    assert "Verified by: OBS-3" in out
    assert "Warning: every Observation that showed the result has been retracted" in out


def test_record_posts_the_whole_action() -> None:
    server = ActionServer((201, ACTION))
    out = server.ok(
        "record",
        "INC-1",
        "--summary",
        "Isolate WEB-03",
        "--actor",
        "SOC on-call",
        "--purpose",
        "containment",
        "--target",
        "ENT-1",
        "--target",
        "ENT-2",
        "--from",
        "2026-10-14T03:00:00Z",
        "--evidence",
        "OBS-3",
    )
    assert server.sent() == {
        "summary": "Isolate WEB-03",
        "actor": "SOC on-call",
        "purpose": "containment",
        "status": "planned",
        "outcome": None,
        "occurred": {
            "earliest": "2026-10-14T03:00:00Z",
            "latest": None,
            "source_timestamp": None,
        },
        "targets": ["ENT-1", "ENT-2"],
        "supporting_observations": ["OBS-3"],
        "reason": None,
    }
    assert "Recorded ACT-1  Isolate WEB-03" in out


def test_revise_reads_the_current_revision_and_sends_it_back_changed() -> None:
    current = {
        **ACTION,
        "supporting": [OBSERVATION],
        "occurred_earliest": "2026-10-14T03:00:00+00:00",
    }
    server = ActionServer((200, current), (200, {**current, "status": "completed"}))
    out = server.ok("revise", "INC-1", "ACT-1", "--status", "completed", "--reason", "done")
    assert server.requests[1].method == "PATCH"
    assert server.requests[1].url.path == "/api/v1/incidents/INC-1/actions/ACT-1"
    body = server.sent(1)
    assert body["based_on"] == "r1"
    assert body["status"] == "completed"
    assert body["summary"] == "Isolate WEB-03"
    assert body["targets"] == ["ENT-1"]
    assert body["supporting_observations"] == ["OBS-3"]
    assert body["occurred"]["earliest"] == "2026-10-14T03:00:00+00:00"
    assert body["reason"] == "done"
    assert "Revised ACT-1" in out


def test_revise_can_add_targets_and_evidence() -> None:
    server = ActionServer((200, ACTION), (200, ACTION))
    server.ok(
        "revise",
        "INC-1",
        "ACT-1",
        "--reason",
        "wider",
        "--add-target",
        "ENT-2",
        "--add-evidence",
        "OBS-4",
    )
    body = server.sent(1)
    assert body["targets"] == ["ENT-1", "ENT-2"]
    assert body["supporting_observations"] == ["OBS-4"]


def test_history_lists_revisions() -> None:
    revision = {
        "number": 2,
        "recorded_at": "2026-12-10T10:00:00+00:00",
        "recorded_by": "priya",
        "status": "attempted",
        "reason": "go",
    }
    server = ActionServer((200, {"data": [revision], "next_cursor": None}))
    out = server.ok("history", "INC-1", "ACT-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/actions/ACT-1/revisions"
    assert "attempted" in out
    assert "go" in out


def test_a_stale_revision_is_reported() -> None:
    server = ActionServer(
        (200, ACTION),
        (
            409,
            {
                "message": "stale",
                "code": "version.stale",
                "current": {**ACTION, "revision_number": 3},
            },
        ),
    )
    code, _ = server.run("revise", "INC-1", "ACT-1", "--status", "attempted", "--reason", "x")
    assert code == 1
