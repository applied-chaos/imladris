"""The CLI's reference-data commands against the Laravel API's contract (ADR 0008, 0011, 0016)."""

from collections.abc import Callable
from pathlib import Path
from typing import Any

import pytest
from cli_server import Reply, Server

from imladris.cli.commands import reference_data

ITEM = {
    "code": "REF-IS-01",
    "kind": "intrusion_set",
    "name": "Grey Heron",
    "external_id": None,
    "description": "Banks",
    "attributes": {"aliases": ["HERON-7"], "motivation": "Financial"},
    "version": 2,
    "updated_at": "2026-12-04T10:00:00+00:00",
    "attack_patterns": 1,
}
DETAIL = {
    **ITEM,
    "uses": [
        {
            "code": "REF-AP-0001",
            "kind": "attack_pattern",
            "name": "Spraying",
            "external_id": "T1110.003",
        }
    ],
    "used_by": [],
    "attributed_to": [],
    "history": [],
}
JOB = {
    "id": "7c0f",
    "status": "queued",
    "source": "attack.json",
    "counts": None,
    "skipped": 0,
    "error": None,
    "created_at": "2026-12-04T10:00:00+00:00",
    "finished_at": None,
}
DONE = {
    **JOB,
    "status": "succeeded",
    "counts": {"attack_pattern": 2, "relations": 1, "vulnerability": 0},
    "skipped": 3,
}
PROPOSAL: dict[str, Any] = {
    "id": "p1",
    "action": "create",
    "state": "proposed",
    "kind": "intrusion_set",
    "name": "Quiet Ferry",
    "reference": None,
    "change": {},
    "proposed_by": "ann",
    "proposed_at": "2026-12-04T10:00:00+00:00",
    "reviewed_by": None,
    "reason": "",
    "version": 1,
}


def can(edit: bool) -> Reply:
    return 200, {"can_edit": edit, "can_propose": not edit, "items": []}


def test_list_shows_versions_and_the_last_sync() -> None:
    listing = {
        "can_edit": True,
        "can_propose": False,
        "items": [ITEM],
        "total": 1,
        "counts": {},
        "last_sync": {"source": "attack.json", "at": "2026-12-04T10:00:00+00:00", "counts": {}},
    }
    server = Server((200, listing))

    code, output = server.run("reference-data", "list", "intrusion_set", "--q", "heron")

    assert code == 0, output
    assert server.requests[0].url.params["q"] == "heron"
    assert "REF-IS-01" in output
    assert "Grey Heron" in output
    assert "1 item(s); last synced from attack.json" in output


def test_show_prints_the_version_and_relations_without_incident_links() -> None:
    server = Server((200, DETAIL))

    code, output = server.run("reference-data", "show", "REF-IS-01")

    assert code == 0, output
    assert "Version        2" in output
    assert "T1110.003 Spraying" in output


def test_edit_sends_the_version_and_only_what_changed() -> None:
    server = Server(can(True), (200, ITEM))

    code, output = server.run(
        "reference-data",
        "edit",
        "REF-IS-01",
        "--version",
        "2",
        "--description",
        "Banks",
        "--alias",
        "H7",
    )

    assert code == 0, output
    assert server.requests[1].method == "PATCH"
    assert server.sent(1) == {
        "version": 2,
        "description": "Banks",
        "attributes": {"aliases": ["H7"]},
    }


def test_add_sends_malware_and_tool_attributes() -> None:
    server = Server(can(True), (201, ITEM), can(True), (201, ITEM))

    code, out = server.run(
        "reference-data", "add", "malware", "Cobalt Strike", "--external-id", "S0154",
        "--alias", "Beacon", "--platform", "Windows", "--malware-type", "backdoor",
        "--single-sample",
    )  # fmt: skip
    assert code == 0, out
    assert server.sent(1) == {
        "kind": "malware",
        "name": "Cobalt Strike",
        "external_id": "S0154",
        "description": "",
        "attributes": {
            "aliases": ["Beacon"],
            "platforms": ["Windows"],
            "is_family": False,
            "malware_types": ["backdoor"],
        },
    }

    code, out = server.run(
        "reference-data", "add", "tool", "PsExec", "--tool-type", "remote-access"
    )
    assert code == 0, out
    assert server.sent(3)["attributes"] == {"tool_types": ["remote-access"]}


def test_propose_add_accepts_a_family_without_an_external_id() -> None:
    server = Server((201, PROPOSAL))
    code, out = server.run("reference-data", "propose", "add", "malware", "Qakbot", "--is-family")
    assert code == 0, out
    assert server.sent()["create"]["external_id"] is None
    assert server.sent()["create"]["attributes"] == {"is_family": True}


def test_edit_requires_the_version() -> None:
    server = Server()

    code, _ = server.run("reference-data", "edit", "REF-IS-01", "--name", "x")

    assert code == 2
    assert server.requests == []


def test_a_stale_edit_prints_the_current_item() -> None:
    server = Server(can(True), (409, {"message": "The record changed.", "current": ITEM}))

    code, output = server.run(
        "reference-data", "edit", "REF-IS-01", "--version", "1", "--name", "x"
    )

    assert code == 1
    assert "409: The record changed." in output
    assert '"version": 2' in output


def test_an_analyst_is_pointed_at_propose_instead_of_editing() -> None:
    server = Server(can(False))

    code, output = server.run("reference-data", "add", "threat_actor", "X")

    assert code == 1
    assert "propose" in output
    assert len(server.requests) == 1


def test_relate_posts_the_type_and_target() -> None:
    server = Server((201, DETAIL))

    code, output = server.run("reference-data", "relate", "REF-IS-01", "uses", "T1110.003")

    assert code == 0, output
    assert server.requests[0].url.path == "/api/reference-data/REF-IS-01/relations"
    assert server.sent() == {"type": "uses", "target": "T1110.003"}


def test_propose_list_accept_and_reject() -> None:
    proposed = Server((201, PROPOSAL))
    code, output = proposed.run("reference-data", "propose", "add", "intrusion_set", "Quiet Ferry")
    assert code == 0, output
    assert proposed.sent()["action"] == "create"
    assert proposed.sent()["create"]["name"] == "Quiet Ferry"
    assert "Proposed." in output

    listed = Server((200, [PROPOSAL]))
    code, output = listed.run("reference-data", "proposals", "--state", "proposed")
    assert code == 0, output
    assert listed.requests[0].url.params["state"] == "proposed"
    assert "Quiet Ferry" in output

    accepted = Server((200, {**PROPOSAL, "state": "accepted"}))
    code, output = accepted.run("reference-data", "accept", "p1")
    assert code == 0, output
    assert accepted.requests[0].url.path == "/api/reference-data/proposals/p1/accept"
    assert "Accepted." in output

    rejected = Server((200, {**PROPOSAL, "state": "rejected", "reason": "Duplicate"}))
    code, output = rejected.run("reference-data", "reject", "p1", "--reason", "Duplicate")
    assert code == 0, output
    assert rejected.sent() == {"reason": "Duplicate"}
    assert "Reason: Duplicate" in output


@pytest.fixture
def bundle(tmp_path: Path) -> Path:
    path = tmp_path / "attack.json"
    path.write_text('{"type": "bundle", "objects": []}')
    return path


@pytest.fixture(autouse=True)
def no_waiting(monkeypatch: pytest.MonkeyPatch) -> Callable[[], None]:
    monkeypatch.setattr(reference_data, "POLL_SECONDS", 0)
    return lambda: None


def test_import_uploads_then_waits_for_the_background_load(bundle: Path) -> None:
    server = Server((202, JOB), (200, {**JOB, "status": "running"}), (200, DONE))

    code, output = server.run("reference-data", "import", str(bundle))

    assert code == 0, output
    assert [r.url.path for r in server.requests] == [
        "/api/reference-data/imports",
        "/api/reference-data/imports/7c0f",
        "/api/reference-data/imports/7c0f",
    ]
    assert b"attack.json" in server.requests[0].content
    assert "Loaded attack.json: 2 attack_pattern, 1 relations (3 skipped)" in output


def test_import_can_return_the_job_without_waiting(bundle: Path) -> None:
    server = Server((202, JOB))

    code, output = server.run("reference-data", "import", str(bundle), "--no-wait")

    assert code == 0, output
    assert len(server.requests) == 1
    assert "Queued attack.json as import 7c0f" in output


def test_import_reports_a_failed_load(bundle: Path) -> None:
    server = Server(
        (202, JOB), (200, {**JOB, "status": "failed", "error": "Not a STIX 2.1 bundle"})
    )

    code, output = server.run("reference-data", "import", str(bundle))

    assert code == 1
    assert "Import failed: Not a STIX 2.1 bundle" in output


def test_import_gives_up_waiting_but_says_how_to_look_again(bundle: Path) -> None:
    server = Server((202, JOB), (200, JOB))

    code, output = server.run("reference-data", "import", str(bundle), "--timeout", "0")

    assert code == 1
    assert "still queued" in output
    assert "reference-data imports 7c0f" in output


def test_imports_shows_one_job() -> None:
    server = Server((200, DONE))

    code, output = server.run("reference-data", "imports", "7c0f")

    assert code == 0, output
    assert "succeeded" in output
    assert "2 attack_pattern" in output
