"""The CLI assertion commands against the Laravel API contract."""

import json
from pathlib import Path
from typing import Any, ClassVar

from cli_server import Server

REVISION: dict[str, Any] = {
    "id": "rev-2",
    "number": 2,
    "recorded_at": "2026-12-10T09:00:00+00:00",
    "recorded_by": "priya",
    "agent_run_id": None,
    "reason": "widened",
    "type": "lateral_movement",
    "type_schema_version": 1,
    "statement": "Movement between the servers",
    "details": {"protocol": "ssh"},
    "subject": {"kind": "entity", "id": "e1", "reference": "ENT-1", "name": "WEB-03"},
    "object": {"kind": "entity", "id": "e2", "reference": "ENT-2", "name": "DB-02"},
    "occurred": {"earliest": None, "latest": None},
    "mitre_techniques": [{"id": "T1021", "name": "Remote Services"}],
    "withdrawn": False,
    "links": [
        {
            "relation": "supports", "kind": "observation", "target_id": "o1",
            "target_reference": "OBS-1", "revision_id": None, "revision_number": None,
            "target_is_current": None, "target_type": None, "summary": "Authentication",
            "content_withheld": False,
        },
        {
            "relation": "contradicts", "kind": "assertion", "target_id": "a9",
            "target_reference": "AST-9", "revision_id": "r9", "revision_number": 1,
            "target_is_current": False, "target_type": "execution", "summary": "Other claim",
            "content_withheld": False,
        },
    ],
}  # fmt: skip
ASSERTION: dict[str, Any] = {
    "id": "a1",
    "reference": "AST-1",
    "hypothesis": False,
    "is_current": True,
    "revision": REVISION,
    "assessment": {
        "confidence": "medium", "rationale": "Two logs", "method": "analyst",
        "assessed_by": "priya",
    },
    "assessments": [],
    "current_assessments": [
        {
            "confidence": "medium", "rationale": "Two logs", "method": "analyst",
            "assessed_by": "priya",
        },
        {"confidence": "low", "rationale": "One log", "method": "model", "assessed_by": "sam"},
    ],
    "disposition": "accepted",
    "review_status": "stale",
    "review": {
        "id": "rv1", "revision_id": "rev-1", "revision_number": 1, "decision": "accept",
        "rationale": "Checked logs", "reviewed_by": "sam", "superseded_by": None,
        "recorded_at": "2026-12-10T10:00:00+00:00",
    },
    "support_changes": [
        {
            "kind": "retraction", "at": "2026-12-10T11:00:00+00:00", "reference": "OBS-1",
            "via": "AST-9", "detail": "timezone misread", "after_review": True,
        }
    ],
    "independent_support": {
        "evidence_objects": 1, "supporting_observations": 2, "single_source": True,
    },
}  # fmt: skip


class AssertionServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("assertion",)


def test_list_follows_cursor_and_passes_filters() -> None:
    server = AssertionServer(
        (200, {"data": [ASSERTION], "next_cursor": "abc"}),
        (200, {"data": [{**ASSERTION, "reference": "AST-2"}], "next_cursor": None}),
    )
    out = server.ok("list", "INC-1", "--type", "lateral_movement", "--no-withdrawn", "--as-of", "T")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/assertions"
    assert server.params(0) == {"type": "lateral_movement", "withdrawn": "0", "as_of": "T"}
    assert server.params(1)["cursor"] == "abc"
    assert "AST-1" in out
    assert "AST-2" in out


def test_show_prints_links_flags_and_revision_id() -> None:
    out = AssertionServer((200, ASSERTION)).ok("show", "INC-1", "AST-1")
    assert "Revision 2 (id rev-2)" in out
    assert "Subject: ENT-1 WEB-03" in out
    assert "supports OBS-1: Authentication" in out
    assert "contradicts AST-9 r1 (since revised)" in out
    assert "Assessment: medium (analyst, priya): Two logs" in out
    assert "Assessment: low (model, sam): One log" in out


def test_show_labels_a_hypothesis() -> None:
    hypothesis = {
        **ASSERTION,
        "hypothesis": True,
        "assessment": None,
        "current_assessments": [],
    }
    out = AssertionServer((200, hypothesis)).ok("show", "INC-1", "AST-1")
    assert "HYPOTHESIS" in out
    assert "Assessment: none" in out


def test_propose_builds_the_body_from_flags() -> None:
    server = AssertionServer((201, ASSERTION), (201, ASSERTION))
    args = [
        "propose", "INC-1", "--type", "lateral_movement", "--statement", "S",
        "--subject", "ENT-1", "--object", "ENT-2", "--details-json", '{"protocol": "ssh"}',
        "--occurred-earliest", "2026-10-14T03:14:00Z", "--mitre", "T1021",
        "--supports", "OBS-1", "--contradicts", "OBS-2", "--supports-assertion", "AST-3:2",
        "--confidence", "medium", "--rationale", "R", "--method", "analyst", "--reason", "why",
    ]  # fmt: skip
    assert "Proposed AST-1" in server.ok(*args)
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/assertions"
    assert server.sent(0) == {
        "type": "lateral_movement",
        "statement": "S",
        "details": {"protocol": "ssh"},
        "subject": {"kind": "entity", "id": "ENT-1"},
        "object": {"kind": "entity", "id": "ENT-2"},
        "occurred": {"earliest": "2026-10-14T03:14:00Z", "latest": None},
        "mitre_techniques": ["T1021"],
        "links": [
            {"relation": "supports", "observation": "OBS-1"},
            {"relation": "supports", "assertion": "AST-3", "revision": 2},
            {"relation": "contradicts", "observation": "OBS-2"},
        ],
        "assessment": {"confidence": "medium", "rationale": "R", "method": "analyst"},
        "reason": "why",
    }
    server.ok(*args)
    assert (
        server.requests[0].headers["Idempotency-Key"]
        == server.requests[1].headers["Idempotency-Key"]
    )


def test_propose_reads_a_file_and_needs_the_assessment_trio(tmp_path: Path) -> None:
    file = tmp_path / "a.json"
    file.write_text(json.dumps({"type": "execution", "statement": "S"}))
    server = AssertionServer((201, ASSERTION))
    server.ok("propose", "INC-1", "--file", str(file), "--reason", "r")
    assert server.sent(0) == {"type": "execution", "statement": "S", "reason": "r"}
    code, out = AssertionServer().run("propose", "INC-1", "--confidence", "low")
    assert code == 1
    assert "go together" in out


def test_propose_prints_the_pointer_of_a_refusal() -> None:
    server = AssertionServer(
        (
            422,
            {
                "message": "invalid",
                "code": "validation.failed",
                "errors": {"/details/bytes": ["must be >= 0"]},
            },
        )
    )
    code, out = server.run("propose", "INC-1", "--type", "exfiltration")
    assert code == 1
    assert "/details/bytes" in out


def test_revise_sends_based_on_and_patches() -> None:
    server = AssertionServer((200, ASSERTION))
    out = server.ok(
        "revise",
        "INC-1",
        "AST-1",
        "--based-on",
        "rev-1",
        "--type",
        "execution",
        "--statement",
        "S2",
    )
    assert "Revised AST-1" in out
    assert server.requests[0].method == "PATCH"
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/assertions/AST-1"
    assert server.sent(0) == {"type": "execution", "statement": "S2", "based_on": "rev-1"}


def test_revise_surfaces_a_stale_conflict() -> None:
    server = AssertionServer((409, {"message": "stale", "code": "version.stale", "current": {}}))
    code, out = server.run("revise", "INC-1", "AST-1", "--based-on", "old", "--statement", "x")
    assert code == 1
    assert "409" in out


def test_withdraw_and_assess_post_their_bodies() -> None:
    server = AssertionServer((200, ASSERTION), (201, {"assessment": {}, "assertion": ASSERTION}))
    assert "Withdrew AST-1" in server.ok(
        "withdraw", "INC-1", "AST-1", "--based-on", "rev-2", "--reason", "mistaken"
    )
    assert server.requests[0].url.path.endswith("/AST-1/withdraw")
    assert server.sent(0) == {"based_on": "rev-2", "reason": "mistaken"}
    assert "Assessed AST-1" in server.ok(
        "assess", "INC-1", "AST-1", "--based-on", "rev-2",
        "--confidence", "low", "--rationale", "R", "--method", "model",
    )  # fmt: skip
    assert server.requests[1].url.path.endswith("/AST-1/assessments")
    assert server.sent(1) == {
        "based_on": "rev-2", "confidence": "low", "rationale": "R", "method": "model",
    }  # fmt: skip


def test_revisions_lists_newest_first() -> None:
    server = AssertionServer((200, {"data": [REVISION], "next_cursor": None}))
    out = server.ok("revisions", "INC-1", "AST-1")
    assert server.requests[0].url.path.endswith("/AST-1/revisions")
    assert "r2" in out
    assert "Movement between the servers" in out


def test_show_prints_disposition_review_changes_and_single_source_warning() -> None:
    out = AssertionServer((200, ASSERTION)).ok("show", "INC-1", "AST-1")
    assert "Disposition: accepted  Review status: stale" in out
    assert "Review: accept (sam, on r1" in out
    assert "Independent support: 1 Evidence Object(s) behind 2 supporting Observation(s)" in out
    assert "WARNING single source" in out
    assert "retraction OBS-1 beneath AST-9" in out
    assert "after review" in out


def test_list_filters_by_disposition_and_review_status() -> None:
    server = AssertionServer((200, {"data": [ASSERTION], "next_cursor": None}))
    out = server.ok("list", "INC-1", "--disposition", "accepted", "--review-status", "stale")
    assert server.params(0) == {"disposition": "accepted", "review_status": "stale"}
    assert "accepted" in out
    assert "stale" in out


def test_review_reads_the_current_revision_then_posts() -> None:
    server = AssertionServer((200, ASSERTION), (201, {"review": {}, "assertion": ASSERTION}))
    out = server.ok("review", "INC-1", "AST-1", "--decision", "refute", "--rationale", "No")
    assert "Reviewed AST-1" in out
    assert server.requests[0].method == "GET"
    assert server.requests[1].url.path == "/api/v1/incidents/INC-1/assertions/AST-1/reviews"
    assert server.sent(1) == {"based_on": "rev-2", "decision": "refute", "rationale": "No"}


def test_review_sends_explicit_based_on_and_superseding_assertion() -> None:
    server = AssertionServer((201, {"review": {}, "assertion": ASSERTION}))
    server.ok(
        "review", "INC-1", "AST-1", "--based-on", "rev-1", "--decision", "supersede",
        "--rationale", "R", "--superseded-by", "AST-2",
    )  # fmt: skip
    assert server.sent(0) == {
        "based_on": "rev-1", "decision": "supersede", "rationale": "R", "superseded_by": "AST-2",
    }  # fmt: skip


def test_review_surfaces_refusals() -> None:
    forbidden = (403, {"message": "no", "code": "assertion.agent_cannot_review"})
    code, out = AssertionServer(forbidden).run(
        "review", "INC-1", "AST-1", "--based-on", "x", "--decision", "accept", "--rationale", "R"
    )
    assert code == 1
    assert "403" in out
    stale = (409, {"message": "stale", "code": "version.stale", "current": {}})
    code, out = AssertionServer(stale).run(
        "review", "INC-1", "AST-1", "--based-on", "x", "--decision", "accept", "--rationale", "R"
    )
    assert code == 1
    assert "409" in out


def test_reviews_lists_history_and_queue_shows_what_needs_review() -> None:
    review = ASSERTION["review"]
    server = AssertionServer(
        (200, {"data": [review], "next_cursor": None}),
        (200, {"data": [ASSERTION], "next_cursor": None}),
    )
    out = server.ok("reviews", "INC-1", "AST-1")
    assert server.requests[0].url.path.endswith("/AST-1/reviews")
    assert "Review: accept (sam" in out
    out = server.ok("queue", "INC-1")
    assert server.requests[1].url.path == "/api/v1/incidents/INC-1/review-queue"
    assert "single source" in out
    assert "stale" in out
