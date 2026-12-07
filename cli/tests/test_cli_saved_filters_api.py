"""`filters` commands and `--saved` on every list command, against the Laravel contract."""

from typing import Any

import pytest
from cli_server import Server

BASE = "/api/incidents/INC-0001"


def saved(name: str = "Hot", query: str | None = "kind:host", list_: str = "observations") -> Any:
    return {
        "id": "s1",
        "name": name,
        "list": list_,
        "query": query,
        "columns": [],
        "saved_by": "ann",
        "saved_at": "2026-12-04T10:00:00Z",
        "version": 4,
    }


LISTS = [
    ("observations", "observations"),
    ("findings", "findings"),
    ("evidence", "evidence"),
    ("indicators", "indicators"),
    ("actions", "actions"),
    ("relationships", "relationships"),
    ("verdicts", "verdicts"),
    ("review", "review"),
    ("records", "records"),
]


@pytest.mark.parametrize(("group", "list_name"), LISTS)
def test_saved_looks_up_by_name_and_sends_its_query(group: str, list_name: str) -> None:
    server = Server((200, [saved(list_=list_name)]), (200, []))
    server.ok("--json", group, "list", "INC-0001", "--saved", "hot")
    assert server.requests[0].url.path == f"{BASE}/filters"
    assert server.params(0) == {"list": list_name}
    assert server.requests[1].url.path == f"{BASE}/{list_name}"
    assert server.params(1)["filter"] == "kind:host"


@pytest.mark.parametrize(("group", "list_name"), LISTS)
def test_saved_not_found_and_both_options_fail(group: str, list_name: str) -> None:
    code, out = Server((200, [])).run(group, "list", "INC-0001", "--saved", "nope")
    assert code != 0
    assert "No saved filter named 'nope'" in out
    server = Server()
    code, out = server.run(group, "list", "INC-0001", "--saved", "a", "--filter", "b")
    assert code != 0
    assert "not both" in out
    assert server.requests == []


def test_filters_list_requires_a_known_list() -> None:
    server = Server((200, [saved()]))
    out = server.ok("filters", "list", "INC-0001", "--list", "observations")
    assert "Hot" in out
    assert server.params() == {"list": "observations"}
    code, _ = Server().run("filters", "list", "INC-0001", "--list", "bogus")
    assert code != 0
    assert Server().run("filters", "list", "INC-0001")[0] != 0


def test_filters_save_creates_when_the_name_is_free() -> None:
    server = Server((200, []), (201, saved()))
    server.ok(
        "filters", "save", "INC-0001", "Hot", "--list", "observations", "--filter", "kind:host"
    )
    assert server.requests[1].method == "POST"
    assert server.requests[1].url.path == f"{BASE}/filters"
    assert server.sent(1) == {"list": "observations", "name": "Hot", "query": "kind:host"}


def test_filters_save_replaces_with_the_current_version() -> None:
    server = Server((200, [saved()]), (200, saved(query="kind:ip_address")))
    server.ok(
        "filters",
        "save",
        "INC-0001",
        "hot",
        "--list",
        "observations",
        "--filter",
        "kind:ip_address",
        "--columns",
        "code, name",
    )
    assert server.requests[1].method == "PUT"
    assert server.requests[1].url.path == f"{BASE}/filters/s1"
    assert server.sent(1) == {
        "name": "Hot",
        "version": 4,
        "query": "kind:ip_address",
        "columns": ["code", "name"],
    }


def test_filters_save_timeline_uses_structured_options() -> None:
    server = Server((200, []), (201, saved(list_="timeline", query=None)))
    server.ok(
        "filters",
        "save",
        "INC-0001",
        "Hosts",
        "--list",
        "timeline",
        "--host",
        "HO-001",
        "--columns",
        "time,event",
    )
    assert server.sent(1) == {
        "list": "timeline",
        "name": "Hosts",
        "filters": {"host": ["HO-001"]},
        "columns": ["time", "event"],
    }


def test_filters_save_timeline_takes_actor_basis_facts_and_the_filter_text() -> None:
    server = Server((200, []), (201, saved(list_="timeline", query=None)))
    server.ok(
        "filters",
        "save",
        "INC-0001",
        "Facts",
        "--list",
        "timeline",
        "--actor",
        "attacker",
        "--basis",
        "measured",
        "--facts",
        "--filter",
        "confidence:>=70",
    )
    assert server.sent(1)["filters"] == {
        "actor_side": ["attacker"],
        "basis": ["measured"],
        "facts": True,
        "filter": "confidence:>=70",
    }


def test_filters_save_rejects_the_wrong_kind_of_options() -> None:
    server = Server()
    assert server.run("filters", "save", "INC-0001", "x", "--list", "findings")[0]
    assert server.run("filters", "save", "INC-0001", "x", "--list", "findings", "--host", "H")[0]
    assert server.run("filters", "save", "INC-0001", "x", "--list", "findings", "--facts")[0]
    assert server.requests == []


def test_filters_delete_defaults_to_the_listed_version() -> None:
    server = Server((200, [saved()]), (204, b""), (200, [saved()]), (204, b""))
    server.ok("filters", "delete", "INC-0001", "Hot", "--list", "observations")
    assert server.requests[1].method == "DELETE"
    assert server.requests[1].url.path == f"{BASE}/filters/s1"
    assert server.params(1) == {"version": "4"}
    server.ok("filters", "delete", "INC-0001", "Hot", "--list", "observations", "--version", "9")
    assert server.params(3) == {"version": "9"}


def test_filters_delete_unknown_name_fails() -> None:
    code, out = Server((200, [])).run("filters", "delete", "INC-0001", "x", "--list", "findings")
    assert code != 0
    assert "No saved filter named 'x'" in out
