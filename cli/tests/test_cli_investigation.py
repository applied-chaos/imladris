"""The CLI investigation commands against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server

INVESTIGATION: dict[str, Any] = {
    "id": "v1",
    "reference": "INV-1",
    "incident_id": "i1",
    "incident_reference": "INC-1",
    "question": "How did they get in?",
    "status": "open",
    "next_statuses": ["paused", "concluded"],
    "entities": [{"id": "e1", "reference": "ENT-1", "name": "FILE-01", "kind": "server"}],
    "window_from": "2026-10-01T00:00:00+00:00",
    "window_until": None,
    "conclusion": None,
    "open_question_count": 1,
    "run_count": 1,
    "assertion_count": 0,
    "revision_id": "r1",
    "revision_number": 1,
    "recorded_at": "2026-12-10T09:00:00+00:00",
    "recorded_by": "priya",
    "agent_run_id": None,
    "reason": None,
    "created_at": "2026-12-10T09:00:00+00:00",
}
QUESTION: dict[str, Any] = {
    "id": "q1",
    "investigation_id": "v1",
    "question": "Which share first?",
    "status": "open",
    "answer": None,
    "raised_by": "bot",
    "raised_in_run": None,
    "version": 3,
    "created_at": "2026-12-10T09:00:00+00:00",
    "updated_at": "2026-12-10T09:00:00+00:00",
}
BRIEFING: dict[str, Any] = {
    "generated_at": "2026-12-10T12:00:00+00:00",
    "incident": {"id": "i1", "reference": "INC-1", "title": "Ransomware", "summary": None},
    "investigation": INVESTIGATION,
    "entities": [
        {
            "reference": "ENT-1",
            "name": "FILE-01",
            "identifiers": [{"namespace": "hostname", "value": "file-01"}],
        }
    ],
    "open_questions": [QUESTION, {**QUESTION, "id": "q0", "status": "answered", "answer": "Yes"}],
    "runs": [
        {
            "id": "run1",
            "agent": "first-bot",
            "model": "claude-test",
            "purpose": "Triage",
            "closed_at": "2026-12-10T10:00:00+00:00",
            "close_reason": "explicit",
        }
    ],
    "assertions": [
        {
            "reference": "AST-1",
            "assessment": {"confidence": "medium"},
            "revision": {"number": 2, "statement": "A payload ran."},
        }
    ],
    "coverage": [
        {
            "reference": "AST-7",
            "disposition": "accepted",
            "review_status": "reviewed",
            "revision": {
                "subject": {"reference": "ENT-1", "name": "FILE-01"},
                "details": {"dimension": "coverage", "value": "investigated_no_evidence"},
            },
        }
    ],
    "history": [
        {
            "number": 2,
            "recorded_at": "2026-12-10T10:00:00+00:00",
            "recorded_by": "first-bot",
            "status": "paused",
            "reason": "Out of budget",
        }
    ],
}


class InvestigationServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("investigation",)


def test_list_follows_the_cursor_and_passes_the_status() -> None:
    server = InvestigationServer(
        (200, {"data": [INVESTIGATION], "next_cursor": "abc"}),
        (200, {"data": [{**INVESTIGATION, "reference": "INV-2"}], "next_cursor": None}),
    )
    out = server.ok("list", "INC-1", "--status", "open")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/investigations"
    assert server.params(0) == {"status": "open"}
    assert server.params(1)["cursor"] == "abc"
    assert "INV-1" in out
    assert "INV-2" in out


def test_show_prints_state_and_what_may_follow() -> None:
    out = InvestigationServer((200, INVESTIGATION)).ok("show", "INC-1", "INV-1")
    assert "Status open; window 2026-10-01 00:00 UTC to now" in out
    assert "ENT-1 (FILE-01)" in out
    assert "May become: paused, concluded" in out


def test_briefing_prints_everything_needed_to_resume() -> None:
    server = InvestigationServer((200, BRIEFING))
    out = server.ok("briefing", "INC-1", "INV-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/investigations/INV-1/briefing"
    for expected in (
        "How did they get in?",
        "ENT-1  FILE-01 [hostname:file-01]",
        "q1  [open] Which share first?",
        "q0  [answered] Which share first? -> Yes",
        "first-bot claude-test, Triage; closed (explicit)",
        "AST-1  r2 [medium] A payload ran.",
        "AST-7  ENT-1 coverage investigated_no_evidence [accepted, reviewed]",
        "Out of budget",
        "based on revision r1",
    ):
        assert expected in out


def test_open_posts_the_scope() -> None:
    server = InvestigationServer((201, INVESTIGATION))
    out = server.ok(
        "open",
        "INC-1",
        "--question",
        "How did they get in?",
        "--entity",
        "ENT-1",
        "--from",
        "2026-10-01T00:00:00Z",
    )
    assert server.sent() == {
        "question": "How did they get in?",
        "entities": ["ENT-1"],
        "window": {"from": "2026-10-01T00:00:00Z", "until": None},
        "reason": None,
    }
    assert "Opened INV-1  How did they get in?" in out


def test_revise_reads_the_current_revision_and_sends_it_back_changed() -> None:
    server = InvestigationServer((200, INVESTIGATION), (200, {**INVESTIGATION, "status": "paused"}))
    out = server.ok(
        "revise",
        "INC-1",
        "INV-1",
        "--status",
        "paused",
        "--reason",
        "waiting",
        "--add-entity",
        "ENT-2",
    )
    assert server.requests[1].method == "PATCH"
    body = server.sent(1)
    assert body["based_on"] == "r1"
    assert body["status"] == "paused"
    assert body["question"] == "How did they get in?"
    assert body["entities"] == ["ENT-1", "ENT-2"]
    assert body["window"] == {"from": "2026-10-01T00:00:00+00:00", "until": None}
    assert body["reason"] == "waiting"
    assert "Revised INV-1" in out


def test_a_stale_revision_is_reported() -> None:
    server = InvestigationServer(
        (200, INVESTIGATION),
        (409, {"message": "stale", "code": "version.stale", "current": INVESTIGATION}),
    )
    code, _ = server.run("revise", "INC-1", "INV-1", "--status", "paused", "--reason", "x")
    assert code == 1


def test_link_a_coverage_state_assertion() -> None:
    link = {
        "id": "l2",
        "kind": "coverage_state_assertion",
        "assertion_id": "a7",
        "agent_run_id": None,
    }
    server = InvestigationServer((201, link))
    assert "Linked coverage_state_assertion a7" in server.ok(
        "link", "INC-1", "INV-1", "--coverage", "AST-7"
    )
    assert server.sent(0) == {"kind": "coverage_state_assertion", "assertion": "AST-7"}
    code, _ = server.run("link", "INC-1", "INV-1", "--coverage", "AST-7", "--assertion", "AST-1")
    assert code == 2


def test_link_an_assertion_or_your_own_run() -> None:
    link = {"id": "l1", "kind": "assertion", "assertion_id": "a1", "agent_run_id": None}
    server = InvestigationServer(
        (201, link),
        (201, {**link, "kind": "agent_run", "assertion_id": None, "agent_run_id": "run1"}),
    )
    assert "Linked assertion a1" in server.ok("link", "INC-1", "INV-1", "--assertion", "AST-1")
    assert server.sent(0) == {"kind": "assertion", "assertion": "AST-1"}
    server.ok("link", "INC-1", "INV-1")
    assert server.requests[1].url.path == "/api/v1/incidents/INC-1/investigations/INV-1/links"
    assert server.sent(1) == {"kind": "agent_run", "agent_run": None}


def test_link_refuses_both_targets() -> None:
    code, _ = InvestigationServer().run(
        "link", "INC-1", "INV-1", "--assertion", "AST-1", "--agent-run", "run1"
    )
    assert code == 2


def test_ask_posts_the_question() -> None:
    server = InvestigationServer((201, QUESTION))
    out = server.ok("ask", "INC-1", "INV-1", "Which share first?")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/investigations/INV-1/questions"
    assert server.sent() == {"question": "Which share first?"}
    assert "Raised question q1" in out


def test_settle_names_the_version_it_read_from_the_briefing() -> None:
    server = InvestigationServer(
        (200, BRIEFING), (200, {**QUESTION, "status": "answered", "answer": "No"})
    )
    out = server.ok("settle", "INC-1", "INV-1", "q1", "--status", "answered", "--answer", "No")
    assert server.requests[1].method == "PATCH"
    assert (
        server.requests[1].url.path == "/api/v1/incidents/INC-1/investigations/INV-1/questions/q1"
    )
    assert server.sent(1) == {"status": "answered", "answer": "No", "version": 3}
    assert "Question q1 is answered" in out


def test_settle_an_unknown_question_is_refused_before_writing() -> None:
    server = InvestigationServer((200, BRIEFING))
    code, _ = server.run("settle", "INC-1", "INV-1", "nope", "--status", "dropped")
    assert code == 1
    assert len(server.requests) == 1
