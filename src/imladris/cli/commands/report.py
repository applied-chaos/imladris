import hashlib
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state

app = typer.Typer(
    name="report",
    help="Incident Report: accepted, supported Findings and the Timeline, footnoted to Evidence",
    no_args_is_help=True,
)

_EXTENSIONS = {"markdown": "md", "pdf": "pdf", "json": "json"}


def _render(r: dict[str, Any]) -> str:
    lines = [
        f"{r['incident_code']} Incident Report, {r['version']['label']}"
        + (f", approved by {r['version']['approved_by']}" if r["version"]["approved"] else ""),
        "",
        f"{r['counts']['findings']} Findings included, {r['counts']['excluded']} excluded, "
        f"{r['counts']['events']} Events, {r['counts']['citations']} footnotes",
        "",
    ]
    lines += [f"{f['code']}  {f['statement']}" for f in r["findings"]]
    for x in r["excluded"]:
        lines.append(f"excluded {x['code']}: {x['reason']}. {x['detail']}")
    for x in r["refuting"]:
        lines.append(f"{x['code']} has {x['count']} refuting Citation(s)")
    if r["uncited_events"]:
        lines.append(f"Events without Evidence: {', '.join(r['uncited_events'])}")
    return "\n".join(lines)


@app.command()
def show(ctx: typer.Context, code: str) -> None:
    """Show what the Report includes and what it leaves out."""
    st = state(ctx)
    emit(st, st.api.get(f"/incidents/{code}/report"), _render)


@app.command()
def export(
    ctx: typer.Context,
    code: str,
    format_: Annotated[str, typer.Option("--format", help="markdown, pdf or json")],
    output: Annotated[
        Path | None, typer.Option(help="File to write (default: ./<code>-report.<ext>)")
    ] = None,
) -> None:
    """Write the Report. `json` is the whole Incident as an Import Bundle."""
    st = state(ctx)
    if format_ not in _EXTENSIONS:
        raise typer.BadParameter("use markdown, pdf or json", param_hint="--format")
    content: bytes = st.api.request(
        "POST", f"/incidents/{code}/report/export", raw=True, json={"format": format_}
    )
    target = output or Path(f"{code}-report.{_EXTENSIONS[format_]}")
    target.write_bytes(content)
    digest = hashlib.sha256(content).hexdigest()
    if st.as_json:
        typer.echo(f'{{"path": "{target}", "sha256": "{digest}", "size_bytes": {len(content)}}}')
    else:
        typer.echo(f"Wrote {target} (sha256 {digest})")


@app.command()
def approve(ctx: typer.Context, code: str) -> None:
    """Approve the Report as it stands (Lead only)."""
    st = state(ctx)
    emit(
        st,
        st.api.post(f"/incidents/{code}/report/approve", {}),
        lambda v: f"{v['label']}, approved by {v['approved_by']}",
    )
