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
    assert (bundle["bundle_version"], bundle["source"]) == ("2.1", "Windows event log")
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
        "other": 32,
        "network": 2,
    }
    assert len(relationships(bundle, "communicates-with")) == 2
    assert len(observations(bundle, "process")) == 240
    assert len(observations(bundle, "registry_key")) == 30
    assert len(observations(bundle, "network_traffic")) == 2
    assert len(relationships(bundle, "drops")) == 34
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


def sysmon(event_id: int, **fields: str) -> dict[str, Any]:
    return mapped(entry(data(**fields), "Microsoft-Windows-Sysmon", event_id))


def kind(result: dict[str, Any], name: str) -> list[dict[str, Any]]:
    return [o["data"] for o in result["obs"].values() if o["data"]["kind"] == name]


CHILD = "{11111111-1111-1111-1111-111111111111}"
PARENT = "{22222222-2222-2222-2222-222222222222}"


def test_sysmon_process_has_parent_image_user_and_creation_time() -> None:
    result = sysmon(
        1,
        UtcTime="2024-05-01 09:59:59.250",
        ProcessGuid=CHILD,
        ProcessId="4242",
        Image="C:\\Windows\\System32\\cmd.exe",
        CommandLine="cmd /c whoami",
        CurrentDirectory="C:\\Users\\ann\\",
        IntegrityLevel="High",
        User="CORP\\ann",
        Hashes=f"SHA256={'AB' * 32}",
        ParentProcessGuid=PARENT,
        ParentProcessId="100",
        ParentImage="C:\\Windows\\explorer.exe",
        ParentCommandLine="explorer.exe",
    )

    child, parent = (
        next(p for p in kind(result, "process") if p.get("process_guid") == guid)
        for guid in (CHILD.lower(), PARENT.lower())
    )
    assert child["created_time"] == "2024-05-01T09:59:59.250Z"
    assert child["pid"] == 4242
    assert child["integrity_level"] == "High"
    assert child["cwd"] == "C:\\Users\\ann\\"
    by_id = {o["id"]: o["data"] for o in result["obs"].values()}
    assert by_id[child["image"]]["sha256"] == "ab" * 32
    assert by_id[child["user"]]["login"] == "CORP\\ann"
    assert child["parent"] in [o["id"] for o in result["obs"].values()]
    assert by_id[parent["image"]]["name"] == "explorer.exe"
    assert "parent" not in parent
    assert "created_time" not in parent
    assert result["event"]["description"].endswith("(parent C:\\Windows\\explorer.exe)")


def test_process_creation_4688_keys_the_process_on_pid_and_event_time() -> None:
    result = mapped(
        entry(
            data(
                SubjectUserName="ann",
                SubjectDomainName="CORP",
                NewProcessName="C:\\x\\a.exe",
                NewProcessId="0x1a4",
                CommandLine="a.exe -q",
            ),
            "Microsoft-Windows-Security-Auditing",
            4688,
        )
    )

    (process,) = kind(result, "process")
    assert process["pid"] == 420
    assert process["created_time"] == "2024-05-01T10:00:00.500000Z"
    assert "process_guid" not in process
    assert "parent" not in process


def test_a_process_with_no_guid_and_no_time_is_not_a_record() -> None:
    builder = evtx_parser.Builder()
    host = builder.host("srv01")

    assert builder.process(host, pid=4) is None


def test_sysmon_connection_becomes_a_flow_linked_to_its_process() -> None:
    result = sysmon(
        3,
        UtcTime="2024-05-01 10:00:00.123",
        ProcessGuid=CHILD,
        Image="C:\\x\\a.exe",
        Protocol="tcp",
        SourceIp="10.0.0.5",
        SourcePort="51514",
        DestinationIp="203.0.113.9",
        DestinationPort="443",
    )

    (flow,) = kind(result, "network_traffic")
    by_id = {o["id"]: o["data"] for o in result["obs"].values()}
    assert flow["protocols"] == ["ipv4", "tcp"]
    assert flow["start"] == "2024-05-01T10:00:00.123Z"
    assert (flow["src_port"], flow["dst_port"]) == (51514, 443)
    assert by_id[flow["dst"]]["address"] == "203.0.113.9"
    assert by_id[flow["src"]]["address"] == "10.0.0.5"
    assert by_id[flow["process"]]["process_guid"] == CHILD.lower()
    assert flow in kind(result, "network_traffic")
    assert result["event"]["description"].startswith("C:\\x\\a.exe opened a tcp connection")


def test_sysmon_registry_value_splits_key_and_value_name() -> None:
    result = sysmon(
        13,
        EventType="SetValue",
        ProcessGuid=CHILD,
        Image="C:\\x\\a.exe",
        TargetObject="HKLM\\Software\\Microsoft\\Windows\\CurrentVersion\\Run\\Updater",
        Details="DWORD (0x00000001)",
    )
    key = sysmon(
        12,
        EventType="CreateKey",
        ProcessGuid=CHILD,
        Image="C:\\x\\a.exe",
        TargetObject="HKLM\\Software\\Evil",
    )

    (value,) = kind(result, "registry_key")
    assert value["key"] == "HKLM\\Software\\Microsoft\\Windows\\CurrentVersion\\Run"
    assert value["value_name"] == "Updater"
    assert value["data_type"] == "REG_DWORD"
    assert value["modified_time"] == "2024-05-01T10:00:00.500000Z"
    assert kind(key, "registry_key")[0]["key"] == "HKLM\\Software\\Evil"
    assert "value_name" not in kind(key, "registry_key")[0]


def test_security_4657_names_the_key_value_and_type() -> None:
    result = mapped(
        entry(
            data(
                SubjectUserName="ann",
                SubjectDomainName="CORP",
                ObjectName="\\REGISTRY\\MACHINE\\SOFTWARE\\Evil",
                ObjectValueName="Run",
                NewValue="calc.exe",
                NewValueType="REG_SZ",
                ProcessName="C:\\x\\a.exe",
            ),
            "Microsoft-Windows-Security-Auditing",
            4657,
        )
    )

    (key,) = kind(result, "registry_key")
    assert (key["value_name"], key["value_data"], key["data_type"]) == ("Run", "calc.exe", "REG_SZ")
    assert not kind(result, "process")


def test_sysmon_file_create_drops_from_the_process_and_dns_links_it_to_the_domain() -> None:
    created = sysmon(11, ProcessGuid=CHILD, Image="C:\\x\\a.exe", TargetFilename="C:\\x\\b.dll")
    dns = sysmon(
        22, ProcessGuid=CHILD, Image="C:\\x\\a.exe", QueryName="evil.example", QueryResults=""
    )

    drops = [r for r in created["rel"].values() if r["relationship_type"] == "drops"]
    assert len(drops) == 1
    process_id = next(o["id"] for o in created["obs"].values() if o["data"]["kind"] == "process")
    assert drops[0]["source"] == process_id
    linked = [r for r in dns["rel"].values() if r["relationship_type"] == "communicates-with"]
    assert {r["source"][:4] for r in linked} == {"host", "proc"}


def test_processes_and_flows_keep_their_bundle_ids_across_runs(tmp_path: Path) -> None:
    first, _ = run(tmp_path, "sysmon.evtx")
    second, _ = run(tmp_path, "sysmon.evtx")

    ids = [r["id"] for r in first["records"]]
    assert len(ids) == len(set(ids))
    assert ids == [r["id"] for r in second["records"]]


def test_every_event_has_a_short_plain_title(tmp_path: Path) -> None:
    bundle, _ = run(tmp_path, "new-user-security.evtx")

    assert [e["title"] for e in events(bundle)][0] == "User account created: IEUser"
    assert all(1 <= len(e["title"]) <= 200 and "\n" not in e["title"] for e in events(bundle))


def test_titles_name_the_key_fields() -> None:
    proc = mapped(
        entry(
            data(
                SubjectUserName="svc_backup",
                SubjectDomainName="CORP",
                NewProcessName="C:\\Windows\\System32\\powershell.exe",
            ),
            "Microsoft-Windows-Security-Auditing",
            4688,
        )
    )
    logon = mapped(
        entry(
            data(
                TargetUserName="svc_backup",
                TargetDomainName="CORP",
                LogonType="3",
                IpAddress="10.0.0.5",
            ),
            "Microsoft-Windows-Security-Auditing",
            4624,
        )
    )
    service = mapped(
        entry(data(ServiceName="evil", ImagePath="C:\\e.exe"), "Service Control Manager", 7045)
    )
    conn = sysmon(
        3,
        UtcTime="2024-05-01 10:00:00.123",
        ProcessGuid=CHILD,
        Image="C:\\x\\powershell.exe",
        Protocol="tcp",
        DestinationIp="185.220.101.47",
        DestinationPort="443",
    )
    dns = sysmon(22, Image="C:\\x\\a.exe", QueryName="example.com", QueryResults="")

    assert proc["event"]["title"] == "Process created: powershell.exe (by svc_backup)"
    assert logon["event"]["title"] == "Logon (type 3) by CORP\\svc_backup from 10.0.0.5"
    assert service["event"]["title"] == "Service installed: evil"
    assert conn["event"]["title"] == "Network connection: powershell.exe to 185.220.101.47:443"
    assert dns["event"]["title"] == "DNS query: example.com"
