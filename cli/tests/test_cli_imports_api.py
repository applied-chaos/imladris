"""The CLI's imports commands against the Laravel API's contract (ADR 0005, 0020)."""

import json
from pathlib import Path
from typing import Any

import pytest
from cli_server import Server as ScriptedServer

from imladris.cli.commands import imports as imports_command


class Server(ScriptedServer):
    prefix = ("imports",)


BATCH: dict[str, Any] = {
    "code": "IM-001",
    "status": "succeeded",
    "source": "EDR export",
    "bundle_version": "2.0",
    "sha256": "ab" * 32,
    "problems": [],
    "author": "ann",
    "author_kind": "human",
    "author_issuer": None,
    "received_at": "2026-12-04T10:00:00+00:00",
    "finished_at": "2026-12-04T10:00:01+00:00",
    "review_state": "accepted",
    "records": 2,
    "created": 2,
    "matched": 0,
    "warnings": 0,
    "rolled_back_at": None,
    "rolled_back_by": None,
    "review": {"proposed": 0, "accepted": 2, "rejected": 0},
    "rolled_back": 0,
    "counts": [
        {
            "type": "observation",
            "records": 2,
            "created": 2,
            "matched": 0,
            "review": {"proposed": 0, "accepted": 2, "rejected": 0},
        }
    ],
    "validation_warnings": [],
    "duplicates": [],
    "version": 2,
}
QUEUED = {**BATCH, "status": "queued", "source": None, "bundle_version": None, "records": 0}
FAILED = {**QUEUED, "status": "failed", "problems": ["record v1: verdict: not one of the values"]}
BASE = "/api/incidents/INC-0001/imports"


@pytest.fixture(autouse=True)
def fast_polling(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(imports_command, "POLL_SECONDS", 0)


def bundle(tmp_path: Path, name: str = "bundle.json") -> Path:
    path = tmp_path / name
    path.write_text(json.dumps({"bundle_version": "2.0", "source": "x", "records": []}))
    return path


def test_push_sends_json_and_reports_the_import(tmp_path: Path) -> None:
    server = Server((201, {"batch": BATCH, "already_imported": False}))
    code, out = server.run("push", "INC-0001", str(bundle(tmp_path)))
    assert code == 0, out
    assert server.requests[0].url.path == BASE
    assert server.requests[0].headers["content-type"] == "application/json"
    assert "Imported." in out
    assert "IM-001  EDR export  bundle v2.0" in out


def test_push_sends_ndjson_for_ndjson_files(tmp_path: Path) -> None:
    server = Server((200, {"batch": BATCH, "already_imported": True}))
    code, out = server.run("push", "INC-0001", str(bundle(tmp_path, "scan.ndjson")))
    assert code == 0, out
    assert server.requests[0].headers["content-type"] == "application/x-ndjson"
    assert "Already imported; nothing changed." in out


def test_push_waits_for_a_queued_bundle_until_it_succeeds(tmp_path: Path) -> None:
    server = Server(
        (202, {"batch": QUEUED, "already_imported": False}),
        (200, {**QUEUED, "status": "running"}),
        (200, BATCH),
    )
    code, out = server.run("push", "INC-0001", str(bundle(tmp_path)))
    assert code == 0, out
    assert [r.url.path for r in server.requests] == [BASE, f"{BASE}/IM-001", f"{BASE}/IM-001"]
    assert "Imported." in out


def test_push_reports_the_problems_of_a_bundle_the_worker_refused(tmp_path: Path) -> None:
    server = Server((202, {"batch": QUEUED, "already_imported": False}), (200, FAILED))
    code, out = server.run("push", "INC-0001", str(bundle(tmp_path)))
    assert code == 1
    assert "IM-001 was refused and changed nothing" in out
    assert "record v1: verdict" in out


def test_push_no_wait_returns_the_queued_import(tmp_path: Path) -> None:
    server = Server((202, {"batch": QUEUED, "already_imported": False}))
    code, out = server.run("push", "INC-0001", str(bundle(tmp_path)), "--no-wait")
    assert code == 0, out
    assert len(server.requests) == 1
    assert "Queued as IM-001" in out
    assert "Status: queued" in out


def test_push_prints_every_problem_of_an_inline_refusal(tmp_path: Path) -> None:
    errors = {"bundle": ["record a: bad address", "record b: bad address"]}
    server = Server(
        (422, {"message": "record a: bad address (and 1 more error)", "errors": errors})
    )
    code, out = server.run("push", "INC-0001", str(bundle(tmp_path)))
    assert code == 1
    assert "record a" in out
    assert "record b" in out


def test_show_prints_status_and_problems() -> None:
    server = Server((200, FAILED))
    code, out = server.run("show", "INC-0001", "IM-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/IM-001"
    assert "Status: failed" in out
    assert "problem: record v1" in out


def test_show_prints_the_parser_that_produced_the_bundle() -> None:
    parser = {
        "name": "linux",
        "version": "0.1.0",
        "options": {"year": 2025, "tz": "UTC"},
        "mapping_sha256": "cd" * 32,
    }
    code, out = Server((200, {**BATCH, "parser": parser})).run("show", "INC-0001", "IM-001")
    assert code == 0, out
    assert "Parser: linux 0.1.0" in out
    assert "year=2025" in out
    assert "tz=UTC" in out
    assert f"mapping sha256: {'cd' * 32}" in out
    assert (
        "Parser:"
        not in Server((200, {**BATCH, "parser": None})).run("show", "INC-0001", "IM-001")[1]
    )
    assert "Parser:" not in Server((200, BATCH)).run("show", "INC-0001", "IM-001")[1]


def test_records_passes_its_filters() -> None:
    page = {
        "total": 1,
        "items": [
            {
                "code": "HO-001",
                "type": "observation",
                "record": "fs-01",
                "outcome": "created",
                "warnings": ["duplicates HO-009"],
                "review_state": "proposed",
                "tombstoned": False,
            }
        ],
    }
    server = Server((200, page))
    code, out = server.run(
        "records", "INC-0001", "IM-001", "--type", "observation", "--warnings-only"
    )
    assert code == 0, out
    params = server.requests[0].url.params
    assert (params["type"], params["warnings_only"]) == ("observation", "1")
    assert "HO-001" in out
    assert "duplicates HO-009" in out


def test_rollback_previews_then_confirms_with_the_code() -> None:
    preview = {
        "code": "IM-001",
        "counts": {"observation": 2},
        "total": 2,
        "dependents": [
            {
                "claim": "VD-001",
                "kind": "verdict",
                "author": "bob",
                "author_kind": "human",
                "cites": "HO-001",
                "effect": "cited record tombstoned",
            }
        ],
    }
    server = Server(
        (200, preview),
        (200, {**BATCH, "rolled_back_at": "2026-12-04T11:00:00+00:00", "rolled_back_by": "ann"}),
    )

    code, out = server.run("rollback", "INC-0001", "IM-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/IM-001/rollback-preview"
    assert "would tombstone 2 records: 2 observation" in out
    assert "VD-001 (bob) cites HO-001" in out

    code, out = server.run("rollback", "INC-0001", "IM-001", "--confirm", "IM-001")
    assert code == 0, out
    assert server.requests[1].method == "POST"
    assert json.loads(server.requests[1].content) == {"confirm": "IM-001"}
    assert "ROLLED BACK by ann" in out


def test_rollback_with_dependents_previews_the_set_then_confirms() -> None:
    preview = {
        "code": "IM-001",
        "imports": [
            {
                "code": "IM-002",
                "source": "evtx",
                "author": "ann",
                "author_kind": "human",
                "counts": {"event": 1},
                "total": 1,
            },
            {
                "code": "IM-001",
                "source": "nmap",
                "author": "ann",
                "author_kind": "human",
                "counts": {"observation": 3},
                "total": 3,
            },
        ],
        "total": 4,
        "blockers": [
            {
                "claim": "RL-001",
                "kind": "relationship",
                "author": "alice",
                "author_kind": "human",
                "cites": "HO-001",
                "effect": "blocks the rollback",
            }
        ],
    }
    done = {
        "root": "IM-001",
        "rolled_back_at": "2026-12-04T11:00:00+00:00",
        "rolled_back_by": "lead",
        "imports": [
            {**BATCH, "code": "IM-002", "rolled_back_at": "2026-12-04T11:00:00+00:00"},
            {**BATCH, "rolled_back_at": "2026-12-04T11:00:00+00:00"},
        ],
    }
    server = Server((200, preview), (200, done))

    code, out = server.run("rollback", "INC-0001", "IM-001", "--with-dependents")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/IM-001/rollback-preview"
    assert server.requests[0].url.params["with_dependents"] == "1"
    assert "with 2 Imports, newest first, would tombstone 4 records" in out
    assert "IM-002 (evtx, ann): 1 event" in out
    assert "RL-001 (alice) rests on HO-001" in out
    assert "Blocked until these are withdrawn" in out
    assert "--confirm" not in out

    code, out = server.run(
        "rollback", "INC-0001", "IM-001", "--with-dependents", "--confirm", "IM-001"
    )
    assert code == 0, out
    assert json.loads(server.requests[1].content) == {
        "confirm": "IM-001",
        "with_dependents": True,
    }
    assert "Rolled back IM-002, IM-001 by lead" in out


def test_restore_and_accept_post_to_their_routes() -> None:
    restored = {
        "code": "HO-001",
        "type": "observation",
        "record": "fs-01",
        "outcome": "created",
        "warnings": [],
        "review_state": "accepted",
        "tombstoned": False,
    }
    accepted = {
        "status": "succeeded",
        "total": 2,
        "done": 1,
        "accepted": ["HO-001"],
        "skipped": [{"code": "FD-002", "reason": "no evidence"}],
        "problems": [],
    }
    server = Server((200, restored), (200, accepted))

    code, out = server.run("restore", "INC-0001", "IM-001", "HO-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/IM-001/records/HO-001/restore"
    assert "Restored HO-001: fs-01" in out

    code, out = server.run("accept", "INC-0001", "IM-001")
    assert code == 0, out
    assert server.requests[1].url.path == f"{BASE}/IM-001/accept"
    assert "Accepted 1: HO-001" in out
    assert "Left proposed FD-002: no evidence" in out


def _run(status: str, done: int, **more: Any) -> dict[str, Any]:
    return {
        "status": status,
        "total": 5000,
        "done": done,
        "accepted": [],
        "skipped": [],
        "problems": [],
        **more,
    }


def test_accept_waits_for_a_queued_run(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(imports_command, "POLL_SECONDS", 0)
    finished = _run("succeeded", 2, accepted=["HO-001", "HO-002"])
    server = Server((202, _run("queued", 0)), (200, _run("running", 1)), (200, finished))

    code, out = server.run("accept", "INC-0001", "IM-001")

    assert code == 0, out
    assert [r.method for r in server.requests] == ["POST", "GET", "GET"]
    assert server.requests[1].url.path == f"{BASE}/IM-001/accept"
    assert "Accepted 2: HO-001, HO-002" in out


def test_accept_reports_a_stopped_run(monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setattr(imports_command, "POLL_SECONDS", 0)
    server = Server((202, _run("queued", 0)), (200, _run("failed", 40, problems=["worker died"])))

    code, out = server.run("accept", "INC-0001", "IM-001")

    assert code != 0
    assert "stopped after 40 of 5000" in out
    assert "worker died" in out


def test_accept_no_wait_returns_the_queued_run() -> None:
    server = Server((202, _run("queued", 0)))

    code, out = server.run("accept", "INC-0001", "IM-001", "--no-wait")

    assert code == 0, out
    assert len(server.requests) == 1
    assert "Accept queued: 0 of 5000" in out


def test_schema_reads_the_published_schema() -> None:
    server = Server((200, {"$id": "urn:imladris:import-bundle", "title": "BundleIn"}))
    code, out = server.run("schema")
    assert code == 0, out
    assert server.requests[0].url.path == "/api/import-bundle/schema"
    assert json.loads(out)["title"] == "BundleIn"
