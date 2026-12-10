import hashlib
import json
import uuid
from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="estate",
    help="Estate overview: compromise, containment, remediation and coverage of every Entity",
    no_args_is_help=True,
)

DIMENSIONS = ("compromise", "containment", "remediation", "coverage")


def _key(*parts: Any) -> str:
    digest = hashlib.sha256(json.dumps(parts, sort_keys=True).encode()).hexdigest()
    return str(uuid.uuid5(uuid.NAMESPACE_URL, f"imladris-estate:{digest}"))


def _vulnerabilities(v: dict[str, Any]) -> str:
    if not v["instances"]:
        return "-"
    parts = [
        (v["exposed"], "exposed"),
        (v["exploitation_suspected"], "exploitation suspected"),
        (v["exploitation_confirmed"], "exploitation confirmed"),
        (v["remediated"], "remediated"),
        (v["verified"], "verified"),
        (v["pending"], "pending"),
    ]
    return f"{v['instances']}: " + (", ".join(f"{n} {w}" for n, w in parts if n) or "unknown")


def _render(rows: list[dict[str, Any]]) -> str:
    def cell(row: dict[str, Any], dimension: str) -> str:
        return str(next(s["value"] for s in row["states"] if s["dimension"] == dimension))

    pending = [
        (row["entity"]["reference"], state_["dimension"], p)
        for row in rows
        for state_ in row["states"]
        for p in state_["pending"]
    ]
    out = [
        table(
            [
                (
                    row["entity"]["reference"],
                    row["entity"]["name"],
                    row["entity"]["kind"],
                    *(cell(row, d) for d in DIMENSIONS),
                    sum(len(s["pending"]) for s in row["states"]) or "-",
                    _vulnerabilities(row["vulnerabilities"]),
                )
                for row in rows
            ],
            [
                "ENTITY",
                "NAME",
                "KIND",
                *(d.upper() for d in DIMENSIONS),
                "PENDING",
                "VULNERABILITIES",
            ],
        )
    ]
    conflicts = [
        (row["entity"]["reference"], state_["dimension"], state_["value"], c)
        for row in rows
        for state_ in row["states"]
        for c in state_["conflicts"]
    ]
    if conflicts:
        out += [
            "",
            "CONFLICT: other Incidents accepted a different reading "
            "(the latest Review is shown above):",
        ]
        for entity, dimension, value, c in conflicts:
            out.append(
                f"  {entity} {dimension}: {value} above, "
                f"but {c['incident']} says {c['value']} ({c['reference']})"
            )
    if pending:
        out += ["", "Proposals waiting for review (not counted above):"]
        for entity, dimension, p in pending:
            stale = ", support changed" if p["review_status"] == "stale" else ""
            out.append(
                f"  {p['reference']}  {entity} {dimension} {p['value']} "
                f"({p['incident']}, {p['review_status']}{stale})"
            )
    return "\n".join(out)


@app.command("list")
def list_(
    ctx: typer.Context,
    kind: Annotated[str | None, typer.Option("--kind", help="Entity kind, e.g. server")] = None,
    text: Annotated[
        str | None, typer.Option("--q", help="Match a name or an identifier value")
    ] = None,
    incident: Annotated[
        str | None, typer.Option("--incident", help="Count only this Incident's State Assertions")
    ] = None,
    compromise: Annotated[
        str | None, typer.Option("--compromise", help="Current value, or unknown")
    ] = None,
    containment: Annotated[
        str | None, typer.Option("--containment", help="Current value, or unknown")
    ] = None,
    remediation: Annotated[
        str | None, typer.Option("--remediation", help="Current value, or unknown")
    ] = None,
    coverage: Annotated[
        str | None, typer.Option("--coverage", help="Current value, or unknown")
    ] = None,
    pending: Annotated[
        bool, typer.Option("--pending", help="Only Entities with a proposal to review")
    ] = False,
    vulnerable: Annotated[
        bool, typer.Option("--vulnerable", help="Only Entities with a Vulnerability Instance")
    ] = False,
) -> None:
    """List every Entity with its current state per dimension; unknown means nothing is accepted."""
    st = state(ctx)
    params = {
        k: v
        for k, v in {
            "kind": kind,
            "q": text,
            "incident": incident,
            "compromise": compromise,
            "containment": containment,
            "remediation": remediation,
            "coverage": coverage,
            "pending": "1" if pending else None,
            "vulnerable": "1" if vulnerable else None,
        }.items()
        if v
    }
    emit(st, all_rows(st.api, "/estate", params), _render)


@app.command()
def propose(
    ctx: typer.Context,
    incident: Annotated[str, typer.Argument(metavar="INCIDENT", help="Incident (INC-1) or id")],
    entity: Annotated[str, typer.Argument(metavar="ENTITY", help="Entity (ENT-1)")],
    dimension: Annotated[str, typer.Argument(help=f"One of {', '.join(DIMENSIONS)}")],
    value: Annotated[str, typer.Argument(help="A value of that dimension, e.g. confirmed")],
    statement: Annotated[
        str | None, typer.Option("--statement", help="Default: ENTITY DIMENSION is VALUE.")
    ] = None,
    supports: Annotated[
        list[str] | None, typer.Option("--supports", help="OBS-1, repeatable")
    ] = None,
    contradicts: Annotated[list[str] | None, typer.Option("--contradicts")] = None,
    confidence: Annotated[str | None, typer.Option("--confidence")] = None,
    rationale: Annotated[str | None, typer.Option("--rationale")] = None,
    method: Annotated[str | None, typer.Option("--method")] = None,
) -> None:
    """Propose a State Assertion; it shows as pending until a Reviewer accepts it."""
    st = state(ctx)
    body: dict[str, Any] = {
        "type": "entity_state",
        "statement": statement or f"{entity} {dimension} is {value}.",
        "subject": {"kind": "entity", "id": entity},
        "details": {"dimension": dimension, "value": value},
        "links": [
            *({"relation": "supports", "observation": o} for o in supports or []),
            *({"relation": "contradicts", "observation": o} for o in contradicts or []),
        ],
    }
    assessment = (confidence, rationale, method)
    if any(assessment):
        if not all(assessment):
            typer.echo("--confidence, --rationale and --method go together", err=True)
            raise typer.Exit(2)
        body["assessment"] = dict(
            zip(("confidence", "rationale", "method"), assessment, strict=True)
        )
    result = st.api.request(
        "POST",
        f"/incidents/{incident}/assertions",
        json=body,
        headers={"Idempotency-Key": _key("propose", incident, body)},
    )
    emit(
        st,
        result,
        lambda a: (
            f"Proposed {a['reference']}: {entity} {dimension} {value} "
            f"(revision {a['revision']['id']}); pending review"
        ),
    )
