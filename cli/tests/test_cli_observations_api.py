"""The CLI's observations commands against the Laravel API's contract (ADR 0001, 0016)."""

from typing import Any

import pytest
from cli_server import Server

OBS: dict[str, Any] = {
    "code": "HO-001",
    "kind": "host",
    "name": "fs-01",
    "attributes": {"name": "fs-01", "os": "Windows"},
    "created_by": "ann",
    "author_kind": "human",
    "review_state": "accepted",
    "created_at": "2026-12-04T10:00:00+00:00",
    "updated_at": "2026-12-04T10:00:00+00:00",
    "relationships": 0,
    "merged_into": None,
    "version": 3,
}
CITATION = {
    "id": "c1c1",
    "evidence": "EV-001",
    "evidence_title": "Log",
    "stance": "supports",
    "locator": "line 2",
    "excerpt": "",
    "cited_by": "ann",
    "cited_at": "2026-12-04T10:00:00+00:00",
    "version": 2,
}
DETAIL = {**OBS, "outgoing": [], "incoming": [], "citations": [CITATION]}
BASE = "/api/incidents/INC-0001/observations"


def obs(*args: str) -> tuple[Server, int, str]:
    server = Server((201, OBS))
    code, out = server.run("observations", "add", "INC-0001", *args)
    return server, code, out


def test_add_sends_each_kind_in_the_api_shape() -> None:
    server, code, out = obs("host", "fs-01", "--os", "Windows", "--host-type", "virtual")
    assert code == 0, out
    assert server.requests[0].url.path == BASE
    assert server.sent() == {
        "kind": "host",
        "name": "fs-01",
        "os": "Windows",
        "host_type": "virtual",
    }
    assert "Recorded HO-001" in out

    assert obs("ip", "10.0.0.1")[0].sent() == {"kind": "ip_address", "address": "10.0.0.1"}
    assert obs("domain", "a.example")[0].sent() == {"kind": "domain_name", "name": "a.example"}
    assert obs("network", "10.0.0.0/8")[0].sent() == {"kind": "network", "cidr": "10.0.0.0/8"}
    assert obs("identity", "Finance", "--identity-class", "group")[0].sent() == {
        "kind": "identity",
        "name": "Finance",
        "identity_class": "group",
    }
    assert obs("threat-actor", "Heron", "--threat-actor-type", "criminal")[0].sent() == {
        "kind": "threat_actor",
        "name": "Heron",
        "threat_actor_types": ["criminal"],
    }
    assert obs(
        "software",
        "OpenSSH",
        "--vendor",
        "OpenBSD",
        "--product-version",
        "9.2",
        "--cpe",
        "cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*",
        "--language",
        "C",
    )[0].sent() == {
        "kind": "software",
        "name": "OpenSSH",
        "vendor": "OpenBSD",
        "product_version": "9.2",
        "cpe": "cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*",
        "languages": ["C"],
    }
    assert obs("mutex", "Global\\Evil", "--host", "HO-001")[0].sent() == {
        "kind": "mutex",
        "name": "Global\\Evil",
        "host": "HO-001",
    }
    assert obs("x509-certificate", "ab" * 32)[0].sent() == {
        "kind": "x509_certificate",
        "sha256": "ab" * 32,
    }
    assert obs(
        "registry-key",
        "HKLM\\Software\\Run",
        "--host",
        "HO-001",
        "--value-name",
        "evil",
        "--value-data",
        "c:\\x.exe",
        "--data-type",
        "REG_SZ",
    )[0].sent() == {
        "kind": "registry_key",
        "key": "HKLM\\Software\\Run",
        "host": "HO-001",
        "value_name": "evil",
        "value_data": "c:\\x.exe",
        "data_type": "REG_SZ",
    }
    assert obs("url", "https://evil.example/a")[0].sent() == {
        "kind": "url",
        "value": "https://evil.example/a",
    }
    assert obs(
        "network-traffic",
        "IP-002",
        "--src",
        "IP-001",
        "--protocol",
        "ipv4",
        "--protocol",
        "tcp",
        "--start",
        "2026-01-02T03:04:05+00:00",
        "--dst-port",
        "443",
        "--bytes-out",
        "10",
    )[0].sent() == {
        "kind": "network_traffic",
        "dst": "IP-002",
        "src": "IP-001",
        "protocols": ["ipv4", "tcp"],
        "start": "2026-01-02T03:04:05+00:00",
        "dst_port": 443,
        "bytes_out": 10,
    }
    assert obs("email-address", "a@example.com", "--display-name", "Ann")[0].sent() == {
        "kind": "email_address",
        "value": "a@example.com",
        "display_name": "Ann",
    }
    assert obs(
        "email-message",
        "m1@example.com",
        "--subject",
        "Hi",
        "--date",
        "2025-12-05T10:15:00+01:00",
        "--from",
        "EA-001",
        "--sender",
        "EA-002",
        "--to",
        "EA-003",
        "--to",
        "EA-004",
        "--cc",
        "EA-005",
        "--bcc",
        "EA-006",
        "--attachment",
        "FI-001",
        "--received-line",
        "from a by b",
    )[0].sent() == {
        "kind": "email_message",
        "message_id": "m1@example.com",
        "subject": "Hi",
        "date": "2025-12-05T10:15:00+01:00",
        "from": "EA-001",
        "sender": "EA-002",
        "to": ["EA-003", "EA-004"],
        "cc": ["EA-005"],
        "bcc": ["EA-006"],
        "attachments": ["FI-001"],
        "received_lines": ["from a by b"],
    }
    assert obs(
        "process",
        "cmd.exe /c whoami",
        "--host",
        "HO-001",
        "--image",
        "FI-002",
        "--user",
        "UA-001",
        "--parent",
        "PR-001",
        "--pid",
        "4242",
        "--process-guid",
        "{abc}",
        "--created-time",
        "2026-01-02T03:04:05+00:00",
        "--cwd",
        "C:\\",
        "--integrity-level",
        "high",
    )[0].sent() == {
        "kind": "process",
        "command_line": "cmd.exe /c whoami",
        "host": "HO-001",
        "image": "FI-002",
        "user": "UA-001",
        "parent": "PR-001",
        "pid": 4242,
        "process_guid": "{abc}",
        "created_time": "2026-01-02T03:04:05+00:00",
        "cwd": "C:\\",
        "integrity_level": "high",
    }
    assert obs("exposure", "HO-001", "--cve", "CVE-2020-0796", "--confidence", "high")[
        0
    ].sent() == {
        "kind": "exposure",
        "target": "HO-001",
        "vulnerability": "CVE-2020-0796",
        "confidence": 85,
    }
    assert obs("file", "a.exe", "--path", "C:\\a.exe", "--sha256", "ab")[0].sent() == {
        "kind": "file",
        "name": "a.exe",
        "path": "C:\\a.exe",
        "sha256": "ab",
    }


def test_service_is_split_into_port_and_protocol_with_product_version() -> None:
    server, code, out = obs(
        "service", "445/tcp", "--host", "HO-001", "--product", "Samba", "--product-version", "4.1"
    )
    assert code == 0, out
    assert server.sent() == {
        "kind": "service",
        "port": 445,
        "protocol": "tcp",
        "host": "HO-001",
        "product": "Samba",
        "product_version": "4.1",
    }
    assert obs("service", "445")[1] == 1


def test_user_account_needs_an_account_type_before_any_request() -> None:
    server, code, out = obs("user-account", "svc_backup")
    assert code == 1
    assert "--account-type" in out
    assert server.requests == []
    server, code, _ = obs("user-account", "svc_backup", "--account-type", "windows-domain")
    assert server.sent() == {
        "kind": "user_account",
        "login": "svc_backup",
        "account_type": "windows-domain",
    }


def test_edit_sends_the_version_and_requires_it() -> None:
    server = Server((200, {**OBS, "version": 4}))
    code, out = server.run(
        "observations", "edit", "INC-0001", "HO-001", "--version", "3", "--os", "Linux"
    )
    assert code == 0, out
    assert server.requests[0].method == "PATCH"
    assert server.requests[0].url.path == f"{BASE}/HO-001"
    assert server.sent() == {"os": "Linux", "version": 3}

    server = Server()
    assert server.run("observations", "edit", "INC-0001", "HO-001", "--os", "x")[0] == 2
    assert server.requests == []

    server = Server((200, OBS))
    server.run(
        "observations", "edit", "INC-0001", "SV-001", "--version", "1", "--product-version", "2"
    )
    assert server.sent() == {"product_version": "2", "version": 1}


def test_stale_edit_prints_the_current_observation() -> None:
    server = Server((409, {"message": "The record changed since you read it.", "current": OBS}))
    code, out = server.run(
        "observations", "edit", "INC-0001", "HO-001", "--version", "1", "--os", "x"
    )
    assert code == 1
    assert "changed since you read it" in out
    assert '"version": 3' in out


def test_show_renders_the_version_and_citations() -> None:
    server = Server((200, DETAIL))
    code, out = server.run("observations", "show", "INC-0001", "HO-001")
    assert code == 0, out
    assert "Version" in out
    assert "c1c1" in out
    assert "EV-001" in out
    assert "line 2" in out


def test_list_passes_filters() -> None:
    listing = [{**OBS, "relationships": 2}]
    server = Server((200, listing))
    code, out = server.run("observations", "list", "INC-0001", "--kind", "ip_address", "--q", "10.")
    assert code == 0, out
    assert dict(server.requests[0].url.params) == {"kind": "ip_address", "q": "10."}
    assert "HO-001" in out


def test_list_sends_the_filter_string_untouched_with_paging() -> None:
    server = Server((200, [OBS]))
    flt = 'kind:host -state:rejected author:"jane smith" tlp:>=amber created:2026-01-01..2026-02-01'
    out = server.ok(
        "observations", "list", "INC-0001", "--filter", flt, "--limit", "20", "--offset", "40"
    )
    assert server.params() == {"filter": flt, "limit": "20", "offset": "40"}
    assert "HO-001" in out


@pytest.mark.parametrize(
    "flt",
    [
        "kind:host,ip_address",
        "attr:os=windows",
        'attr:name~"web 01"',
        "ip:10.0.0.0/8",
        "ip:2001:db8::/32",
        "verdict:malicious",
        "-verdict:none",
        "related:HO-001",
        "related:HO-001/uses",
        "on:HO-003",
        "seen:2026-01-01",
        "seen:>=2026-01-01",
        "seen:2026-01-01..2026-02-01",
        "merged:only",
        "cve:CVE-2024-1234",
        "cvss:>=7",
        "kev:yes",
    ],
)
def test_list_sends_each_observation_filter_form_verbatim(flt: str) -> None:
    server = Server((200, [OBS]))
    server.ok("observations", "list", "INC-0001", "--filter", flt)
    assert server.params() == {"filter": flt}


def test_list_filter_422_names_the_field_and_fails() -> None:
    body = {"message": "Invalid.", "errors": {"filter": ['Unknown field "colour" in filter.']}}
    code, out = Server((422, body)).run(
        "observations", "list", "INC-0001", "--filter", "colour:red"
    )
    assert code != 0
    assert 'Unknown field "colour"' in out


def test_cite_and_uncite_with_version() -> None:
    server = Server((201, CITATION))
    code, out = server.run(
        "observations", "cite", "INC-0001", "HO-001", "EV-001", "--stance", "refutes"
    )
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/HO-001/citations"
    assert server.sent()["evidence"] == "EV-001"
    assert server.sent()["stance"] == "refutes"

    server = Server((204, None))
    server.replies = [(204, "")]
    code, out = server.run("observations", "uncite", "INC-0001", "HO-001", "c1c1", "--version", "2")
    assert code == 0, out
    assert server.requests[0].method == "DELETE"
    assert server.requests[0].url.path == f"{BASE}/HO-001/citations/c1c1"
    assert server.requests[0].url.params["version"] == "2"
    assert Server().run("observations", "uncite", "INC-0001", "HO-001", "c1c1")[0] == 2


def test_history_renders_entries_and_the_next_cursor() -> None:
    page = {
        "total": 3,
        "entries": [
            {
                "id": 12,
                "occurred_at": "2026-12-04T10:00:00+00:00",
                "author": "lead",
                "subject": "Observation HO-001",
                "action": "edited",
                "changes": [{"field": "os", "before": "Windows", "after": "Linux"}],
            }
        ],
        "next_cursor": 12,
    }
    server = Server((200, page))
    code, out = server.run("observations", "history", "INC-0001", "HO-001", "--limit", "1")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/HO-001/history"
    assert dict(server.requests[0].url.params) == {"limit": "1"}
    assert "#12" in out
    assert "edited" in out
    assert "os: Windows -> Linux" in out
    assert "1 of 3 entries" in out
    assert "--cursor 12" in out

    server = Server((200, {**page, "next_cursor": None}))
    server.run("observations", "history", "INC-0001", "HO-001", "--cursor", "12")
    assert dict(server.requests[0].url.params) == {"cursor": "12"}


PREVIEW = {
    "survivor": {**OBS, "code": "HO-001"},
    "absorbed": {**OBS, "code": "HO-002", "name": "fs-01.corp"},
    "fields": [
        {"field": "os", "survivor": "Win 2019", "absorbed": "Win 2022", "state": "conflict"},
        {"field": "host_type", "survivor": None, "absorbed": "virtual", "state": "absorbed_only"},
    ],
    "moves": [
        {"name": "relationships", "label": "Relationships", "count": 2, "collisions": []},
        {
            "name": "references",
            "label": "Services and Files on the Host",
            "count": 1,
            "collisions": [{"absorbed": "SV-002", "survivor": "SV-001"}],
        },
    ],
    "proposed": [{"code": "RL-003", "author": "agent:bot", "author_kind": "agent"}],
}


def test_merge_preview_shows_fields_moves_collisions_and_proposed() -> None:
    server = Server((200, PREVIEW))
    code, out = server.run(
        "observations", "merge", "INC-0001", "HO-002", "--into", "HO-001", "--preview"
    )
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/HO-002/merge-preview"
    assert server.requests[0].url.params["into"] == "HO-001"
    assert "HO-002 fs-01.corp (version 3) would be absorbed by HO-001 fs-01 (version 3)" in out
    assert "conflict" in out
    assert "absorbed_only" in out
    assert "2 Relationships" in out
    assert "SV-002 already exists on the survivor as SV-001" in out
    assert "Still proposed: RL-003 by agent:bot" in out


def test_merge_sends_resolutions_and_citations() -> None:
    done = {
        "id": "m1",
        "absorbed": "HO-002",
        "survivor": OBS,
        "duplicate_of": {"code": "RL-001"},
        "moves": [],
    }
    server = Server((201, done))
    code, out = server.run(
        "observations",
        "merge",
        "INC-0001",
        "HO-002",
        "--into",
        "HO-001",
        "--keep",
        "os=absorbed",
        "--version",
        "2",
        "--into-version",
        "3",
        "--cite",
        "EV-001",
        "--locator",
        "row 4",
    )
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/HO-002/merge"
    body = server.sent()
    assert body["into"] == "HO-001"
    assert body["version"] == 2
    assert body["into_version"] == 3
    assert body["resolutions"] == {"os": "absorbed"}
    assert body["citations"][0]["evidence"] == "EV-001"
    assert body["citations"][0]["locator"] == "row 4"
    assert "recorded RL-001 duplicate-of (merge m1)" in out

    server = Server()
    assert server.run("observations", "merge", "INC-0001", "HO-002", "--into", "HO-001")[0] == 1
    assert server.requests == []
    code, out = server.run(
        "observations", "merge", "INC-0001", "HO-002", "--into", "HO-001", "--cite", "EV-001"
    )
    assert code == 1
    assert "--version and --into-version" in out
    assert server.requests == []


def test_merge_validation_message_is_shown() -> None:
    server = Server(
        (
            422,
            {
                "message": "Choose which value to keep for os.",
                "errors": {"resolutions": ["Choose which value to keep for os."]},
            },
        )
    )
    code, out = server.run(
        "observations", "merge", "INC-0001", "HO-002", "--into", "HO-001", "--cite", "EV-001",
        "--version", "2", "--into-version", "3",
    )  # fmt: skip
    assert code == 1
    assert "Choose which value to keep for os" in out


def test_merges_and_unmerge() -> None:
    row = {
        "id": "m1",
        "survivor": "HO-001",
        "absorbed": "HO-002",
        "duplicate_of": "RL-001",
        "merged_by": "ann",
        "merged_at": "2026-12-04T10:00:00+00:00",
        "reversed": False,
        "reversed_by": None,
        "reversed_at": None,
    }
    server = Server((200, [row]))
    code, out = server.run("observations", "merges", "INC-0001", "HO-001")
    assert code == 0, out
    assert server.requests[0].url.path == f"{BASE}/HO-001/merges"
    assert "active" in out

    server = Server((200, {**row, "reversed": True}))
    code, out = server.run("observations", "unmerge", "INC-0001", "m1")
    assert code == 0, out
    assert server.requests[0].method == "POST"
    assert server.requests[0].url.path == "/api/incidents/INC-0001/merges/m1/reverse"
    assert "Reversed: HO-002 is separate from HO-001 again" in out
