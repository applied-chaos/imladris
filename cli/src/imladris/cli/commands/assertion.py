import hashlib
import json
import sys
import uuid
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="assertion",
    help="Assertions: typed claims, supported or contradicted by Observations, with Revisions",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
REF = typer.Argument(metavar="ASSERTION", help="AST-1 or id")
BASED_ON = typer.Option("--based-on", help="Id of the Revision you read (revision.id)")


def _rows(api: Any, path: str, params: dict[str, str]) -> list[dict[str, Any]]:
    rows: list[dict[str, Any]] = []
    cursor: dict[str, str] = {}
    while True:
        page = api.get(path, params={**params, **cursor})
        rows.extend(page["data"])
        if page["next_cursor"] is None:
            return rows
        cursor = {"cursor": page["next_cursor"]}


def _key(*parts: Any) -> str:
    digest = hashlib.sha256(json.dumps(parts, sort_keys=True).encode()).hexdigest()
    return str(uuid.uuid5(uuid.NAMESPACE_URL, f"imladris-assertion:{digest}"))


def _when(time: dict[str, Any]) -> str:
    earliest, latest = time["earliest"], time["latest"]
    if earliest is None and latest is None:
        return "time unknown"
    if earliest == latest:
        return utc(earliest)
    return f"{utc(earliest) if earliest else '...'} to {utc(latest) if latest else '...'}"


def _link_line(link: dict[str, Any]) -> str:
    target = link["target_reference"]
    if link["kind"] == "assertion":
        note = "" if link["target_is_current"] else " (since revised)"
        target = f"{target} r{link['revision_number']}{note}"
    text = "(content withheld)" if link["content_withheld"] else (link["summary"] or "")
    return f"  {link['relation']} {target}: {text}"


def _render_assertion(a: dict[str, Any]) -> str:
    r = a["revision"]
    flags = (" HYPOTHESIS" if a["hypothesis"] else "") + (" WITHDRAWN" if r["withdrawn"] else "")
    flags += "" if a["is_current"] else " (older Revision)"
    lines = [
        f"{a['reference']}  {r['type']}{flags}  Revision {r['number']} (id {r['id']})",
        r["statement"],
        f"Time: {_when(r['occurred'])}",
    ]
    for slot in ("subject", "object"):
        if r[slot]:
            lines.append(f"{slot.capitalize()}: {r[slot]['reference']} {r[slot]['name']}")
    if r["details"]:
        lines.append("Details: " + json.dumps(r["details"], sort_keys=True))
    if r["mitre_techniques"]:
        lines.append(
            "ATT&CK: "
            + ", ".join(f"{t['id']} {t['name'] or ''}".strip() for t in r["mitre_techniques"])
        )
    lines.append(
        f"Recorded: {utc(r['recorded_at'])} by {r['recorded_by']}"
        + (f"  Run: {r['agent_run_id']}" if r["agent_run_id"] else "")
        + (f"  Reason: {r['reason']}" if r["reason"] else "")
    )
    if r["links"]:
        lines += ["Links:", *(_link_line(link) for link in r["links"])]
    if a["assessment"]:
        s = a["assessment"]
        lines.append(
            f"Assessment: {s['confidence']} ({s['method']}, {s['assessed_by']}): {s['rationale']}"
        )
    else:
        lines.append("Assessment: none for this Revision")
    lines.append(f"Disposition: {a['disposition']}  Review status: {a['review_status']}")
    lines.append(_review_line(a["review"]) if a["review"] else "Review: none yet")
    lines.append(_support_line(a["independent_support"]))
    if a["independent_support"]["single_source"]:
        lines.append("WARNING single source: high confidence rests on one Evidence Object or fewer")
    if a["support_changes"]:
        lines += ["Changes behind it:", *(_change_line(c) for c in a["support_changes"])]
    return "\n".join(lines)


def _review_line(r: dict[str, Any]) -> str:
    replaced = f" by {r['superseded_by']}" if r["superseded_by"] else ""
    return (
        f"Review: {r['decision']}{replaced} ({r['reviewed_by']}, on r{r['revision_number']}, "
        f"{utc(r['recorded_at'])}): {r['rationale']}"
    )


def _support_line(s: dict[str, Any]) -> str:
    return (
        f"Independent support: {s['evidence_objects']} Evidence Object(s) behind "
        f"{s['supporting_observations']} supporting Observation(s)"
    )


def _change_line(c: dict[str, Any]) -> str:
    when = "after review" if c["after_review"] else "before review"
    via = f" beneath {c['via']}" if c["via"] else ""
    return f"  {c['kind']} {c['reference']}{via} ({utc(c['at'])}, {when}): {c['detail']}"


def _revision_line(r: dict[str, Any]) -> str:
    return f"r{r['number']}  {utc(r['recorded_at'])}  {r['recorded_by']}  {r['statement'][:60]}" + (
        "  WITHDRAWN" if r["withdrawn"] else ""
    )


def _split_ref(spec: str) -> tuple[str, int]:
    assertion, _, revision = spec.rpartition(":")
    if not assertion or not revision.isdigit():
        fail(f"{spec!r} must look like AST-1:2 (Assertion, then Revision number)")
    return assertion, int(revision)


def _content(
    file: Path | None,
    type_: str | None,
    statement: str | None,
    details_json: str | None,
    subject: str | None,
    object_: str | None,
    earliest: str | None,
    latest: str | None,
    mitre: list[str] | None,
    links: list[dict[str, Any]],
    assessment: tuple[str | None, str | None, str | None],
    reason: str | None,
) -> dict[str, Any]:
    if file is not None:
        text = sys.stdin.read() if str(file) == "-" else file.read_text()
        try:
            body = json.loads(text)
        except ValueError as error:
            fail(f"{file} is not valid JSON: {error}")
        if not isinstance(body, dict):
            fail(f"{file} must hold one JSON object")
    else:
        body = {}
    if type_ is not None:
        body["type"] = type_
    if statement is not None:
        body["statement"] = statement
    if details_json is not None:
        try:
            body["details"] = json.loads(details_json)
        except ValueError as error:
            fail(f"--details-json is not valid JSON: {error}")
    if subject is not None:
        body["subject"] = {"kind": "entity", "id": subject}
    if object_ is not None:
        body["object"] = {"kind": "entity", "id": object_}
    if earliest is not None or latest is not None:
        body["occurred"] = {"earliest": earliest, "latest": latest}
    if mitre:
        body["mitre_techniques"] = mitre
    if links:
        body["links"] = [*body.get("links", []), *links]
    if any(assessment):
        if not all(assessment):
            fail("--confidence, --rationale and --method go together")
        body["assessment"] = dict(
            zip(("confidence", "rationale", "method"), assessment, strict=True)
        )
    if reason is not None:
        body["reason"] = reason
    return body


FILE = typer.Option("--file", exists=True, dir_okay=False, help="JSON body, or - for stdin")


def _link_items(
    supports: list[str] | None,
    contradicts: list[str] | None,
    supports_assertion: list[str] | None,
    contradicts_assertion: list[str] | None,
) -> list[dict[str, Any]]:
    links: list[dict[str, Any]] = []
    for relation, observations, assertions in (
        ("supports", supports, supports_assertion),
        ("contradicts", contradicts, contradicts_assertion),
    ):
        links += [{"relation": relation, "observation": o} for o in observations or []]
        for spec in assertions or []:
            assertion, revision = _split_ref(spec)
            links.append({"relation": relation, "assertion": assertion, "revision": revision})
    return links


@app.command("list")
def list_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    type_: Annotated[str | None, typer.Option("--type", help="Only this type")] = None,
    withdrawn: Annotated[
        bool | None, typer.Option("--withdrawn/--no-withdrawn", help="Only (or never) withdrawn")
    ] = None,
    as_of: Annotated[str | None, typer.Option("--as-of", help="Show as recorded then")] = None,
    disposition: Annotated[
        str | None,
        typer.Option(
            "--disposition", help="proposed|accepted|disputed|refuted|superseded|withdrawn"
        ),
    ] = None,
    review_status: Annotated[
        str | None, typer.Option("--review-status", help="unreviewed|reviewed|stale")
    ] = None,
) -> None:
    """List an Incident's Assertions by reference."""
    st = state(ctx)
    params = {
        k: v
        for k, v in {
            "type": type_,
            "withdrawn": None if withdrawn is None else ("1" if withdrawn else "0"),
            "as_of": as_of,
            "disposition": disposition,
            "review_status": review_status,
        }.items()
        if v is not None
    }
    rows = _rows(st.api, f"/incidents/{incident}/assertions", params)

    def render(assertions: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    a["reference"],
                    a["revision"]["type"],
                    "hypothesis" if a["hypothesis"] else "supported",
                    a["assessment"]["confidence"] if a["assessment"] else "-",
                    a["disposition"],
                    a["review_status"],
                    a["revision"]["statement"][:60],
                )
                for a in assertions
            ],
            ["REFERENCE", "TYPE", "SUPPORT", "CONFIDENCE", "DISPOSITION", "REVIEW", "STATEMENT"],
        )

    emit(st, rows, render)


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    assertion: Annotated[str, REF],
    as_of: Annotated[str | None, typer.Option("--as-of", help="Show as recorded then")] = None,
) -> None:
    """Show one Assertion: statement, links, Assessment and the Revision id to base changes on."""
    st = state(ctx)
    params = {"as_of": as_of} if as_of else {}
    emit(
        st,
        st.api.get(f"/incidents/{incident}/assertions/{assertion}", params=params),
        _render_assertion,
    )


@app.command()
def revisions(
    ctx: typer.Context, incident: Annotated[str, INCIDENT], assertion: Annotated[str, REF]
) -> None:
    """List every Revision of an Assertion, newest first."""
    st = state(ctx)
    rows = _rows(st.api, f"/incidents/{incident}/assertions/{assertion}/revisions", {})
    emit(st, rows, lambda rs: "\n".join(_revision_line(r) for r in rs))


@app.command()
def propose(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    file: Annotated[Path | None, FILE] = None,
    type_: Annotated[str | None, typer.Option("--type")] = None,
    statement: Annotated[str | None, typer.Option("--statement")] = None,
    details_json: Annotated[str | None, typer.Option("--details-json")] = None,
    subject: Annotated[str | None, typer.Option("--subject", help="Entity ENT-1")] = None,
    object_: Annotated[str | None, typer.Option("--object", help="Entity ENT-2")] = None,
    occurred_earliest: Annotated[str | None, typer.Option("--occurred-earliest")] = None,
    occurred_latest: Annotated[str | None, typer.Option("--occurred-latest")] = None,
    mitre: Annotated[
        list[str] | None, typer.Option("--mitre", help="Technique id, repeatable")
    ] = None,
    supports: Annotated[
        list[str] | None, typer.Option("--supports", help="OBS-1, repeatable")
    ] = None,
    contradicts: Annotated[list[str] | None, typer.Option("--contradicts")] = None,
    supports_assertion: Annotated[
        list[str] | None, typer.Option("--supports-assertion", help="AST-1:2 (Revision 2)")
    ] = None,
    contradicts_assertion: Annotated[
        list[str] | None, typer.Option("--contradicts-assertion")
    ] = None,
    confidence: Annotated[str | None, typer.Option("--confidence")] = None,
    rationale: Annotated[str | None, typer.Option("--rationale")] = None,
    method: Annotated[str | None, typer.Option("--method")] = None,
    reason: Annotated[str | None, typer.Option("--reason")] = None,
) -> None:
    """Propose an Assertion. With no supporting link it is a Hypothesis (assess it unknown only)."""
    st = state(ctx)
    body = _content(
        file, type_, statement, details_json, subject, object_, occurred_earliest, occurred_latest,
        mitre, _link_items(supports, contradicts, supports_assertion, contradicts_assertion),
        (confidence, rationale, method), reason,
    )  # fmt: skip
    result = st.api.request(
        "POST",
        f"/incidents/{incident}/assertions",
        json=body,
        headers={"Idempotency-Key": _key("propose", incident, body)},
    )
    emit(st, result, lambda a: "Proposed " + _render_assertion(a))


@app.command()
def revise(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    assertion: Annotated[str, REF],
    based_on: Annotated[str, BASED_ON],
    file: Annotated[Path | None, FILE] = None,
    type_: Annotated[str | None, typer.Option("--type")] = None,
    statement: Annotated[str | None, typer.Option("--statement")] = None,
    details_json: Annotated[str | None, typer.Option("--details-json")] = None,
    subject: Annotated[str | None, typer.Option("--subject", help="Entity ENT-1")] = None,
    object_: Annotated[str | None, typer.Option("--object", help="Entity ENT-2")] = None,
    occurred_earliest: Annotated[str | None, typer.Option("--occurred-earliest")] = None,
    occurred_latest: Annotated[str | None, typer.Option("--occurred-latest")] = None,
    mitre: Annotated[list[str] | None, typer.Option("--mitre")] = None,
    supports: Annotated[list[str] | None, typer.Option("--supports")] = None,
    contradicts: Annotated[list[str] | None, typer.Option("--contradicts")] = None,
    supports_assertion: Annotated[list[str] | None, typer.Option("--supports-assertion")] = None,
    contradicts_assertion: Annotated[
        list[str] | None, typer.Option("--contradicts-assertion")
    ] = None,
    confidence: Annotated[str | None, typer.Option("--confidence")] = None,
    rationale: Annotated[str | None, typer.Option("--rationale")] = None,
    method: Annotated[str | None, typer.Option("--method")] = None,
    reason: Annotated[str | None, typer.Option("--reason")] = None,
) -> None:
    """Record a new Revision. Send the WHOLE new content (what you omit is dropped)."""
    st = state(ctx)
    body = _content(
        file, type_, statement, details_json, subject, object_, occurred_earliest, occurred_latest,
        mitre, _link_items(supports, contradicts, supports_assertion, contradicts_assertion),
        (confidence, rationale, method), reason,
    )  # fmt: skip
    body["based_on"] = based_on
    result = st.api.request(
        "PATCH",
        f"/incidents/{incident}/assertions/{assertion}",
        json=body,
        headers={"Idempotency-Key": _key("revise", incident, assertion, body)},
    )
    emit(st, result, lambda a: "Revised " + _render_assertion(a))


@app.command()
def withdraw(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    assertion: Annotated[str, REF],
    based_on: Annotated[str, BASED_ON],
    reason: Annotated[str | None, typer.Option("--reason")] = None,
) -> None:
    """Withdraw an Assertion you proposed. It stays on record and cannot be revised again."""
    st = state(ctx)
    body: dict[str, Any] = {"based_on": based_on}
    if reason is not None:
        body["reason"] = reason
    result = st.api.request(
        "POST",
        f"/incidents/{incident}/assertions/{assertion}/withdraw",
        json=body,
        headers={"Idempotency-Key": _key("withdraw", incident, assertion, body)},
    )
    emit(st, result, lambda a: "Withdrew " + _render_assertion(a))


@app.command()
def assess(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    assertion: Annotated[str, REF],
    based_on: Annotated[str, BASED_ON],
    confidence: Annotated[str, typer.Option("--confidence", help="unknown|low|medium|high")],
    rationale: Annotated[str, typer.Option("--rationale")],
    method: Annotated[str, typer.Option("--method", help="analyst|model|heuristic")],
) -> None:
    """Record an Assessment of the current Revision (low and above need a supporting link)."""
    st = state(ctx)
    body = {
        "based_on": based_on,
        "confidence": confidence,
        "rationale": rationale,
        "method": method,
    }
    result = st.api.request(
        "POST",
        f"/incidents/{incident}/assertions/{assertion}/assessments",
        json=body,
        headers={"Idempotency-Key": _key("assess", incident, assertion, body)},
    )
    emit(st, result, lambda r: "Assessed " + _render_assertion(r["assertion"]))


@app.command()
def review(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    assertion: Annotated[str, REF],
    decision: Annotated[str, typer.Option("--decision", help="accept|dispute|refute|supersede")],
    rationale: Annotated[str, typer.Option("--rationale")],
    based_on: Annotated[
        str | None,
        typer.Option("--based-on", help="Revision id you read; default: the current one"),
    ] = None,
    superseded_by: Annotated[
        str | None, typer.Option("--superseded-by", help="AST-2, only with supersede")
    ] = None,
) -> None:
    """Review an Assertion (Reviewers only; Agents never). Judges one Revision."""
    st = state(ctx)
    path = f"/incidents/{incident}/assertions/{assertion}"
    if based_on is None:
        based_on = str(st.api.get(path)["revision"]["id"])
    body: dict[str, Any] = {"based_on": based_on, "decision": decision, "rationale": rationale}
    if superseded_by is not None:
        body["superseded_by"] = superseded_by
    result = st.api.request(
        "POST",
        f"{path}/reviews",
        json=body,
        headers={"Idempotency-Key": _key("review", incident, assertion, body)},
    )
    emit(st, result, lambda r: "Reviewed " + _render_assertion(r["assertion"]))


@app.command()
def reviews(
    ctx: typer.Context, incident: Annotated[str, INCIDENT], assertion: Annotated[str, REF]
) -> None:
    """List every Review of an Assertion, newest first, across its Revisions."""
    st = state(ctx)
    rows = _rows(st.api, f"/incidents/{incident}/assertions/{assertion}/reviews", {})
    emit(st, rows, lambda rs: "\n".join(_review_line(r) for r in rs))


@app.command()
def queue(ctx: typer.Context, incident: Annotated[str, INCIDENT]) -> None:
    """List the Assertions that need a Reviewer: unreviewed or stale, not withdrawn."""
    st = state(ctx)
    rows = _rows(st.api, f"/incidents/{incident}/review-queue", {})

    def render(assertions: list[dict[str, Any]]) -> str:
        return table(
            [
                (
                    a["reference"],
                    a["review_status"],
                    a["disposition"],
                    str(len(a["support_changes"])),
                    "single source" if a["independent_support"]["single_source"] else "",
                    a["revision"]["statement"][:60],
                )
                for a in assertions
            ],
            ["REFERENCE", "REVIEW", "DISPOSITION", "CHANGES", "WARNING", "STATEMENT"],
        )

    emit(st, rows, render)
