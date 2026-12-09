"""The CLI timeline command against the Laravel API contract."""

from typing import Any, ClassVar

from cli_server import Server


def item(
    reference: str, track: str, earliest: str | None, latest: str | None, **extra: Any
) -> dict[str, Any]:
    return {
        "kind": "assertion",
        "id": reference,
        "reference": reference,
        "incident_reference": "INC-1",
        "track": track,
        "type": "exfiltration",
        "type_label": "Exfiltration",
        "title": "Data left the estate",
        "content_withheld": False,
        "time": {
            "earliest": earliest,
            "latest": latest,
            "stored_earliest": earliest,
            "stored_latest": latest,
            "source_timestamp": None,
            "skew": None,
        },
        "entities": [],
        "evidence": [],
        "confidence": "medium",
        "disposition": "proposed",
        "review_status": "unreviewed",
        "status": None,
        "retracted": False,
        **extra,
    }


def page(
    data: list[dict[str, Any]],
    unknown: list[dict[str, Any]] | None = None,
    next_cursor: str | None = None,
    truncated: bool = False,
) -> dict[str, Any]:
    return {
        "data": data,
        "unknown": unknown or [],
        "unknown_truncated": False,
        "truncated": truncated,
        "next_cursor": next_cursor,
    }


class TimelineServer(Server):
    prefix: ClassVar[tuple[str, ...]] = ("timeline",)


def test_show_follows_the_cursor_passes_filters_and_lists_unknown_times_apart() -> None:
    skewed = item(
        "OBS-1",
        "attacker",
        "2026-10-14T02:10:07+00:00",
        "2026-10-14T02:10:07+00:00",
        kind="observation",
        type="authentication",
        evidence=[
            {
                "observation": "OBS-1",
                "evidence_item_id": "e",
                "evidence_reference": "EVD-2",
                "reference": "lines:1-1",
            }
        ],
        confidence=None,
        disposition=None,
        review_status=None,
    )
    skewed["time"]["skew"] = {
        "correction_id": "c",
        "source": "EVD-2",
        "offset_seconds": -240,
        "rationale": "fast",
    }
    server = TimelineServer(
        (200, page([skewed], [item("AST-9", "attacker", None, None)], "abc")),
        (
            200,
            page(
                [
                    item(
                        "AST-2",
                        "exfiltration",
                        "2026-10-14T03:00:00+00:00",
                        "2026-10-14T04:00:00+00:00",
                    )
                ]
            ),
        ),
    )
    out = server.ok(
        "show",
        "INC-1",
        "--entity",
        "ENT-1",
        "--track",
        "attacker",
        "--as-of",
        "2026-12-10T10:00:00Z",
    )
    assert server.requests[0].url.path == "/api/v1/incidents/INC-1/timeline"
    assert server.params(0) == {
        "entity": "ENT-1",
        "track": "attacker",
        "as_of": "2026-12-10T10:00:00Z",
        "limit": "200",
    }
    assert server.params(1)["cursor"] == "abc"
    assert "2026-10-14 02:10 UTC (skew -240s)" in out
    assert "EVD-2" in out
    assert "2026-10-14 03:00 UTC to 2026-10-14 04:00 UTC" in out
    assert out.index("AST-2") < out.index("Time unknown")
    assert out.index("Time unknown") < out.index("AST-9")


def test_show_marks_withheld_content_and_truncation() -> None:
    withheld = item(
        "OBS-4",
        "attacker",
        "2026-10-14T02:10:07+00:00",
        "2026-10-14T02:10:07+00:00",
        kind="observation",
        content_withheld=True,
        title=None,
    )
    out = TimelineServer((200, page([withheld], truncated=True))).ok("show", "INC-1")
    assert "(content withheld)" in out
    assert "more records than the timeline reads" in out


def test_show_says_so_when_nothing_is_on_the_timeline() -> None:
    out = TimelineServer((200, page([]))).ok("show", "INC-1")
    assert "No items with a known time." in out


def test_open_ended_interval_keeps_the_unknown_bound_unknown() -> None:
    server = TimelineServer(
        (200, page([item("AST-1", "attacker", None, "2026-10-14T05:00:00+00:00")]))
    )
    assert "... to 2026-10-14 05:00 UTC" in server.ok("show", "INC-1")
