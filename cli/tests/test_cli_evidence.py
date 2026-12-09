"""The CLI evidence commands against the Laravel API contract."""

import hashlib
from pathlib import Path
from typing import Any, ClassVar

import httpx
import pytest
from cli_server import Server

DATA = b"0123456789"
DIGEST = hashlib.sha256(DATA).hexdigest()


def item(state: str = "uploading", **extra: Any) -> dict[str, Any]:
    return {
        "id": "0a1b",
        "reference": "EVD-1",
        "incident_id": "09",
        "incident_reference": "INC-1",
        "source": "web-03",
        "original_path": "/var/log/auth.log",
        "collector": "priya",
        "acquired_at": "2026-12-08T09:30:00+00:00",
        "claimed_sha256": DIGEST,
        "claimed_size": len(DATA),
        "source_uri": None,
        "state": state,
        "failure": None,
        "found_sha256": None,
        "found_size": None,
        "stored_sha256": None,
        "stored_size": None,
        "verified_at": None,
        "registered_by": "priya",
        "registered_at": "2026-12-09T10:00:00+00:00",
        "shared_with": [],
        "sensitivity": "standard",
        "derived_from": None,
        "content_readable": False,
        "agent_run_id": None,
        "metadata_withheld": False,
        **extra,
    }


def parts(*numbers: int) -> list[dict[str, Any]]:
    return [
        {"number": n, "size": min(4, len(DATA) - (n - 1) * 4), "url": f"http://s3.test/p{n}"}
        for n in numbers
    ]


def plan(*numbers: int, uploaded: int = 0) -> dict[str, Any]:
    return {
        "part_size": 4,
        "part_count": 3,
        "expires_at": "x",
        "uploaded_count": uploaded,
        "parts": parts(*numbers),
    }


STORED = item("stored", stored_sha256=DIGEST, stored_size=len(DATA))


class EvidenceServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("evidence",)


@pytest.fixture(autouse=True)
def config_home(tmp_path: Path, monkeypatch: pytest.MonkeyPatch) -> None:
    monkeypatch.setenv("XDG_CONFIG_HOME", str(tmp_path / "config"))
    monkeypatch.setattr("time.sleep", lambda _: None)


@pytest.fixture
def data_file(tmp_path: Path) -> Path:
    path = tmp_path / "auth.log"
    path.write_bytes(DATA)
    return path


ARGS = ("--source", "web-03", "--collector", "priya", "--acquired-at", "2026-12-08T09:30:00Z")


def ok_part(request: httpx.Request) -> httpx.Response:
    return httpx.Response(200, headers={"ETag": '"x"'})


def test_upload_registers_puts_every_part_completes_and_waits(data_file: Path) -> None:
    server = EvidenceServer(
        (201, {"item": item("uploading"), "upload": plan(1, 2, 3)}),
        (200, item("verifying")),
        (200, item("verifying")),
        (200, STORED),
        parts=ok_part,
    )
    out = server.ok("upload", "INC-1", str(data_file), *ARGS)
    body = server.sent(0)
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/evidence"
    assert body["sha256"] == DIGEST
    assert body["size"] == len(DATA)
    assert body["original_path"] == str(data_file.resolve())
    assert server.requests[0].headers["Idempotency-Key"].startswith("cli-evidence-")
    assert [r.content for r in server.part_requests] == [b"0123", b"4567", b"89"]
    assert server.requests[1].url.path.endswith("/EVD-1/complete")
    assert "Authorization" not in server.part_requests[0].headers
    assert "stored" in out


def test_upload_resumes_with_fresh_urls_for_missing_parts_only(data_file: Path) -> None:
    first = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}),
        parts=lambda r: httpx.Response(500),
    )
    code, _ = first.run("upload", "INC-1", str(data_file), *ARGS)
    assert code == 1

    second = EvidenceServer(
        (200, item("uploading")),
        (200, plan(2, 3, uploaded=1)),
        (200, item("verifying")),
        (200, STORED),
        parts=ok_part,
    )
    second.ok("upload", "INC-1", str(data_file), *ARGS)
    assert [r.url.path for r in second.requests[:3]] == [
        "/api/v1/incidents/INC-1/evidence/EVD-1",
        "/api/v1/incidents/INC-1/evidence/EVD-1/upload",
        "/api/v1/incidents/INC-1/evidence/EVD-1/complete",
    ]
    assert [r.content for r in second.part_requests] == [b"4567", b"89"]


def test_expired_part_url_is_refreshed_once(data_file: Path) -> None:
    seen: list[str] = []

    def handler(request: httpx.Request) -> httpx.Response:
        seen.append(str(request.url))
        return httpx.Response(403 if request.url.host == "s3.test" else 200)

    refreshed = [{**p, "url": f"http://fresh.test/p{p['number']}"} for p in parts(1, 2, 3)]
    server = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}),
        (200, {**plan(), "parts": refreshed}),
        (200, item("verifying")),
        (200, STORED),
        parts=handler,
    )
    server.ok("upload", "INC-1", str(data_file), *ARGS)
    assert seen == [
        "http://s3.test/p1",
        "http://fresh.test/p1",
        "http://fresh.test/p2",
        "http://fresh.test/p3",
    ]


def test_failed_verification_exits_non_zero_with_both_digests(data_file: Path) -> None:
    failed = item(
        "failed", failure="The bytes do not match the claim", found_sha256="ab" * 32, found_size=9
    )
    server = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}),
        (200, item("verifying")),
        (200, failed),
        parts=ok_part,
    )
    code, out = server.run("upload", "INC-1", str(data_file), *ARGS)
    assert code == 1
    assert DIGEST in out
    assert "ab" * 32 in out


def test_no_wait_stops_after_completing(data_file: Path) -> None:
    server = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}), (200, item("verifying")), parts=ok_part
    )
    out = server.ok("upload", "INC-1", str(data_file), *ARGS, "--no-wait")
    assert len(server.requests) == 2
    assert "EVD-1" in out


def test_a_wrong_claimed_digest_is_refused_before_any_request(data_file: Path) -> None:
    server = EvidenceServer()
    code, out = server.run("upload", "INC-1", str(data_file), *ARGS, "--sha256", "0" * 64)
    assert code == 1
    assert "not the" in out
    assert server.requests == []


def test_register_uri_posts_to_by_uri_and_waits() -> None:
    server = EvidenceServer(
        (201, item("verifying", source_uri="s3://dropbox/a.log")), (200, STORED)
    )
    server.ok(
        "register-uri", "INC-1", "s3://dropbox/a.log", *ARGS,
        "--sha256", DIGEST, "--size", str(len(DATA)),
    )  # fmt: skip
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/evidence/by-uri"
    assert server.sent(0)["uri"] == "s3://dropbox/a.log"
    assert server.requests[0].headers["Idempotency-Key"].startswith("cli-evidence-")


def test_list_and_show() -> None:
    listed = EvidenceServer((200, {"data": [STORED], "next_cursor": None})).ok("list", "INC-1")
    assert "EVD-1" in listed
    assert "stored" in listed
    shown = EvidenceServer((200, STORED)).ok("show", "INC-1", "EVD-1")
    assert f"Stored:  {DIGEST}" in shown


def test_upload_sends_restricted_and_derived_from_and_keys_the_retry_on_them(
    data_file: Path,
) -> None:
    def run(*extra: str) -> EvidenceServer:
        server = EvidenceServer(
            (201, {"item": item("uploading"), "upload": plan(1, 2, 3)}),
            (200, item("verifying")),
            (200, STORED),
            parts=ok_part,
        )
        server.ok("upload", "INC-1", str(data_file), *ARGS, *extra)
        return server

    plain = run()
    classified = run("--restricted", "--derived-from", "EVD-9")
    assert "sensitivity" not in plain.sent(0)
    assert classified.sent(0)["sensitivity"] == "restricted"
    assert classified.sent(0)["derived_from"] == "EVD-9"
    assert (
        plain.requests[0].headers["Idempotency-Key"]
        != classified.requests[0].headers["Idempotency-Key"]
    )


def test_register_uri_sends_the_classification() -> None:
    server = EvidenceServer((201, STORED))
    server.ok(
        "register-uri", "INC-1", "s3://drop/k", *ARGS, "--sha256", DIGEST, "--size", "10",
        "--no-wait", "--restricted",
    )  # fmt: skip
    assert server.sent()["sensitivity"] == "restricted"
    assert "derived_from" not in server.sent()


def test_show_and_list_state_the_access_and_the_source() -> None:
    derived = item("stored", sensitivity="restricted", derived_from="EVD-9")
    shown = EvidenceServer((200, derived)).ok("show", "INC-1", "EVD-1")
    assert "Access: restricted  Derived from: EVD-9" in shown
    listed = EvidenceServer((200, {"data": [derived], "next_cursor": None})).ok("list", "INC-1")
    assert "restricted" in listed


def test_read_asks_for_a_range_and_writes_the_bytes(tmp_path: Path) -> None:
    server = EvidenceServer((200, b"bravo\n"))
    out = server.ok("read", "INC-1", "EVD-1", "--lines", "2-2")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/evidence/EVD-1/content"
    assert server.params() == {"lines": "2-2"}
    assert out == "bravo\n"

    target = tmp_path / "out.bin"
    EvidenceServer((200, b"\x00\x01")).ok(
        "read", "INC-1", "EVD-1", "--bytes", "0-1", "-o", str(target)
    )
    assert target.read_bytes() == b"\x00\x01"


def test_read_needs_exactly_one_range_and_reports_a_refusal() -> None:
    code, out = EvidenceServer().run("read", "INC-1", "EVD-1")
    assert code == 1
    assert "exactly one" in out
    assert (
        EvidenceServer().run("read", "INC-1", "EVD-1", "--bytes", "0-1", "--lines", "1-2")[0] == 1
    )

    refused = {"code": "evidence.restricted", "message": "This Evidence Item is Restricted."}
    code, out = EvidenceServer((403, refused)).run("read", "INC-1", "EVD-1", "--bytes", "0-1")
    assert code == 1
    assert "403" in out
    assert "Restricted" in out


FAILED = item("failed", failure="The bytes do not match the claim", found_sha256="ab" * 32)


def test_a_retry_after_a_failed_item_registers_under_a_new_key(data_file: Path) -> None:
    first = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}),
        (200, item("verifying")),
        (200, FAILED),
        parts=ok_part,
    )
    assert first.run("upload", "INC-1", str(data_file), *ARGS)[0] == 1
    retry = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}),
        (200, item("verifying")),
        (200, STORED),
        parts=ok_part,
    )
    retry.ok("upload", "INC-1", str(data_file), *ARGS)
    assert (
        first.requests[0].headers["Idempotency-Key"] != retry.requests[0].headers["Idempotency-Key"]
    )


def test_a_failure_seen_only_on_the_next_run_still_gets_a_new_key(data_file: Path) -> None:
    first = EvidenceServer(
        (201, {"item": item(), "upload": plan(1, 2, 3)}), (200, item("verifying")), parts=ok_part
    )
    first.ok("upload", "INC-1", str(data_file), *ARGS, "--no-wait")
    retry = EvidenceServer(
        (200, FAILED),
        (201, {"item": item(), "upload": plan(1, 2, 3)}),
        (200, item("verifying")),
        (200, STORED),
        parts=ok_part,
    )
    retry.ok("upload", "INC-1", str(data_file), *ARGS)
    assert retry.requests[1].method == "POST"
    assert (
        first.requests[0].headers["Idempotency-Key"] != retry.requests[1].headers["Idempotency-Key"]
    )


def test_register_uri_retry_after_a_failed_item_uses_a_new_key() -> None:
    args = (
        "register-uri", "INC-1", "s3://dropbox/a.log", *ARGS,
        "--sha256", DIGEST, "--size", str(len(DATA)),
    )  # fmt: skip
    first = EvidenceServer((201, item("verifying")), (200, FAILED))
    assert first.run(*args)[0] == 1
    retry = EvidenceServer((201, item("verifying")), (200, STORED))
    retry.ok(*args)
    assert (
        first.requests[0].headers["Idempotency-Key"] != retry.requests[0].headers["Idempotency-Key"]
    )


def test_register_uri_sends_the_source_track() -> None:
    server = EvidenceServer((201, STORED))
    server.ok(
        "register-uri", "INC-1", "s3://drop/k", *ARGS, "--sha256", DIGEST, "--size", "10",
        "--no-wait", "--track", "defender",
    )  # fmt: skip
    assert server.sent()["track"] == "defender"


def test_show_and_list_say_withheld_for_a_restricted_item_the_caller_may_not_describe() -> None:
    withheld = item(
        "stored",
        sensitivity="restricted",
        metadata_withheld=True,
        original_path=None,
        collector=None,
        claimed_sha256=None,
    )
    shown = EvidenceServer((200, withheld)).ok("show", "INC-1", "EVD-1")
    assert "Path: (withheld)" in shown
    assert "Collector: (withheld)" in shown
    assert "Claimed: (withheld)" in shown
    assert "withheld without evidence.read_restricted" in shown
    assert "None" not in shown
    listed = EvidenceServer((200, {"data": [withheld], "next_cursor": None})).ok("list", "INC-1")
    assert "(withheld)" in listed
    assert "None" not in listed
