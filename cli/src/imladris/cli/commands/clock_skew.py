from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.options import TagColour, TagNames, apply_tags, tags_text
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="clock-skew",
    help="Clock Skew: a correction to times a Host recorded, backed by Evidence",
    no_args_is_help=True,
)


def _seconds(value: str) -> int:
    """Accepts 192, +192, -60, +3m12s, -1h or 45s."""
    text = value.strip()
    sign = -1 if text.startswith("-") else 1
    text = text.lstrip("+-")
    if text.isdigit():
        return sign * int(text)
    total, number = 0, ""
    units = {"h": 3600, "m": 60, "s": 1}
    for ch in text:
        if ch.isdigit():
            number += ch
        elif ch in units and number:
            total += int(number) * units[ch]
            number = ""
        else:
            fail(f"Cannot read {value!r} as an offset; use seconds or forms like +3m12s")
    if number or not total:
        fail(f"Cannot read {value!r} as an offset; use seconds or forms like +3m12s")
    return sign * total


def _line(s: dict[str, Any]) -> str:
    host = f"{s['host']['code']} {s['host']['name']}"
    backed = ", ".join(s["evidence"])
    state = s["review_state"]
    version = f"  v{s['version']}" if "version" in s else ""
    tagged = f"  tagged {tags_text(s)}" if tags_text(s) else ""
    return f"{s['code']}  {host}  {s['label']}  {state}  backed by {backed}{version}{tagged}"


@app.command("set")
def set_(
    ctx: typer.Context,
    code: str,
    host: str,
    offset: Annotated[str, typer.Option(help="Time to add: 192, +3m12s, -1h (use --offset=-1h)")],
    cite: Annotated[list[str], typer.Option(help="Evidence code backing it; repeatable, required")],
    locator: Annotated[str, typer.Option(help="Where in the Evidence")] = "",
    excerpt: Annotated[str, typer.Option()] = "",
    note: Annotated[str, typer.Option()] = "",
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Record a Host's Clock Skew, replacing its earlier one."""
    st = state(ctx)
    body = {
        "offset_seconds": _seconds(offset),
        "note": note,
        "citations": [{"evidence": ev, "locator": locator, "excerpt": excerpt} for ev in cite],
    }
    done = st.api.put(f"/incidents/{code}/hosts/{host}/clock-skew", body)
    apply_tags(st, f"/incidents/{code}/clock-skews/{done['code']}", tag, tag_colour)
    emit(st, done, lambda s: f"Recorded Clock Skew {_line(s)}")


@app.command()
def show(ctx: typer.Context, code: str, host: str) -> None:
    """Show a Host's Clock Skew."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/hosts/{host}/clock-skew"), _line)


@app.command("list")
def list_(ctx: typer.Context, code: str) -> None:
    """List every Clock Skew in an Incident."""
    st = state(ctx)

    def render(items: list[dict[str, Any]]) -> str:
        rows = [
            (
                s["host"]["code"],
                s["host"]["name"],
                s["label"],
                ", ".join(s["evidence"]),
                utc(s["recorded_at"]),
                s["recorded_by"],
            )
            for s in items
        ]
        return table(rows, ["HOST", "NAME", "SKEW", "EVIDENCE", "RECORDED", "BY"])

    emit(st, st.api.get(f"/incidents/{code}/clock-skews"), render)


@app.command()
def clear(
    ctx: typer.Context,
    code: str,
    host: str,
    version: Annotated[
        int, typer.Option("--version", help="Version of the Clock Skew you read (see `show`)")
    ],
) -> None:
    """Remove a Host's Clock Skew; it stays in the audit log."""
    st = state(ctx)
    st.api.delete(f"/incidents/{code}/hosts/{host}/clock-skew", params={"version": version})
    typer.echo(f"Cleared Clock Skew on {host}")
