import hashlib
import json
from pathlib import Path
from typing import Any

import pytest
from cli_server import Server
from jsonschema import Draft202012Validator
from typer.testing import CliRunner

from imladris.cli.main import app
from imladris.cli.parsers import eml

DATA = Path(__file__).parent / "data" / "eml"
SCHEMA = json.loads(
    (Path(__file__).parents[2] / "resources/schemas/import-bundle.schema.json").read_text()
)
PDF = bytes.fromhex("255044462d312e340a2525454f460a")


def convert(name: str) -> eml.Parsed:
    data = (DATA / name).read_bytes()
    return eml.parse(data, eml.Evidence("EV-0007", hashlib.sha256(data).hexdigest()), name=name)


def valid(bundle: dict[str, Any]) -> None:
    errors = list(Draft202012Validator(SCHEMA).iter_errors(bundle))
    assert not errors, [e.message for e in errors]


def of_kind(bundle: dict[str, Any], kind: str) -> list[dict[str, Any]]:
    return [r for r in bundle["records"] if r.get("data", {}).get("kind") == kind]


def test_plain_message() -> None:
    parsed = convert("plain.eml")
    valid(parsed.bundle)
    assert parsed.bundle["source"] == "imladris parse eml"
    assert parsed.bundle["parser"]["name"] == "eml"
    assert parsed.warnings == []
    addresses = {r["data"]["value"]: r["data"] for r in of_kind(parsed.bundle, "email_address")}
    assert addresses == {
        "alice@example.com": {
            "kind": "email_address",
            "value": "alice@example.com",
            "display_name": "Alice Example",
        },
        "bob@example.org": {
            "kind": "email_address",
            "value": "bob@example.org",
            "display_name": "Bob",
        },
        "carol@example.org": {"kind": "email_address", "value": "carol@example.org"},
    }
    (message,) = of_kind(parsed.bundle, "email_message")
    ids = {r["data"]["value"]: r["id"] for r in of_kind(parsed.bundle, "email_address")}
    assert message["data"] == {
        "kind": "email_message",
        "message_id": "abc123@example.com",
        "subject": "Quarterly report",
        "date": "2025-12-05T10:15:00+01:00",
        "from": ids["alice@example.com"],
        "to": [ids["bob@example.org"], ids["carol@example.org"]],
        "received_lines": [
            "from mx.example.org (mx.example.org [203.0.113.5]) by mail.example.org with ESMTP; "
            "Fri, 05 Dec 2025 10:15:01 +0100"
        ],
    }
    urls = [r["data"]["value"] for r in of_kind(parsed.bundle, "url")]
    assert urls == ["http://example.com/report?id=1", "https://example.net/a"]
    locators = {c["locator"] for r in parsed.bundle["records"] for c in r["citations"]}
    assert {"header:From", "header:To", "header:Message-ID", "body:text/plain"} <= locators


def test_multipart_attachments_urls_and_dedupe() -> None:
    parsed = convert("multipart.eml")
    valid(parsed.bundle)
    assert any("2 Message-ID" in w for w in parsed.warnings)
    (message,) = of_kind(parsed.bundle, "email_message")
    assert message["data"]["message_id"] == "inv-1@mailer.example.com"
    assert message["data"]["subject"] == "Invoice €100"
    assert len(message["data"]["received_lines"]) == 2
    addresses = of_kind(parsed.bundle, "email_address")
    values = [r["data"]["value"] for r in addresses]
    assert values.count("victim@example.org") == 1
    assert values == sorted(set(values), key=values.index)
    assert len(message["data"]["cc"]) == 2
    assert len(message["data"]["bcc"]) == 1
    victim = next(r for r in addresses if r["data"]["value"] == "victim@example.org")
    assert {c["locator"] for c in victim["citations"]} == {"header:To", "header:Cc"}
    (file,) = of_kind(parsed.bundle, "file")
    assert file["data"] == {
        "kind": "file",
        "name": "invoice.pdf",
        "sha256": hashlib.sha256(PDF).hexdigest(),
        "md5": hashlib.md5(PDF, usedforsecurity=False).hexdigest(),
        "size_bytes": len(PDF),
        "mime_type": "application/pdf",
    }
    assert {c["locator"] for c in file["citations"]} == {
        "attachment:5:invoice.pdf",
        "attachment:6:copy.pdf",
    }
    assert message["data"]["attachments"] == [file["id"]]
    urls = {r["data"]["value"]: r for r in of_kind(parsed.bundle, "url")}
    assert set(urls) == {
        "https://pay.example.com/login",
        "http://visible.example.com/z",
    }
    login = urls["https://pay.example.com/login"]
    assert {c["locator"] for c in login["citations"]} == {"body:text/plain", "body:text/html"}
    contains = [r for r in parsed.bundle["records"] if r["type"] == "relationship"]
    assert {(r["relationship_type"], r["source"]) for r in contains} == {
        ("contains", message["id"])
    }
    assert {r["target"] for r in contains} == {r["id"] for r in urls.values()}


def test_nested_message_is_one_attachment_not_descended() -> None:
    parsed = convert("nested.eml")
    valid(parsed.bundle)
    (message,) = of_kind(parsed.bundle, "email_message")
    assert message["data"]["message_id"] == "outer@example.com"
    (file,) = of_kind(parsed.bundle, "file")
    assert file["data"]["mime_type"] == "message/rfc822"
    assert message["data"]["attachments"] == [file["id"]]
    values = {r["data"]["value"] for r in of_kind(parsed.bundle, "email_address")}
    assert values == {"a@example.com", "b@example.org"}
    assert of_kind(parsed.bundle, "url") == []


def test_unusual_addresses_kept_and_unusable_skipped() -> None:
    parsed = convert("odd-address.eml")
    valid(parsed.bundle)
    values = {r["data"]["value"] for r in of_kind(parsed.bundle, "email_address")}
    assert values == {"from@example.com", "jörg@bücher.example"}
    assert any("skipped invalid address" in w for w in parsed.warnings)


def test_rerun_is_identical() -> None:
    assert convert("multipart.eml").bundle == convert("multipart.eml").bundle


def test_ids_are_valid_and_unique() -> None:
    ids = [r["id"] for r in convert("multipart.eml").bundle["records"]]
    assert len(ids) == len(set(ids))
    assert all(len(i) <= 64 for i in ids)


def test_no_message_id_still_parses_with_warning() -> None:
    parsed = convert("no-message-id.eml")
    valid(parsed.bundle)
    (message,) = of_kind(parsed.bundle, "email_message")
    assert "message_id" not in message["data"]
    assert any("Message-ID" in w for w in parsed.warnings)


def test_unparseable_date_is_left_out_with_warning() -> None:
    parsed = convert("bad-date.eml")
    valid(parsed.bundle)
    (message,) = of_kind(parsed.bundle, "email_message")
    assert "date" not in message["data"]
    assert any("Date" in w for w in parsed.warnings)


def test_message_without_id_or_from_is_refused() -> None:
    with pytest.raises(eml.EmlError, match="no Message-ID and no From"):
        convert("no-ids.eml")


def test_cli_needs_evidence_or_incident(tmp_path: Path) -> None:
    result = CliRunner().invoke(app, ["parse", "eml", str(DATA / "plain.eml")])
    assert result.exit_code == 1
    assert "--evidence" in result.output


def test_cli_refusal_has_no_traceback() -> None:
    result = CliRunner().invoke(
        app, ["parse", "eml", str(DATA / "no-ids.eml"), "--evidence", "EV-0001"]
    )
    assert result.exit_code == 1
    assert "no Message-ID and no From" in result.output
    assert result.exception is None or isinstance(result.exception, SystemExit)


def test_cli_writes_json_and_ndjson(tmp_path: Path) -> None:
    out = tmp_path / "b.json"
    result = CliRunner().invoke(
        app, ["parse", "eml", str(DATA / "multipart.eml"), "--evidence", "EV-0007", "-o", str(out)]
    )
    assert result.exit_code == 0, result.output
    valid(json.loads(out.read_text()))
    nd = tmp_path / "b.ndjson"
    CliRunner().invoke(
        app,
        [
            "parse",
            "eml",
            str(DATA / "plain.eml"),
            "--evidence",
            "EV-0007",
            "--ndjson",
            "-o",
            str(nd),
        ],
    )
    lines = [json.loads(x) for x in nd.read_text().splitlines()]
    assert lines[0]["bundle_version"] == "2.1"
    assert "records" not in lines[0]


class EmlServer(Server):
    prefix = ("parse", "eml")


def test_incident_uploads_once_or_reuses(tmp_path: Path) -> None:
    path = DATA / "plain.eml"
    sha = hashlib.sha256(path.read_bytes()).hexdigest()
    out = tmp_path / "b.json"
    args = [str(path), "--incident", "INC-0001", "-o", str(out)]

    fresh = EmlServer(
        (200, []),
        (200, {"path": "inline", "threshold_bytes": 2**30}),
        (201, {"code": "EV-009", "status": "registered"}),
    )
    fresh.ok(*args)
    assert [r.method for r in fresh.requests] == ["GET", "GET", "POST"]
    cited = {c["evidence"] for r in json.loads(out.read_text())["records"] for c in r["citations"]}
    assert cited == {"EV-009"}

    again = EmlServer((200, [{"code": "EV-002", "sha256": sha, "status": "registered"}]))
    again.ok(*args)
    assert [r.method for r in again.requests] == ["GET"]
    cited = {c["evidence"] for r in json.loads(out.read_text())["records"] for c in r["citations"]}
    assert cited == {"EV-002"}


def test_evidence_with_other_bytes_is_refused() -> None:
    server = EmlServer((200, [{"code": "EV-0003", "sha256": "0" * 64, "status": "registered"}]))
    code, output = server.run(
        str(DATA / "plain.eml"), "--incident", "INC-0001", "--evidence", "EV-0003"
    )
    assert code == 1
    assert "different bytes" in output


@pytest.mark.parametrize("blob", [b"", b"\x00\x01\xff\xfe garbage", b"From:\n\n"])
def test_garbage_is_a_clear_error(blob: bytes) -> None:
    with pytest.raises(eml.EmlError):
        eml.parse(blob, eml.Evidence("EV-0001", "0" * 64))
