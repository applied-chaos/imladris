"""The CLI report command against the Laravel API contract."""

import json
from typing import Any, ClassVar

from cli_server import Server

REPORT = {
    "incident": {"reference": "INC-1", "title": "Web breach"},
    "as_of": "2026-12-10T09:15:00.000000Z",
    "counts": {
        "accepted": 1,
        "disputed": 0,
        "proposed": 0,
        "refuted": 0,
        "superseded": 0,
        "withdrawn": 0,
        "stale": 0,
    },
    "conclusions": [],
    "limitations": [],
}
MARKDOWN = "# Incident report: INC-1 Web breach\n\n## Conclusions\n"


def published(**extra: Any) -> dict[str, Any]:
    return {
        "id": "u",
        "reference": "RPT-3",
        "incident_reference": "INC-1",
        "as_of": "2026-12-10T09:15:00.000000Z",
        "published_by": "rae",
        "published_at": "2026-12-10T09:30:00+00:00",
        "digest": "a" * 64,
        "markdown_digest": "b" * 64,
        "report": REPORT,
        "markdown": MARKDOWN,
        **extra,
    }


class ReportServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("report",)


def view() -> dict[str, Any]:
    return {"report": REPORT, "markdown": MARKDOWN, "digest": "a" * 64, "markdown_digest": "b" * 64}


def test_show_prints_the_markdown_and_passes_as_of() -> None:
    server = ReportServer((200, view()))
    out = server.ok("show", "INC-1", "--as-of", "2026-12-10T09:15:00Z")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/report"
    assert server.params(0) == {"as_of": "2026-12-10T09:15:00Z"}
    assert out.strip() == MARKDOWN.strip()


def test_show_json_prints_the_whole_view_and_rejects_unknown_formats() -> None:
    out = ReportServer((200, view())).ok("show", "INC-1", "--format", "json")
    assert json.loads(out)["digest"] == "a" * 64
    code, _ = ReportServer((200, view())).run("show", "INC-1", "--format", "pdf")
    assert code != 0


def test_publish_says_whether_it_created_or_found_the_report() -> None:
    server = ReportServer((201, published()), (200, published()))
    created = server.ok("publish", "INC-1", "--as-of", "2026-12-10T09:15:00Z")
    again = server.ok("publish", "INC-1")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/reports"
    assert server.requests[0].method == "POST"
    assert server.sent(0) == {"as_of": "2026-12-10T09:15:00Z"}
    assert server.sent(1) == {}
    assert "Published RPT-3" in created
    assert "digest " + "a" * 64 in created
    assert "as of 2026-12-10T09:15:00.000000Z" in created
    assert "Already published" in again


def test_list_follows_the_cursor() -> None:
    row = {
        "id": "u",
        "reference": "RPT-3",
        "as_of": "2026-12-10T09:15:00.000000Z",
        "published_by": "rae",
        "published_at": "2026-12-10T09:30:00+00:00",
        "digest": "a" * 64,
        "conclusions": 2,
        "limitations": 1,
    }
    server = ReportServer(
        (200, {"data": [row], "next_cursor": "c"}),
        (200, {"data": [{**row, "reference": "RPT-2"}], "next_cursor": None}),
    )
    out = server.ok("list", "INC-1")
    assert server.params(1)["cursor"] == "c"
    assert out.index("RPT-3") < out.index("RPT-2")


def test_get_prints_the_stored_markdown_and_digest() -> None:
    server = ReportServer((200, published()))
    out = server.ok("get", "INC-1", "RPT-3")
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/reports/RPT-3"
    assert "## Conclusions" in out
    assert "RPT-3 digest " + "a" * 64 in out
