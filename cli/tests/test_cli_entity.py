"""The CLI entity commands against the Laravel API contract."""

import json
from pathlib import Path
from typing import Any, ClassVar

import pytest
import typer
from cli_server import Server

from imladris.cli.commands.entity import batch_key, parse_identifier

IDENTIFIER: dict[str, Any] = {
    "namespace": "ip",
    "value": "10.0.0.5",
    "valid_from": None,
    "valid_to": "2026-09-30T00:00:00+00:00",
    "source": "cmdb",
}
ENTITY: dict[str, Any] = {
    "id": "0a1b",
    "reference": "ENT-1",
    "kind": "server",
    "name": "WEB-03",
    "description": None,
    "identifiers": [IDENTIFIER],
    "revision_id": "7e57",
    "revision_number": 1,
    "recorded_at": "2026-12-10T09:00:00+00:00",
    "recorded_by": "priya",
    "reason": "CMDB import",
    "created_at": "2026-12-10T09:00:00+00:00",
    "merged_into": None,
}


class EntityServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("entity",)


def result(index: int, status: str, **extra: Any) -> dict[str, Any]:
    return {"index": index, "status": status, "entity": None, "matches": [], "errors": {}, **extra}


def test_parse_identifier_reads_windows_and_rejects_nonsense() -> None:
    parsed = parse_identifier("ip=10.0.0.5,from=2026-01-01,to=2026-09-30,source=cmdb")
    assert parsed == {
        "namespace": "ip",
        "value": "10.0.0.5",
        "valid_from": "2026-01-01",
        "valid_to": "2026-09-30",
        "source": "cmdb",
    }
    assert parse_identifier("hostname=web-03")["valid_to"] is None
    for bad in ("web-03", "colour=red", "ip=", "ip=1.1.1.1,until=x"):
        with pytest.raises(typer.Exit):
            parse_identifier(bad)


def test_list_follows_the_cursor_and_filters() -> None:
    server = EntityServer(
        (200, {"data": [ENTITY], "next_cursor": "abc"}),
        (200, {"data": [{**ENTITY, "reference": "ENT-2"}], "next_cursor": None}),
    )
    out = server.ok("list", "--kind", "server", "--q", "web")
    assert server.params(0) == {"kind": "server", "q": "web"}
    assert server.params(1) == {"kind": "server", "q": "web", "cursor": "abc"}
    assert "ENT-1" in out
    assert "ENT-2" in out


def test_show_prints_identifier_windows_and_passes_as_of() -> None:
    server = EntityServer((200, ENTITY))
    out = server.ok("show", "ENT-1", "--as-of", "2026-12-10T10:00:00Z")
    assert server.requests[0].url.path == "/api/v1/entities/ENT-1"
    assert server.params() == {"as_of": "2026-12-10T10:00:00Z"}
    assert "ip=10.0.0.5 (... to 2026-09-30T00:00:00+00:00)" in out
    assert "Revision 1 (7e57)" in out


def test_resolve_sends_namespace_value_and_time_and_a_miss_exits_1() -> None:
    server = EntityServer(
        (200, ENTITY),
        (404, {"message": "No Entity held that identifier", "code": "entity.not_found"}),
    )
    server.ok("resolve", "ip", "10.0.0.5", "--at", "2026-09-01T00:00:00Z")
    assert server.requests[0].url.path == "/api/v1/entities/resolve"
    assert server.params(0) == {
        "namespace": "ip",
        "value": "10.0.0.5",
        "at": "2026-09-01T00:00:00Z",
    }
    code, out = server.run("resolve", "ip", "10.0.0.9")
    assert code == 1
    assert "No Entity held" in out


def test_register_sends_parsed_identifiers_and_a_clash_prints_the_match() -> None:
    clash = {
        "message": "An identifier is already active",
        "code": "entity.identifier_clash",
        "matches": [{"requested": IDENTIFIER, "existing": IDENTIFIER, "entity": ENTITY}],
    }
    server = EntityServer((201, ENTITY), (409, clash))
    server.ok(
        "register",
        "WEB-03",
        "--identifier",
        "hostname=web-03",
        "--identifier",
        "ip=10.0.0.5,to=2026-09-30",
        "--reason",
        "CMDB import",
    )
    sent = server.sent(0)
    assert server.requests[0].url.path == "/api/v1/entities"
    assert sent["kind"] == "server"
    assert [i["namespace"] for i in sent["identifiers"]] == ["hostname", "ip"]
    assert sent["identifiers"][1]["valid_to"] == "2026-09-30"
    assert sent["reason"] == "CMDB import"
    code, _ = server.run("register", "DB-02", "--identifier", "ip=10.0.0.5")
    assert code == 1
    code, out = server.run("register", "DB-02")
    assert code == 1
    assert "at least one --identifier" in out


def test_revise_sends_the_whole_entity_based_on_the_revision_it_read() -> None:
    open_ip = {**IDENTIFIER, "valid_to": None}
    server = EntityServer(
        (200, {**ENTITY, "identifiers": [open_ip]}), (200, {**ENTITY, "revision_number": 2})
    )
    server.ok(
        "revise",
        "ENT-1",
        "--reason",
        "Moved",
        "--end-identifier",
        "ip=10.0.0.5,to=2026-09-30",
        "--add-identifier",
        "ip=10.0.0.9,from=2026-09-30",
    )
    assert server.requests[1].method == "PATCH"
    sent = server.sent(1)
    assert sent["based_on"] == "7e57"
    assert sent["reason"] == "Moved"
    assert sent["name"] == "WEB-03"
    assert [(i["value"], i["valid_from"], i["valid_to"]) for i in sent["identifiers"]] == [
        ("10.0.0.5", None, "2026-09-30"),
        ("10.0.0.9", "2026-09-30", None),
    ]


def test_revise_refuses_to_end_an_identifier_it_does_not_hold_open() -> None:
    server = EntityServer((200, ENTITY))
    code, out = server.run(
        "revise", "ENT-1", "--reason", "x", "--end-identifier", "ip=10.0.0.5,to=2026-10-01"
    )
    assert code == 1
    assert "no open-ended window" in out
    assert len(server.requests) == 1


def test_history_lists_revisions() -> None:
    revision = {
        "id": "r1",
        "number": 2,
        "recorded_at": "2026-12-10T11:00:00+00:00",
        "recorded_by": "priya",
        "agent_run_id": None,
        "reason": "Moved",
        **{k: ENTITY[k] for k in ("kind", "name", "description", "identifiers")},
    }
    server = EntityServer((200, {"data": [revision], "next_cursor": None}))
    out = server.ok("history", "ENT-1")
    assert server.requests[0].url.path == "/api/v1/entities/ENT-1/revisions"
    assert "Moved" in out


def write_csv(path: Path, rows: int) -> Path:
    lines = ["name,kind,hostname,ip,fqdn"]
    lines += [f"SRV-{n:03d},server,srv-{n:03d},10.1.0.{n};10.2.0.{n}," for n in range(1, rows + 1)]
    path.write_text("\n".join(lines) + "\n")
    return path


def test_import_batches_a_csv_and_gives_each_batch_a_stable_key(tmp_path: Path) -> None:
    inventory = write_csv(tmp_path / "estate.csv", 250)

    def batch_replies() -> list[tuple[int, Any]]:
        return [
            (
                200,
                {"results": [result(i, "created") for i in range(size)]},
            )
            for size in (100, 100, 50)
        ]

    first = EntityServer(*batch_replies())
    out = first.ok("import", str(inventory))
    assert [len(first.sent(i)["items"]) for i in range(3)] == [100, 100, 50]
    assert "250 items: 250 created" in out
    sent = first.sent(0)
    assert sent["reason"] == "Estate inventory import"
    assert sent["items"][0]["identifiers"] == [
        {
            "namespace": "hostname",
            "value": "srv-001",
            "valid_from": None,
            "valid_to": None,
            "source": "import:estate.csv",
        },
        *[
            {
                "namespace": "ip",
                "value": f"10.{n}.0.1",
                "valid_from": None,
                "valid_to": None,
                "source": "import:estate.csv",
            }
            for n in (1, 2)
        ],
    ]

    second = EntityServer(*batch_replies())
    second.ok("import", str(inventory))
    keys = [r.headers["idempotency-key"] for r in first.requests]
    assert keys == [r.headers["idempotency-key"] for r in second.requests]
    assert len(set(keys)) == 3


def test_import_reports_clashes_and_invalid_items_and_exits_1(tmp_path: Path) -> None:
    inventory = write_csv(tmp_path / "estate.csv", 3)
    clash = {
        "requested": IDENTIFIER,
        "existing": IDENTIFIER,
        "entity": ENTITY,
    }
    server = EntityServer(
        (
            200,
            {
                "results": [
                    result(0, "existing", entity=ENTITY),
                    result(1, "clash", matches=[clash]),
                    result(2, "invalid", errors={"name": ["The name field is required."]}),
                ]
            },
        )
    )
    code, out = server.run("import", str(inventory))
    assert code == 1
    assert "3 items: 0 created, 1 already registered, 1 clashes, 1 invalid" in out
    assert "item 2 (SRV-002): clash" in out
    assert "ip=10.0.0.5 is held by ENT-1 WEB-03" in out
    assert "item 3 (SRV-003): invalid, The name field is required." in out


def test_import_reads_a_json_list_and_rejects_an_unknown_csv_column(tmp_path: Path) -> None:
    listing = tmp_path / "estate.json"
    listing.write_text(
        json.dumps(
            [
                {
                    "kind": "server",
                    "name": "WEB-03",
                    "identifiers": [{"namespace": "hostname", "value": "web-03"}],
                }
            ]
        )
    )
    server = EntityServer((200, {"results": [result(0, "created")]}))
    server.ok("import", str(listing), "--reason", "Quarterly")
    sent = server.sent()
    assert sent["reason"] == "Quarterly"
    assert sent["items"][0]["identifiers"][0]["source"] == "import:estate.json"

    bad = tmp_path / "bad.csv"
    bad.write_text("name,colour\nWEB-03,red\n")
    code, out = EntityServer().run("import", str(bad))
    assert code == 1
    assert "unknown: colour" in out


def test_batch_key_depends_only_on_the_batch() -> None:
    one = [{"name": "A", "identifiers": []}]
    assert batch_key(one) == batch_key([{"identifiers": [], "name": "A"}])
    assert batch_key(one) != batch_key([{"name": "B", "identifiers": []}])


def test_merge_sends_the_target_and_the_revision_it_read() -> None:
    server = EntityServer(
        (200, ENTITY), (200, {**ENTITY, "reference": "ENT-91", "merged_into": "ENT-88"})
    )
    out = server.ok("merge", "ENT-91", "--into", "ENT-88", "--reason", "Same machine")
    assert server.requests[1].method == "POST"
    assert server.requests[1].url.path.endswith("/entities/ENT-91/merge")
    assert server.sent(1) == {"into": "ENT-88", "based_on": "7e57", "reason": "Same machine"}
    assert "Merged ENT-91 into ENT-88" in out


def test_split_moves_named_identifiers_without_a_source_and_defaults_the_kind() -> None:
    created = {**ENTITY, "reference": "ENT-2", "name": "DB-02"}
    server = EntityServer((200, ENTITY), (201, {"source": ENTITY, "created": created}))
    out = server.ok(
        "split",
        "ENT-1",
        "--name",
        "DB-02",
        "--move",
        "ip=10.0.0.5,to=2026-09-30",
        "--reason",
        "Moved",
    )
    sent = server.sent(1)
    assert sent["kind"] == "server"
    assert sent["based_on"] == "7e57"
    assert sent["identifiers"] == [
        {"namespace": "ip", "value": "10.0.0.5", "valid_from": None, "valid_to": "2026-09-30"}
    ]
    assert "created ENT-2" in out


def test_split_of_a_merged_entity_undoes_the_merge_with_only_a_reason() -> None:
    merged = {**ENTITY, "reference": "ENT-2", "merged_into": "ENT-1"}
    restored = {**merged, "merged_into": None}
    server = EntityServer((200, merged), (201, {"source": ENTITY, "created": restored}))
    out = server.ok("split", "ENT-2", "--reason", "Different hosts")
    assert server.sent(1) == {"based_on": "7e57", "reason": "Different hosts"}
    assert "Undid the merge of ENT-2 into ENT-1" in out


def test_split_of_a_live_entity_needs_a_name_and_identifiers() -> None:
    server = EntityServer((200, ENTITY))
    code, out = server.run("split", "ENT-1", "--reason", "Moved")
    assert code != 0
    assert "--name" in out
