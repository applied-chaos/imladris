"""Commands the Python-server-backed CLI tests covered, now against the Laravel API's contract.

Each test scripts the replies the API sends and checks the request the CLI makes and what it
prints. Replaces the deleted end-to-end tests (see the commit message for the mapping).
"""

import json
from pathlib import Path
from typing import Any

import httpx
import pytest
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

Reply = tuple[int, Any]
STAMP = "2026-12-04T10:00:00+00:00"
SHA = "ab" * 32
INC = "/api/incidents/INC-0001"


class Server:
    def __init__(self, *replies: Reply) -> None:
        self.replies = list(replies)
        self.requests: list[httpx.Request] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append(request)
        status, body = self.replies.pop(0)
        if isinstance(body, bytes):
            return httpx.Response(status, content=body)
        return httpx.Response(status, json=body)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, list(args), obj=state)
        return result.exit_code, result.output + repr(result.exception or "")

    def ok(self, *args: str) -> str:
        code, out = self.run(*args)
        assert code == 0, out
        return out

    def sent(self, index: int = 0) -> dict[str, Any]:
        body: dict[str, Any] = json.loads(self.requests[index].content)
        return body

    def params(self, index: int = 0) -> dict[str, str]:
        return dict(self.requests[index].url.params)


def only(request: httpx.Request) -> tuple[str, str]:
    return request.method, request.url.path


EVIDENCE: dict[str, Any] = {
    "code": "EV-001",
    "title": "Firewall log",
    "type": "file",
    "sha256": SHA,
    "size_bytes": 2500,
    "filename": "fw.log",
    "external_location": None,
    "source_system": "fw-edge-02",
    "collection_method": "Exported",
    "collected_at": STAMP,
    "collected_by": "ann",
    "saved_at": STAMP,
    "saved_by": "ann",
    "supersedes": "EV-000",
    "superseded_by": ["EV-002", "EV-003"],
    "restricted": True,
    "named_members": ["ann", "bob"],
    "custody_entries": 2,
    "redacted_from": "EV-009",
    "redacted_copies": ["EV-010"],
    "status": "pending",
}
RESTRICTED: dict[str, Any] = {
    "view": "restricted",
    "code": "EV-001",
    "sha256": SHA,
    "size_bytes": 12,
    "collected_at": STAMP,
    "collected_by": "ann",
    "leads": ["lee"],
    "named_members": [],
    "custody_entries": 1,
    "redacted_from": None,
    "redacted_copies": [],
}
CUSTODY = [
    {
        "number": 1,
        "occurred_at": STAMP,
        "action": "transferred",
        "by": "ann",
        "detail": "to legal",
        "hash_verified": True,
    }
]


@pytest.fixture
def logfile(tmp_path: Path) -> Path:
    path = tmp_path / "a.log"
    path.write_text("line1\nline2\n")
    return path


def test_evidence_list_filters_and_renders_sizes_and_restricted_rows() -> None:
    small = {**EVIDENCE, "size_bytes": 12}
    big = {**EVIDENCE, "code": "EV-002", "size_bytes": 3_000_000_000}
    hidden = {**RESTRICTED, "code": "EV-003"}
    server = Server((200, [small, big, hidden]))

    out = server.ok("evidence", "list", "INC-0001", "--type", "file", "--collected-by", "ann")

    assert server.params() == {"type": "file", "collected_by": "ann"}
    assert "12 B" in out
    assert "3.0 GB" in out
    assert "Restricted, content hidden" in out


def test_evidence_show_prints_supersession_links_and_access() -> None:
    out = Server((200, EVIDENCE)).ok("evidence", "show", "INC-0001", "EV-001")

    assert "supersedes EV-000; superseded by EV-002, EV-003" in out
    assert "Redacted from   EV-009" in out
    assert "Restricted to ann, bob" in out
    assert "pending" in out


def test_evidence_show_of_a_restricted_item_names_the_leads() -> None:
    out = Server((200, RESTRICTED)).ok("evidence", "show", "INC-0001", "EV-001")

    assert "Restricted: content hidden" in out
    assert "Ask a Lead      lee" in out
    assert "not shown to you" in out


def test_evidence_register_posts_the_hash_and_location() -> None:
    server = Server((201, EVIDENCE))

    server.ok(
        "evidence", "register", "INC-0001",
        "--sha256", SHA.upper(), "--size", "99", "--location", "vault://a",
        "--title", "Image", "--source", "host", "--method", "dd",
        "--filename", "disk.img", "--supersedes", "EV-000", "--restrict-to", "ann",
        "--collected-by", "bob", "--collected-at", "2026-11-29T01:12:00Z",
    )  # fmt: skip

    assert only(server.requests[0]) == ("POST", f"{INC}/evidence/register")
    body = server.sent()
    assert body["sha256"] == SHA
    assert (body["size_bytes"], body["external_location"]) == (99, "vault://a")
    assert body["filename"] == "disk.img"
    assert body["supersedes"] == "EV-000"
    assert body["restricted_to"] == ["ann"]
    assert body["collected_by"] == "bob"
    assert body["collected_at"] == "2026-11-29T01:12:00+00:00"


def test_a_collected_at_without_a_timezone_is_refused() -> None:
    server = Server()

    code, out = server.run(
        "evidence", "register", "INC-0001",
        "--sha256", SHA, "--size", "1", "--location", "x",
        "--title", "t", "--source", "s", "--method", "m",
        "--collected-at", "2026-11-29T01:12:00",
    )  # fmt: skip

    assert code == 1
    assert "needs a timezone" in out
    assert server.requests == []


def test_restrict_and_unrestrict_use_the_restriction_route() -> None:
    server = Server((200, EVIDENCE), (200, {**EVIDENCE, "restricted": False}))

    server.ok("evidence", "restrict", "INC-0001", "EV-001", "--to", "ann", "--to", "bob")
    server.ok("evidence", "unrestrict", "INC-0001", "EV-001")

    assert only(server.requests[0]) == ("PUT", f"{INC}/evidence/EV-001/restriction")
    assert server.sent() == {"named_members": ["ann", "bob"]}
    assert only(server.requests[1]) == ("DELETE", f"{INC}/evidence/EV-001/restriction")


def test_redact_uploads_the_copy_to_the_redactions_route(logfile: Path) -> None:
    server = Server((201, {**EVIDENCE, "redacted_from": "EV-001"}))

    out = server.ok(
        "evidence", "redact", "INC-0001", "EV-001", str(logfile),
        "--title", "Redacted", "--source", "s", "--method", "m", "--restrict-to", "ann",
    )  # fmt: skip

    assert only(server.requests[0]) == ("POST", f"{INC}/evidence/EV-001/redactions")
    assert b'name="restricted_to"' in server.requests[0].content
    assert b"line1" in server.requests[0].content
    assert "Redacted from" in out


def test_download_writes_the_bytes_and_names_the_file(tmp_path: Path) -> None:
    server = Server((200, EVIDENCE), (200, b"the exact bytes"))
    target = tmp_path / "out.bin"

    out = server.ok("evidence", "download", "INC-0001", "EV-001", "--output", str(target))

    assert target.read_bytes() == b"the exact bytes"
    assert f"Wrote {target}" in out
    assert only(server.requests[1]) == ("GET", f"{INC}/evidence/EV-001/content")


def test_download_in_json_mode_is_quiet(tmp_path: Path) -> None:
    server = Server((200, EVIDENCE), (200, b"x"))
    target = tmp_path / "q.bin"

    out = server.ok("--json", "evidence", "download", "INC-0001", "EV-001", "--output", str(target))

    assert "Wrote" not in out
    assert target.read_bytes() == b"x"


def test_custody_lists_entries_and_handovers_post_the_action_and_hash(logfile: Path) -> None:
    server = Server((200, CUSTODY), (200, CUSTODY), (200, CUSTODY))

    shown = server.ok("evidence", "custody", "INC-0001", "EV-001")
    server.ok(
        "evidence", "transfer", "INC-0001", "EV-001", "--detail", "to legal", "--file", str(logfile)
    )
    server.ok("evidence", "export", "INC-0001", "EV-001", "--detail", "to court")

    assert "[hash verified]" in shown
    assert only(server.requests[1]) == ("POST", f"{INC}/evidence/EV-001/custody")
    sent = server.sent(1)
    assert (sent["action"], sent["detail"]) == ("transferred", "to legal")
    assert len(sent["sha256"]) == 64
    assert server.sent(2) == {"action": "exported", "detail": "to court"}


def test_cited_by_and_cite_use_the_evidence_routes() -> None:
    cited = {
        "claim": "FD-001",
        "summary": "Lateral movement",
        "stance": "supports",
        "locator": "",
        "review_state": "accepted",
    }
    server = Server((200, [cited]), (201, {"claim": "FD-001", "stance": "refutes"}))

    listed = server.ok("evidence", "cited-by", "INC-0001", "EV-001")
    made = server.ok(
        "evidence", "cite", "INC-0001", "EV-001", "FD-001",
        "--stance", "refutes", "--locator", "line 2",
    )  # fmt: skip

    assert "FD-001" in listed
    assert "Lateral movement" in listed
    assert only(server.requests[1]) == ("POST", f"{INC}/evidence/EV-001/cite")
    assert server.sent(1) == {
        "claim": "FD-001",
        "stance": "refutes",
        "locator": "line 2",
        "excerpt": "",
    }
    assert "FD-001 now cites EV-001 (refutes)" in made


OBSERVATION_REF = {"code": "HO-001", "name": "fs-01"}
RELATIONSHIP: dict[str, Any] = {
    "code": "RL-001",
    "source": OBSERVATION_REF,
    "target": {"code": "IP-001", "name": "10.0.0.5"},
    "type": "resolves-to",
    "start_time": STAMP,
    "stop_time": None,
    "confidence_label": "high",
    "description": "Seen in DNS",
    "created_at": STAMP,
    "created_by": "ann",
    "citations": [
        {"evidence": "EV-001", "stance": "supports", "locator": "line 2", "excerpt": "q"},
    ],
}
CITED = {"relationship": "RL-001", "evidence": "EV-001", "stance": "supports"}


def test_relationships_list_show_and_cite() -> None:
    server = Server(
        (200, [RELATIONSHIP, {**RELATIONSHIP, "start_time": None, "stop_time": STAMP}]),
        (200, {**RELATIONSHIP, "start_time": None, "stop_time": None, "description": ""}),
        (200, {**RELATIONSHIP, "citations": [], "description": ""}),
        (201, CITED),
    )

    listed = server.ok("relationships", "list", "INC-0001", "--observation", "HO-001")
    plain = server.ok("relationships", "show", "INC-0001", "RL-001")
    bare = server.ok("relationships", "show", "INC-0001", "RL-001")
    server.ok("relationships", "cite", "INC-0001", "RL-001", "EV-001", "--excerpt", "x")

    assert server.params() == {"observation": "HO-001"}
    assert "... to" in listed
    assert "Time range   -" in plain
    assert "line 2" in plain
    assert "Description" not in plain
    assert "EVIDENCE" not in bare
    assert only(server.requests[3]) == ("POST", f"{INC}/relationships/RL-001/citations")


def test_a_relationship_without_an_end_runs_to_now() -> None:
    server = Server((200, [{**RELATIONSHIP, "stop_time": None}]))

    assert " to now" in server.ok("relationships", "list", "INC-0001")


VERDICT: dict[str, Any] = {
    "code": "VD-001",
    "observation": "HO-001",
    "observation_name": "fs-01",
    "verdict": "malicious",
    "confidence_label": "high",
    "review_state": "proposed",
    "created_by": "agent:bot",
    "created_by_agent": True,
    "citations": [{}],
}


def test_verdicts_add_needs_a_citation_and_list_filters() -> None:
    server = Server(
        (200, [VERDICT]), (201, {"verdict": "VD-001", "evidence": "EV-001", "stance": "supports"})
    )

    code, out = server.run("verdicts", "add", "INC-0001", "HO-001", "malicious")
    listed = server.ok(
        "verdicts", "list", "INC-0001",
        "--observation", "HO-001", "--verdict", "malicious", "--review-state", "proposed",
    )  # fmt: skip
    server.ok("verdicts", "cite", "INC-0001", "VD-001", "EV-001")

    assert code == 1
    assert "at least one --cite" in out
    assert server.params() == {
        "observation": "HO-001",
        "verdict": "malicious",
        "review_state": "proposed",
    }
    assert "agent:bot (agent)" in listed
    assert only(server.requests[1]) == ("POST", f"{INC}/verdicts/VD-001/citations")


@pytest.mark.parametrize(("value", "expected"), [("high", 85), ("42", 42), ("0", 0)])
def test_confidence_words_and_numbers_are_sent_as_numbers(value: str, expected: int) -> None:
    server = Server((201, {**VERDICT, "review_state": "accepted"}))

    server.ok(
        "verdicts", "add", "INC-0001", "HO-001", "benign",
        "--confidence", value, "--cite", "EV-001:line 2",
    )  # fmt: skip

    assert server.sent()["confidence"] == expected
    assert server.sent()["citations"][0]["evidence"] == "EV-001"


def test_a_confidence_out_of_range_is_a_usage_error() -> None:
    server = Server()

    code, _ = server.run(
        "verdicts", "add", "INC-0001", "HO-001", "benign", "--confidence", "101", "--cite", "EV-1"
    )

    assert code == 2
    assert server.requests == []


def test_reference_links_cite_posts_to_the_citations_route() -> None:
    server = Server((201, {"link": "LK-001", "evidence": "EV-001", "stance": "supports"}))

    server.ok("reference-links", "cite", "INC-0001", "LK-001", "EV-001")

    assert only(server.requests[0]) == ("POST", f"{INC}/reference-links/LK-001/citations")


PROPOSAL = {
    "id": "RP-1",
    "action": "create",
    "kind": "threat_actor",
    "name": "APT-X",
    "state": "pending",
    "proposed_by": "ann",
    "reason": "seen twice",
}


def test_reference_data_add_posts_the_new_item() -> None:
    server = Server(
        (200, {"can_edit": True, "can_propose": False}),
        (201, {"code": "REF-TA-01", "name": "APT-X"}),
    )

    out = server.ok(
        "reference-data", "add", "threat_actor", "APT-X", "--alias", "X", "--motivation", "money"
    )

    assert only(server.requests[-1]) == ("POST", "/api/reference-data")
    assert server.sent(len(server.requests) - 1)["name"] == "APT-X"
    assert "Added REF-TA-01 APT-X" in out


def test_reference_data_propose_add_and_edit() -> None:
    server = Server((201, PROPOSAL), (201, {**PROPOSAL, "action": "edit", "reason": ""}))

    added = server.ok("reference-data", "propose", "add", "threat_actor", "APT-X")
    edited = server.ok(
        "reference-data", "propose", "edit", "REF-TA-01", "--name", "APT-Y", "--platform", "linux"
    )

    assert "Proposed. RP-1" in added
    assert "Reason: seen twice" in added
    assert "Reason" not in edited
    assert server.sent(0)["action"] == "create"
    assert server.sent(1) == {
        "action": "edit",
        "reference": "REF-TA-01",
        "edit": {"name": "APT-Y", "attributes": {"platforms": ["linux"]}},
    }


def test_propose_edit_with_nothing_to_change_is_refused() -> None:
    code, out = Server().run("reference-data", "propose", "edit", "REF-TA-01")

    assert code == 1
    assert "Nothing to change" in out


FINDING: dict[str, Any] = {
    "code": "FD-001",
    "statement": "Attacker moved laterally",
    "state": "unsupported",
    "review_state": "proposed",
    "confidence_label": None,
    "created_by": "ann",
    "updated_at": STAMP,
    "narrative": "",
    "why": "",
    "citations": [],
    "cited_by": [],
    "support": {
        "problems": [{"detail": "EV-009 is not registered"}],
        "refuted_by": [],
        "tree": {"code": "FD-001", "kind": "finding", "counted": True, "children": [], "end": None},
    },
}


def test_findings_show_prints_problems_and_that_it_cites_nothing() -> None:
    out = Server((200, FINDING)).ok("findings", "show", "INC-0001", "FD-001")

    assert "! EV-009 is not registered" in out
    assert "Cites nothing." in out


def test_findings_add_sends_citations_and_list_prints_them() -> None:
    server = Server(
        (201, FINDING),
        (
            200,
            {
                "items": [FINDING],
                "counts": {"all": 1, "supported": 0, "unsupported": 1, "refuted": 0, "cycle": 0},
            },
        ),
    )

    server.ok(
        "findings", "add", "INC-0001", "Attacker moved laterally",
        "--cite", "EV-001", "--locator", "line 2", "--confidence", "high",
    )  # fmt: skip
    server.ok("findings", "list", "INC-0001")

    assert server.sent()["statement"] == "Attacker moved laterally"
    assert server.sent()["confidence"] == 85
    assert server.sent()["citations"][0]["target"] == "EV-001"
    assert server.sent()["citations"][0]["locator"] == "line 2"


def test_review_show_prints_who_decided_and_why() -> None:
    claim = {
        "code": "FD-001",
        "kind": "finding",
        "review_state": "rejected",
        "claim": "x",
        "author": "agent:bot",
        "support": "unsupported",
        "counted_links": 0,
        "state": "unsupported",
        "reviewed_by": "lee",
        "reason": "No evidence",
        "citations": [],
        "relied_on_by": [],
    }

    out = Server((200, claim)).ok("review", "show", "INC-0001", "FD-001")

    assert "Reviewed by lee: No evidence" in out


def test_events_show_prints_the_original_timestamp() -> None:
    event: dict[str, Any] = {
        "code": "EVT-001",
        "kind": "logon",
        "review_state": "accepted",
        "description": "Logon",
        "time": STAMP,
        "end_time": None,
        "precision": "second",
        "skew": None,
        "recorded_time": STAMP,
        "recorded_at": STAMP,
        "author": "ann",
        "original_timestamp": "04/12/2026 10:00",
        "source_zone": "Europe/London",
        "observations": [],
        "threat_actors": [],
        "attack_patterns": [],
        "uncited": False,
        "citations": [],
        "created_by": "ann",
        "version": 1,
    }

    out = Server((200, event)).ok("events", "show", "INC-0001", "EVT-001")

    assert "Original     04/12/2026 10:00 (Europe/London)" in out


SAVED = {
    "name": "Hosts",
    "version": 2,
    "columns": ["time", "host"],
    "saved_by": "ann",
    "filters": {},
}


def test_timeline_filters_list_and_save_send_columns_and_filters() -> None:
    server = Server((200, [SAVED]), (201, SAVED))

    listed = server.ok("timeline", "filters", "list", "INC-0001")
    saved = server.ok(
        "timeline", "filters", "save", "INC-0001", "Hosts",
        "--host", "HO-001", "--columns", "time, host,",
    )  # fmt: skip

    assert "Hosts" in listed
    assert "time, host" in listed
    assert "Saved filter Hosts" in saved
    assert server.sent(1)["name"] == "Hosts"
    assert server.sent(1)["columns"] == ["time", "host"]


def test_timeline_show_resolves_a_saved_filter_and_refuses_an_unknown_one() -> None:
    saved = {**SAVED, "filters": {"host": ["HO-001"]}}
    shown = {
        "events": [],
        "total": 0,
        "matched": 0,
        "uncited": 0,
        "columns": [{"key": "time", "label": "Time"}],
    }
    server = Server((200, [saved]), (200, shown), (200, [saved]))

    server.ok("timeline", "show", "INC-0001", "--filter", "hosts", "--columns", "time")
    code, out = server.run("timeline", "show", "INC-0001", "--filter", "missing")

    assert server.params(1)["host"] == "HO-001"
    assert code == 1
    assert "No saved filter named 'missing'" in out


CLOCK_SKEW = {
    "host": {"code": "HO-001", "name": "fs-01"},
    "label": "+3m12s",
    "evidence": ["EV-001"],
    "recorded_at": STAMP,
    "recorded_by": "ann",
    "code": "CS-001",
    "review_state": "accepted",
}


def test_clock_skew_list_and_offset_forms() -> None:
    server = Server((200, [CLOCK_SKEW]))

    out = server.ok("clock-skew", "list", "INC-0001")

    assert only(server.requests[0]) == ("GET", f"{INC}/clock-skews")
    assert "+3m12s" in out


@pytest.mark.parametrize(
    ("offset", "seconds"),
    [("192", 192), ("+192", 192), ("-60", -60), ("+3m12s", 192), ("-1h", -3600), ("45s", 45)],
)
def test_clock_skew_set_reads_offsets(offset: str, seconds: int) -> None:
    server = Server((200, {**CLOCK_SKEW, "seconds": seconds}))

    code, out = server.run(
        "clock-skew", "set", "INC-0001", "HO-001", f"--offset={offset}", "--cite", "EV-001"
    )

    assert code == 0, out
    assert server.sent()["offset_seconds"] == seconds


@pytest.mark.parametrize("offset", ["12x", "3m4", "0s"])
def test_clock_skew_rejects_unreadable_offsets(offset: str) -> None:
    server = Server()

    code, out = server.run(
        "clock-skew", "set", "INC-0001", "HO-001", f"--offset={offset}", "--cite", "EV-001"
    )

    assert code == 1
    assert "Cannot read" in out
    assert server.requests == []


INCIDENT = {
    "code": "INC-0001",
    "title": "Finance intrusion",
    "status": "open",
    "your_role": "lead",
    "last_activity_at": STAMP,
    "counts": {"members": 2},
}


def test_incidents_list_filters_by_status_and_audit_passes_the_limit() -> None:
    closed = {**INCIDENT, "code": "INC-0002", "status": "closed"}
    audit = [{"occurred_at": STAMP, "author": "ann", "entity_type": "incident", "action": "create"}]
    server = Server((200, [INCIDENT, closed]), (200, audit))

    listed = server.ok("incidents", "list", "--status", "closed")
    shown = server.ok("incidents", "audit", "INC-0001", "--limit", "5")

    assert "INC-0002" in listed
    assert "INC-0001" not in listed
    assert server.params(1) == {"limit": "5"}
    assert "ann" in shown
    assert "create" in shown


def test_incident_create_refuses_a_malformed_member() -> None:
    code, out = Server().run("incidents", "create", "T", "--member", "no-role")

    assert code == 1
    assert "username:role" in out


def test_members_list_prints_roles() -> None:
    member = {
        "username": "ann",
        "role": "analyst",
        "version": 1,
        "added_by": "lee",
        "added_at": STAMP,
    }

    out = Server((200, [member])).ok("members", "list", "INC-0001")

    assert "ann" in out
    assert "analyst" in out


def test_imports_list_prints_each_import() -> None:
    batch = {
        "code": "IM-001",
        "source": "nmap scan",
        "author": "ann",
        "records": 7,
        "rolled_back_at": None,
        "status": "succeeded",
        "review_state": "proposed",
        "received_at": STAMP,
    }
    server = Server((200, [batch]))

    out = server.ok("imports", "list", "INC-0001")

    assert only(server.requests[0]) == ("GET", f"{INC}/imports")
    assert "IM-001" in out
    assert "nmap scan" in out


def test_whoami_prints_the_name_and_admin_flag() -> None:
    me = {"username": "ann", "display_name": "Ann Arden", "is_admin": True}

    out = Server((200, me)).ok("auth", "whoami")

    assert "ann (Ann Arden) Admin" in out


def test_validation_errors_given_as_a_list_are_joined() -> None:
    server = Server((422, {"detail": [{"msg": "bad one"}, "plain"]}))

    code, out = server.run("incidents", "list")

    assert code == 1
    assert "bad one; plain" in out


def test_incident_create_sends_members_and_default_markings() -> None:
    created = {
        **INCIDENT,
        "summary": "",
        "version": 1,
        "default_tlp": "RED",
        "default_pap": "AMBER",
    }
    server = Server((201, created))

    server.ok(
        "incidents", "create", "Finance intrusion",
        "--member", "ann:analyst", "--tlp", "RED", "--pap", "AMBER",
    )  # fmt: skip

    assert server.sent() == {
        "title": "Finance intrusion",
        "summary": "",
        "members": [{"username": "ann", "role": "analyst"}],
        "default_tlp": "RED",
        "default_pap": "AMBER",
    }


def test_import_records_can_filter_to_warnings() -> None:
    server = Server((200, {"items": [], "total": 0, "limit": 50, "offset": 0}))

    server.run("imports", "records", "INC-0001", "IM-001", "--warnings-only", "--type", "event")

    assert server.requests[0].url.query.decode().endswith("warnings_only=true")
    assert "type=event" in server.requests[0].url.query.decode()


def test_unfiltered_review_list_and_reference_search_send_plain_queries() -> None:
    counts = {"all": 0}
    server = Server((200, {"items": [], "counts": counts, "agents": []}), (200, {"items": []}))

    server.run("review", "list", "INC-0001")
    server.run("reference-data", "list", "threat_actor", "--q", "apt")

    assert server.requests[0].url.query == b""
    assert server.params(1)["q"] == "apt"
