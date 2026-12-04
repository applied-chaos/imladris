import json
from pathlib import Path
from typing import Any

import httpx
from typer.testing import CliRunner

from imladris.cli.client import Api as CliApi
from imladris.cli.main import app
from imladris.cli.output import State

CONTENT = b"AAAAABBBBBCC"
EVIDENCE = {
    "code": "EV-001",
    "title": "Disk",
    "type": "file",
    "description": "",
    "filename": "disk.img",
    "sha256": "x",
    "size_bytes": 12,
    "status": "registered",
    "source_system": "host-1",
    "collection_method": "dd",
    "collected_at": "2026-11-29T01:12:00+00:00",
    "collected_by": "ann",
    "saved_at": "2026-11-29T01:13:00+00:00",
    "supersedes": None,
    "superseded_by": [],
    "custody_entries": 1,
    "version": 1,
}


class Server:
    """The imladris API plus the object store it presigns for."""

    def __init__(self, threshold: int) -> None:
        self.threshold = threshold
        self.requests: list[tuple[str, str]] = []
        self.api_headers: list[httpx.Headers] = []
        self.uploaded_form: bytes = b""
        self.begin_body: dict[str, Any] = {}
        self.complete_body: dict[str, Any] = {}
        self.parts: dict[int, bytes] = {}
        self.storage_headers: list[httpx.Headers] = []

    def api(self, request: httpx.Request) -> httpx.Response:
        path = request.url.path
        self.requests.append((request.method, path))
        self.api_headers.append(request.headers)
        match request.method, path:
            case "GET", "/api/evidence/upload-policy":
                size = int(request.url.params["size_bytes"])
                kind = "inline" if size <= self.threshold else "multipart"
                return httpx.Response(200, json={"path": kind, "threshold_bytes": self.threshold})
            case "POST", "/api/incidents/INC-0001/evidence":
                self.uploaded_form = request.content
                return httpx.Response(201, json=EVIDENCE)
            case "POST", "/api/incidents/INC-0001/evidence/uploads":
                self.begin_body = json.loads(request.content)
                parts = [
                    {"number": n, "url": f"https://s3.test/evidence/x?partNumber={n}"}
                    for n in (1, 2, 3)
                ]
                pending = EVIDENCE | {"status": "pending", "custody_entries": 0}
                return httpx.Response(
                    201,
                    json={
                        "evidence": pending,
                        "upload_id": "u1",
                        "part_bytes": 5,
                        "parts": parts,
                    },
                )
            case "POST", "/api/incidents/INC-0001/evidence/EV-001/complete":
                self.complete_body = json.loads(request.content)
                return httpx.Response(202, json=EVIDENCE | {"status": "pending"})
            case "POST", "/api/incidents/INC-0001/evidence/EV-001/verify":
                return httpx.Response(200, json={"status": "queued"})
        return httpx.Response(404)

    def storage(self, request: httpx.Request) -> httpx.Response:
        self.storage_headers.append(request.headers)
        number = int(request.url.params["partNumber"])
        self.parts[number] = request.content
        return httpx.Response(200, headers={"ETag": f'"etag-{number}"'})

    def invoke(self, *args: str) -> tuple[int, str]:
        client = httpx.Client(
            transport=httpx.MockTransport(self.api),
            base_url="https://imladris.test",
            headers={"Authorization": "Bearer secret"},
        )
        storage = httpx.Client(transport=httpx.MockTransport(self.storage))
        state = State(api_factory=lambda *_: CliApi(client, storage))
        result = CliRunner().invoke(app, list(args), obj=state)
        return result.exit_code, result.output


def add(server: Server, tmp_path: Path) -> tuple[int, str]:
    file = tmp_path / "disk.img"
    file.write_bytes(CONTENT)
    return server.invoke(
        "evidence",
        "add",
        "INC-0001",
        str(file),
        "--title",
        "Disk",
        "--source",
        "host-1",
        "--method",
        "dd",
    )


def test_a_file_within_the_threshold_is_uploaded_through_the_app(tmp_path: Path) -> None:
    server = Server(threshold=12)

    code, output = add(server, tmp_path)

    assert code == 0, output
    assert ("POST", "/api/incidents/INC-0001/evidence") in server.requests
    assert ("POST", "/api/incidents/INC-0001/evidence/uploads") not in server.requests
    assert CONTENT in server.uploaded_form


def test_a_file_over_the_threshold_goes_to_storage_in_parts_then_completes(
    tmp_path: Path,
) -> None:
    server = Server(threshold=11)

    code, output = add(server, tmp_path)

    assert code == 0, output
    assert ("POST", "/api/incidents/INC-0001/evidence") not in server.requests
    assert server.begin_body["size_bytes"] == 12
    assert server.begin_body["filename"] == "disk.img"
    assert len(server.begin_body["sha256"]) == 64
    assert server.parts == {1: b"AAAAA", 2: b"BBBBB", 3: b"CC"}
    assert all("authorization" not in h for h in server.storage_headers)
    assert server.complete_body == {
        "parts": [{"number": n, "etag": f'"etag-{n}"'} for n in (1, 2, 3)]
    }
    assert "pending" in output


def test_verify_of_a_large_item_reports_that_it_is_queued() -> None:
    server = Server(threshold=11)

    code, output = server.invoke("evidence", "verify", "INC-0001", "EV-001")

    assert code == 0, output
    assert "queued" in output
