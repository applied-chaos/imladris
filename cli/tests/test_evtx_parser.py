"""The EVTX parser turns public sample logs into Import Bundles (ADR 0005)."""

import hashlib
import json
from pathlib import Path
from typing import Any

import httpx
import pytest
from jsonschema import Draft202012Validator
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.commands import parse as parse_command
from imladris.cli.main import app
from imladris.cli.output import State
from imladris.cli.parsers import evtx as evtx_parser

DATA = Path(__file__).parent / "data"
SCHEMA = json.loads(
    (Path(__file__).parents[2] / "resources/schemas/import-bundle.schema.json").read_text()
)
EVIDENCE = "EV-0007"


def run(tmp_path: Path, sample: str, *flags: str) -> tuple[dict[str, Any], str]:
    out = tmp_path / "bundle.json"
    result = CliRunner().invoke(
        app,
        ["parse", "evtx", str(DATA / sample), "-o", str(out), "--evidence", EVIDENCE, *flags],
    )
    assert result.exit_code == 0, result.output
    bundle: dict[str, Any] = json.loads(out.read_text())
    return bundle, result.output


def schema_problems(bundle: dict[str, Any]) -> list[str]:
    root = {k: v for k, v in SCHEMA.items() if k != "$defs"}
    problems = [e.message for e in Draft202012Validator(root).iter_errors(bundle | {"records": []})]
    names = {"observation": "ObservationRecord", "relationship": "RelationshipRecord"}
    names["event"] = "EventRecord"
    for record in bundle["records"]:
        sub = {"$ref": f"#/$defs/{names[record['type']]}", "$defs": SCHEMA["$defs"]}
        problems += [
            f"{record['id']}: {e.message}" for e in Draft202012Validator(sub).iter_errors(record)
        ]
    return problems


def events(bundle: dict[str, Any]) -> list[dict[str, Any]]:
    return [r for r in bundle["records"] if r["type"] == "event"]


def observations(bundle: dict[str, Any], kind: str) -> list[dict[str, Any]]:
    return [
        r["data"]
        for r in bundle["records"]
        if r["type"] == "observation" and r["data"]["kind"] == kind
    ]


def test_account_changes_become_events_citing_the_evtx_by_record_id(tmp_path: Path) -> None:
    bundle, _ = run(tmp_path, "new-user-security.evtx")

    assert schema_problems(bundle) == []
    assert (bundle["bundle_version"], bundle["source"]) == ("2.0", "Windows event log")
    sha = hashlib.sha256((DATA / "new-user-security.evtx").read_bytes()).hexdigest()
    assert [(e["kind"], e["citations"]) for e in events(bundle)] == [
        ("other", [{"evidence": EVIDENCE, "sha256": sha, "locator": f"EventRecordID={n}"}])
        for n in (112, 113, 116)
    ]
    created = events(bundle)[0]
    assert (
        created["description"]
        == "User account IE8Win7\\IEUser created by WORKGROUP\\WIN-QALA5Q3KJ43$"
    )
    assert (created["time"], created["original_timestamp"]) == (
        "2013-10-23T16:22:39.973500Z",
        "2013-10-23T16:22:39.9735000Z",
    )
    assert [h["name"] for h in observations(bundle, "host")] == ["IE8Win7"]
    logins = [u["login"] for u in observations(bundle, "user_account")]
    assert "IE8Win7\\IEUser" in logins
    assert "Builtin\\Administrators" in logins


def test_event_id_adds_to_the_curated_set(tmp_path: Path) -> None:
    bundle, _ = run(tmp_path, "new-user-security.evtx", "--event-id", "4728")

    assert len(events(bundle)) == 4
    assert schema_problems(bundle) == []


def descriptions(bundle: dict[str, Any], prefix: str) -> list[str]:
    return [e["description"] for e in events(bundle) if e["description"].startswith(prefix)]


def relationships(bundle: dict[str, Any], kind: str) -> list[dict[str, Any]]:
    return [
        r
        for r in bundle["records"]
        if r["type"] == "relationship" and r["relationship_type"] == kind
    ]


def test_logons_and_privileges_read_from_a_real_security_log(tmp_path: Path) -> None:
    bundle, _ = run(tmp_path, "security.evtx")

    assert schema_problems(bundle) == []
    assert len(descriptions(bundle, "Logon of ")) == 583
    assert len(descriptions(bundle, "Special privileges assigned to ")) == 459
    assert len(events(bundle)) == 583 + 459 + 8
    assert {h["name"] for h in observations(bundle, "host")} == {"37L4247F27-25", "WIN-03DLIIOFRRA"}
    assert relationships(bundle, "logged-on-to")
    assert relationships(bundle, "member-of")


def test_failed_logon_names_the_source_address_without_claiming_authentication(
    tmp_path: Path,
) -> None:
    bundle, _ = run(tmp_path, "Security_short_selected.evtx")

    assert schema_problems(bundle) == []
    assert descriptions(bundle, "") == [
        "Failed logon for TEMPORAL\\Administrator (type 10) on temporal "
        "from 23.94.153.202, status 0xc000006d"
    ]
    assert [i["address"] for i in observations(bundle, "ip_address")] == ["23.94.153.202"]
    assert relationships(bundle, "authenticated-as") == []


def test_sysmon_log_maps_processes_connections_files_and_registry(tmp_path: Path) -> None:
    bundle, output = run(tmp_path, "sysmon.evtx")

    assert schema_problems(bundle) == []
    kinds = [e["kind"] for e in events(bundle)]
    assert {k: kinds.count(k) for k in set(kinds)} == {
        "execution": 227,
        "file": 34,
        "other": 24,
        "network": 2,
    }
    assert len(relationships(bundle, "communicates-with")) == 2
    ping = next(f for f in observations(bundle, "file") if f["path"].endswith("PING.EXE"))
    assert ping["sha256"] == "8f16a431c919a0aa7c9466ec1cdc1e721f30eb5c8182835585a1b74abecb1920"
    assert "damaged" in output


def test_conversion_is_repeatable(tmp_path: Path) -> None:
    first, _ = run(tmp_path, "sysmon.evtx")
    second, _ = run(tmp_path, "sysmon.evtx")

    assert first == second


def entry(xml_body: str, provider: str, event_id: int) -> evtx_parser.Entry:
    ns = "http://schemas.microsoft.com/win/2004/08/events/event"
    return evtx_parser._entry(
        f'<Event xmlns="{ns}"><System><Provider Name="{provider}"/><EventID>{event_id}</EventID>'
        '<TimeCreated SystemTime="2024-05-01T10:00:00.5Z"/><EventRecordID>9</EventRecordID>'
        f"<Computer>srv01</Computer></System>{xml_body}</Event>"
    )


def mapped(e: evtx_parser.Entry) -> dict[str, Any]:
    builder = evtx_parser.Builder()
    evtx_parser._add_event(
        builder, e, evtx_parser.CURATED[(e.sysmon, e.event_id)], "EV-1", "ab" * 32
    )
    return {"event": builder.events[0], "obs": builder.observations, "rel": builder.relationships}


def data(**fields: str) -> str:
    return (
        "<EventData>"
        + "".join(f'<Data Name="{k}">{v}</Data>' for k, v in fields.items())
        + "</EventData>"
    )


def test_process_creation_4688_names_the_image_and_command_line() -> None:
    result = mapped(
        entry(
            data(
                SubjectUserName="ann",
                SubjectDomainName="CORP",
                NewProcessName="C:\\Windows\\System32\\cmd.exe",
                CommandLine="cmd /c whoami",
            ),
            "Microsoft-Windows-Security-Auditing",
            4688,
        )
    )

    assert result["event"]["kind"] == "execution"
    assert result["event"]["description"] == (
        "Process C:\\Windows\\System32\\cmd.exe started by CORP\\ann: cmd /c whoami"
    )
    assert [o["data"]["name"] for o in result["obs"].values() if o["data"]["kind"] == "file"] == [
        "cmd.exe"
    ]


def test_service_install_7045_and_log_cleared_1102() -> None:
    service = mapped(
        entry(
            data(ServiceName="evil", ImagePath='"C:\\tmp\\evil.exe" -k x'),
            "Service Control Manager",
            7045,
        )
    )
    cleared = mapped(
        entry(
            "<UserData><LogFileCleared><SubjectUserName>ann</SubjectUserName>"
            "<SubjectDomainName>CORP</SubjectDomainName></LogFileCleared></UserData>",
            "Microsoft-Windows-Eventlog",
            1102,
        )
    )

    assert service["event"]["description"].startswith("Service evil installed on srv01")
    assert cleared["event"]["description"] == "Audit log cleared on srv01 by CORP\\ann"


def test_sysmon_dns_query_resolves_the_name_to_its_answers() -> None:
    result = mapped(
        entry(
            data(
                Image="C:\\x\\beacon.exe",
                QueryName="c2.example.net",
                QueryResults="::ffff:203.0.113.9;",
            ),
            "Microsoft-Windows-Sysmon",
            22,
        )
    )

    kinds = {o["data"]["kind"] for o in result["obs"].values()}
    assert {"domain_name", "ip_address", "file", "host"} <= kinds
    assert {r["relationship_type"] for r in result["rel"].values()} == {
        "communicates-with",
        "resolves-to",
        "found-on",
    }


def test_the_log_must_be_evidence_first(tmp_path: Path) -> None:
    runner = CliRunner()
    sample = str(DATA / "new-user-security.evtx")

    neither = runner.invoke(app, ["parse", "evtx", sample])

    assert neither.exit_code == 1
    assert "Give --evidence EV-0001, --incident INC-0001 or both" in neither.output


def test_a_file_that_is_not_evtx_is_refused(tmp_path: Path) -> None:
    junk = tmp_path / "junk.evtx"
    junk.write_bytes(b"not a log" * 100)

    result = CliRunner().invoke(app, ["parse", "evtx", str(junk), "--evidence", EVIDENCE])

    assert result.exit_code == 1
    assert "Not a readable EVTX file" in result.output


def test_incident_option_uploads_the_log_first_and_cites_the_new_code(
    tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    monkeypatch.setattr(parse_command, "EVIDENCE_POLL_SECONDS", 0)
    seen: list[tuple[str, str]] = []
    pending = {"code": "EV-0004", "status": "pending"}

    def handle(request: httpx.Request) -> httpx.Response:
        seen.append((request.method, request.url.path))
        if request.url.path == "/api/evidence/upload-policy":
            return httpx.Response(200, json={"path": "inline", "threshold_bytes": 2**40})
        if request.method == "POST":
            return httpx.Response(201, json=pending)
        if request.url.path.endswith("/evidence"):
            return httpx.Response(200, json=[])
        return httpx.Response(200, json={"code": "EV-0004", "status": "registered"})

    client = httpx.Client(transport=httpx.MockTransport(handle), base_url="http://t")
    state = State(api_factory=lambda *_: CliApi(client))
    out = tmp_path / "b.json"

    result = CliRunner().invoke(
        app,
        [
            "parse",
            "evtx",
            str(DATA / "new-user-security.evtx"),
            "--incident",
            "INC-0001",
            "-o",
            str(out),
        ],
        obj=state,
    )

    assert result.exit_code == 0, result.output
    assert seen == [
        ("GET", "/api/incidents/INC-0001/evidence"),
        ("GET", "/api/evidence/upload-policy"),
        ("POST", "/api/incidents/INC-0001/evidence"),
        ("GET", "/api/incidents/INC-0001/evidence/EV-0004"),
    ]
    assert {c["evidence"] for e in events(json.loads(out.read_text())) for c in e["citations"]} == {
        "EV-0004"
    }


SAMPLE = DATA / "new-user-security.evtx"


def evidence_server(items: list[dict[str, Any]]) -> tuple[State, list[tuple[str, str]]]:
    seen: list[tuple[str, str]] = []

    def handle(request: httpx.Request) -> httpx.Response:
        seen.append((request.method, request.url.path))
        if request.method == "GET" and request.url.path == "/api/incidents/INC-0001/evidence":
            return httpx.Response(200, json=items)
        return httpx.Response(500)

    client = httpx.Client(transport=httpx.MockTransport(handle), base_url="http://t")
    return State(api_factory=lambda *_: CliApi(client)), seen


def test_registered_evidence_with_the_same_hash_is_reused_not_uploaded(tmp_path: Path) -> None:
    sha = hashlib.sha256(SAMPLE.read_bytes()).hexdigest()
    state, seen = evidence_server([{"code": "EV-0002", "sha256": sha, "status": "registered"}])
    out = tmp_path / "b.json"

    result = CliRunner().invoke(
        app,
        ["parse", "evtx", str(SAMPLE), "--incident", "INC-0001", "-o", str(out)],
        obj=state,
    )

    assert result.exit_code == 0, result.output
    assert all(method == "GET" for method, _ in seen)
    assert {c["evidence"] for e in events(json.loads(out.read_text())) for c in e["citations"]} == {
        "EV-0002"
    }


@pytest.mark.parametrize(
    ("items", "message"),
    [
        ([], "INC-0001 has no Evidence EV-0002"),
        ([{"code": "EV-0002", "sha256": "ab" * 32, "status": "pending"}], "not registered"),
        ([{"code": "EV-0002", "sha256": "ab" * 32, "status": "registered"}], "different bytes"),
    ],
)
def test_evidence_with_incident_is_validated(
    tmp_path: Path, items: list[dict[str, Any]], message: str
) -> None:
    state, _ = evidence_server(items)

    result = CliRunner().invoke(
        app,
        ["parse", "evtx", str(SAMPLE), "--incident", "INC-0001", "--evidence", "EV-0002"],
        obj=state,
    )

    assert result.exit_code == 1
    assert message in result.output


def test_evidence_with_incident_passes_when_registered_and_matching(tmp_path: Path) -> None:
    sha = hashlib.sha256(SAMPLE.read_bytes()).hexdigest()
    state, _ = evidence_server([{"code": "EV-0002", "sha256": sha, "status": "registered"}])

    result = CliRunner().invoke(
        app,
        ["parse", "evtx", str(SAMPLE), "--incident", "INC-0001", "--evidence", "EV-0002",
         "-o", str(tmp_path / "b.json")],
        obj=state,
    )  # fmt: skip

    assert result.exit_code == 0, result.output


def users(result: dict[str, Any]) -> list[dict[str, Any]]:
    return [o["data"] for o in result["obs"].values() if o["data"]["kind"] == "user_account"]


def test_sids_fill_user_id_upper_cased_from_4720_4732_and_4624() -> None:
    sid = "S-1-5-21-1-2-3-1001"
    created = mapped(
        entry(
            data(TargetUserName="bob", TargetDomainName="CORP", TargetSid=sid.lower()),
            "Microsoft-Windows-Security-Auditing",
            4720,
        )
    )
    added = mapped(
        entry(
            data(MemberSid=sid, TargetUserName="Admins", TargetDomainName="CORP"),
            "Microsoft-Windows-Security-Auditing",
            4732,
        )
    )
    logon = mapped(
        entry(
            data(TargetUserName="bob", TargetDomainName="CORP", TargetUserSid=sid),
            "Microsoft-Windows-Security-Auditing",
            4624,
        )
    )

    assert [u["user_id"] for u in users(created) if u["login"] == "CORP\\bob"] == [sid]
    assert [u["user_id"] for u in users(added) if u["account_type"] == "windows"] == [sid]
    assert [u["user_id"] for u in users(logon)] == [sid]


def test_a_missing_or_placeholder_sid_leaves_user_id_out() -> None:
    logon = mapped(
        entry(
            data(TargetUserName="bob", TargetDomainName="CORP", TargetUserSid="-"),
            "Microsoft-Windows-Security-Auditing",
            4624,
        )
    )

    assert "user_id" not in users(logon)[0]


def test_sysmon_process_imphash_is_stored_on_the_file() -> None:
    result = mapped(
        entry(
            data(
                Image="C:\\x\\a.exe",
                Hashes=f"SHA256={'AB' * 32},IMPHASH={'CD' * 16}",
            ),
            "Microsoft-Windows-Sysmon",
            1,
        )
    )
    empty = mapped(
        entry(
            data(Image="C:\\x\\b.dll", Hashes=f"SHA256={'AB' * 32},IMPHASH={'0' * 32}"),
            "Microsoft-Windows-Sysmon",
            1,
        )
    )

    files = [o["data"] for o in result["obs"].values() if o["data"]["kind"] == "file"]
    assert files[0]["imphash"] == "cd" * 16
    assert all(
        "imphash" not in o["data"] for o in empty["obs"].values() if o["data"]["kind"] == "file"
    )
