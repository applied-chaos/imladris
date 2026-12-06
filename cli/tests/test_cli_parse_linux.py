"""`imladris parse linux`: auth.log, journald JSON and RFC 5424 to Import Bundles (ADR 0005)."""

import hashlib
import json
from pathlib import Path
from typing import Any

import httpx
import pytest
from jsonschema import Draft202012Validator
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State
from imladris.cli.parsers import linux

SCHEMA = json.loads(
    (Path(__file__).parents[2] / "resources/schemas/import-bundle.schema.json").read_text()
)
AUTH_LOG = "\n".join(
    [
        "Nov 29 01:12:03 web-01 sshd[811]: Failed password for invalid user admin"
        " from 203.0.113.9 port 4022 ssh2",
        "Nov 29 01:12:09 web-01 sshd[813]: Accepted publickey for deploy"
        " from 203.0.113.9 port 4031 ssh2",
        "Nov 29 01:13:44 web-01 sudo:   deploy : TTY=pts/0 ; PWD=/home/deploy ; USER=root"
        " ; COMMAND=/bin/cat /etc/shadow",
        "Nov 29 01:14:02 web-01 useradd[900]: new user: name=svc_backup, UID=1001, GID=1001,"
        " home=/home/svc_backup, shell=/bin/bash",
        "Nov 29 01:14:03 web-01 CRON[901]: (root) CMD (run-parts /etc/cron.hourly)",
        "",
    ]
)
SYSLOG_5424 = (
    '<38>1 2025-11-29T01:12:09.123+01:00 db-02 sshd 811 ID47 [meta x="y"] '
    "Accepted password for alice from 2001:db8::5 port 22 ssh2\n"
)


def journal(message: Any, stamp: str = "1764378729000000") -> str:
    return json.dumps(
        {
            "__REALTIME_TIMESTAMP": stamp,
            "_HOSTNAME": "app-03",
            "SYSLOG_IDENTIFIER": "sshd",
            "MESSAGE": message,
        }
    )


def assert_valid(bundle: dict[str, Any]) -> None:
    errors = list(Draft202012Validator(SCHEMA).iter_errors(bundle))
    assert not errors, [e.message for e in errors]


def events(bundle: dict[str, Any]) -> list[dict[str, Any]]:
    return [r for r in bundle["records"] if r["type"] == "event"]


def test_auth_log_becomes_cited_events_with_year_and_zone_recorded() -> None:
    evidence = linux.Evidence("EV-004", hashlib.sha256(AUTH_LOG.encode()).hexdigest())
    bundle = linux.convert(
        AUTH_LOG.encode(), name="auth.log", year=2025, tz="Europe/London", evidence=evidence
    )
    assert_valid(bundle)
    assert bundle["source"] == "Linux log auth.log (rfc3164)"
    assert bundle["parser"]["name"] == "linux"
    assert bundle["parser"]["version"]
    assert bundle["parser"]["options"] == {"year": 2025, "tz": "Europe/London"}
    failed, accepted, sudo, useradd = events(bundle)
    assert failed["time"] == "2025-11-29T01:12:03Z"
    assert failed["original_timestamp"] == "Nov 29 01:12:03"
    assert failed["source_zone"] == "Europe/London"
    assert failed["description"] == (
        "sshd failed password login for invalid user admin from 203.0.113.9 on web-01"
    )
    assert failed["title"] == "sshd: failed password for invalid user admin from 203.0.113.9"
    assert accepted["title"] == "sshd: accepted publickey for deploy from 203.0.113.9"
    assert sudo["title"] == "sudo: deploy ran /bin/cat /etc/shadow"
    assert useradd["title"] == "useradd: created user svc_backup"
    assert accepted["kind"] == "authentication"
    assert accepted["citations"] == [
        {
            "evidence": "EV-004",
            "sha256": evidence.sha256,
            "locator": "line 2",
            "excerpt": AUTH_LOG.splitlines()[1],
        }
    ]
    assert sudo["kind"] == "execution"
    assert sudo["description"].endswith("deploy ran as root on web-01: /bin/cat /etc/shadow")
    assert useradd["description"] == "useradd created user svc_backup (UID 1001) on web-01"
    observed = {r["id"]: r["data"] for r in bundle["records"] if r["type"] == "observation"}
    assert observed["host-1"] == {"kind": "host", "name": "web-01"}
    assert observed["ip_address-1"] == {"kind": "ip_address", "address": "203.0.113.9"}
    assert {d["login"] for d in observed.values() if d["kind"] == "user_account"} == {
        "deploy",
        "svc_backup",
    }


def test_long_file_name_is_truncated_to_the_schema_limit() -> None:
    bundle = linux.convert(AUTH_LOG.encode(), name="x" * 300, year=2025, tz="UTC")
    assert_valid(bundle)
    assert len(bundle["source"]) == 200
    assert bundle["parser"]["options"]["year"] == 2025


def test_summer_time_zone_shifts_to_utc() -> None:
    log = "Jul  1 12:00:00 h sshd[1]: Accepted password for a from 192.0.2.1 port 1 ssh2\n"
    bundle = linux.convert(log.encode(), year=2025, tz="Europe/London")
    assert events(bundle)[0]["time"] == "2025-07-01T11:00:00Z"


def test_rfc3164_without_year_and_zone_is_refused_not_guessed() -> None:
    with pytest.raises(linux.LinuxError, match="pass --year and --tz"):
        linux.convert(AUTH_LOG.encode())
    with pytest.raises(linux.LinuxError, match="pass --year and --tz"):
        linux.convert(AUTH_LOG.encode(), year=2025)
    with pytest.raises(linux.LinuxError, match="Unknown time zone"):
        linux.convert(AUTH_LOG.encode(), year=2025, tz="Mars/Base")


def test_impossible_date_for_the_given_year_is_an_error() -> None:
    log = "Feb 29 01:00:00 h sshd[1]: Accepted password for a from 192.0.2.1 port 1 ssh2\n"
    with pytest.raises(linux.LinuxError, match="line 1"):
        linux.convert(log.encode(), year=2025, tz="UTC")


def test_rfc5424_needs_no_year_and_keeps_its_offset() -> None:
    bundle = linux.convert(SYSLOG_5424.encode())
    assert_valid(bundle)
    assert bundle["source"] == "Linux log log (rfc5424)"
    (event,) = events(bundle)
    assert event["time"] == "2025-11-29T00:12:09Z"
    assert event["source_zone"] == "+01:00"
    assert event["original_timestamp"] == "2025-11-29T01:12:09.123+01:00"
    assert "2001:db8::5" in event["description"]


def test_journald_json_including_byte_array_messages() -> None:
    raw = list(b"Accepted publickey for bob from 198.51.100.7 port 9 ssh2")
    data = "\n".join([journal(raw), journal("unrelated"), journal("Invalid user x from 192.0.2.4")])
    bundle = linux.convert(data.encode(), name="export.json")
    assert_valid(bundle)
    assert bundle["source"] == "Linux log export.json (journald)"
    accepted, invalid = events(bundle)
    assert accepted["time"] == "2025-11-29T01:12:09Z"
    assert accepted["original_timestamp"] == "1764378729000000"
    assert accepted["source_zone"] == "UTC"
    assert invalid["description"] == "sshd rejected invalid user x from 192.0.2.4 on app-03"


def test_unrecognised_input_is_refused() -> None:
    with pytest.raises(linux.LinuxError, match="No journald"):
        linux.convert(b"hello\nworld\n")
    with pytest.raises(linux.LinuxError, match="No sshd logins"):
        linux.convert(b"2025-11-29T01:00:00Z h cron[1]: tick\n")


def test_rerun_gives_identical_bundle_ids() -> None:
    first = linux.convert(AUTH_LOG.encode(), year=2025, tz="UTC")
    assert first == linux.convert(AUTH_LOG.encode(), year=2025, tz="UTC")
    ids = [r["id"] for r in first["records"]]
    assert len(ids) == len(set(ids))


def test_command_writes_json_and_ndjson_without_a_server(tmp_path: Path) -> None:
    log = tmp_path / "auth.log"
    log.write_text(AUTH_LOG)
    out = tmp_path / "bundle.json"
    runner = CliRunner()
    base = ["parse", "linux", str(log), "--year", "2025", "--tz", "UTC", "-o", str(out)]
    assert runner.invoke(app, base).exit_code == 0
    assert_valid(json.loads(out.read_text()))
    assert runner.invoke(app, [*base, "--ndjson"]).exit_code == 0
    header, *records = (json.loads(x) for x in out.read_text().splitlines())
    assert header["bundle_version"] == "2.1"
    assert records[-1]["type"] == "event"
    refused = runner.invoke(app, ["parse", "linux", str(log)])
    assert refused.exit_code == 1
    assert "--year and --tz" in refused.output


class Server:
    def __init__(self, existing: list[dict[str, Any]], status: str = "registered") -> None:
        self.existing = existing
        self.status = status
        self.requests: list[tuple[str, str]] = []

    def handle(self, request: httpx.Request) -> httpx.Response:
        self.requests.append((request.method, request.url.path))
        match request.method, request.url.path:
            case "GET", "/api/incidents/INC-0001/evidence":
                return httpx.Response(200, json=self.existing)
            case "GET", "/api/evidence/upload-policy":
                return httpx.Response(200, json={"path": "inline", "threshold_bytes": 2**30})
            case "POST", "/api/incidents/INC-0001/evidence":
                return httpx.Response(201, json={"code": "EV-009", "status": self.status})
        return httpx.Response(404)

    def run(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(transport=httpx.MockTransport(self.handle), base_url="http://t")
        state = State(api_factory=lambda *_: CliApi(client))
        result = CliRunner().invoke(app, ["parse", "linux", *args], obj=state)
        return result.exit_code, result.output


def test_incident_uploads_the_file_once_and_cites_it(tmp_path: Path) -> None:
    log = tmp_path / "auth.log"
    log.write_text(AUTH_LOG)
    out = tmp_path / "b.json"
    args = [str(log), "--year", "2025", "--tz", "UTC", "--incident", "INC-0001", "-o", str(out)]
    sha = hashlib.sha256(AUTH_LOG.encode()).hexdigest()

    fresh = Server([])
    assert fresh.run(*args)[0] == 0
    assert ("POST", "/api/incidents/INC-0001/evidence") in fresh.requests
    cited = {c["evidence"] for e in events(json.loads(out.read_text())) for c in e["citations"]}
    assert cited == {"EV-009"}

    again = Server([{"code": "EV-002", "sha256": sha, "status": "registered"}])
    assert again.run(*args)[0] == 0
    assert all(method == "GET" for method, _ in again.requests)
    cited = {c["evidence"] for e in events(json.loads(out.read_text())) for c in e["citations"]}
    assert cited == {"EV-002"}


def test_pending_upload_stops_before_writing_a_bundle(tmp_path: Path) -> None:
    log = tmp_path / "auth.log"
    log.write_text(AUTH_LOG)
    code, output = Server([], status="pending").run(
        str(log), "--year", "2025", "--tz", "UTC", "--incident", "INC-0001"
    )
    assert code == 1
    assert "EV-009 is pending" in output


def test_without_incident_or_evidence_the_user_is_warned(tmp_path: Path) -> None:
    log = tmp_path / "auth.log"
    log.write_text(AUTH_LOG)
    result = CliRunner().invoke(
        app,
        ["parse", "linux", str(log), "--year", "2025", "--tz", "UTC", "-o", str(tmp_path / "b")],
    )
    assert result.exit_code == 0
    assert "the Events will cite no Evidence" in result.output


def test_evidence_code_is_cited_with_the_file_hash_offline(tmp_path: Path) -> None:
    log = tmp_path / "auth.log"
    log.write_text(AUTH_LOG)
    out = tmp_path / "b.json"
    result = CliRunner().invoke(
        app,
        ["parse", "linux", str(log), "--year", "2025", "--tz", "UTC", "--evidence", "EV-0003",
         "-o", str(out)],
    )  # fmt: skip
    assert result.exit_code == 0, result.output
    assert "warning" not in result.output
    citation = events(json.loads(out.read_text()))[0]["citations"][0]
    assert citation["evidence"] == "EV-0003"
    assert citation["sha256"] == hashlib.sha256(AUTH_LOG.encode()).hexdigest()


def test_evidence_with_incident_must_exist_and_be_registered(tmp_path: Path) -> None:
    log = tmp_path / "auth.log"
    log.write_text(AUTH_LOG)
    code, output = Server([]).run(
        str(log), "--year", "2025", "--tz", "UTC", "--incident", "INC-0001", "--evidence", "EV-0003"
    )
    assert code == 1
    assert "INC-0001 has no Evidence EV-0003" in output
