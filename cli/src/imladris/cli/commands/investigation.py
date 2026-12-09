from typing import Annotated, Any

import typer

from imladris.cli.output import emit, state, table, utc
from imladris.cli.pages import all_rows

app = typer.Typer(
    name="investigation",
    help="Investigations: a question about an Incident, its scope and the work so far",
    no_args_is_help=True,
)

INCIDENT = typer.Argument(metavar="INCIDENT", help="Incident reference (INC-1) or id")
INVESTIGATION = typer.Argument(metavar="INVESTIGATION", help="Investigation reference (INV-1)")
STATUSES = "open, paused or concluded"
AS_OF = Annotated[str | None, typer.Option("--as-of", help="As it stood then (an ISO time)")]


def _window(i: dict[str, Any]) -> str:
    start, end = i["window_from"], i["window_until"]
    if start is None and end is None:
        return "any time"
    return f"{utc(start) if start else 'earliest'} to {utc(end) if end else 'now'}"


def _render(i: dict[str, Any]) -> str:
    entities = ", ".join(f"{e['reference']} ({e['name']})" for e in i["entities"]) or "none named"
    lines = [
        f"{i['reference']}  {i['question']}",
        f"Status {i['status']}; window {_window(i)}",
        f"Entities: {entities}",
        (
            f"{i['open_question_count']} open question(s), {i['run_count']} run(s), "
            f"{i['assertion_count']} assertion(s)"
        ),
    ]
    if i["conclusion"]:
        lines.append(f"Conclusion: {i['conclusion']}")
    if i["next_statuses"]:
        lines.append(f"May become: {', '.join(i['next_statuses'])}")
    lines.append(f"Revision {i['revision_number']} ({i['revision_id']}) by {i['recorded_by']}")
    return "\n".join(lines)


def _rows(items: list[dict[str, Any]]) -> str:
    return table(
        [
            (
                i["reference"],
                i["status"],
                i["open_question_count"],
                i["run_count"],
                i["assertion_count"],
                i["question"][:60],
            )
            for i in items
        ],
        ["REF", "STATUS", "OPEN Q", "RUNS", "ASSERTIONS", "QUESTION"],
    )


def _briefing(b: dict[str, Any]) -> str:
    incident = b["incident"]
    read = f"as of {utc(b['as_of'])}" if b["as_of"] else f"read {utc(b['generated_at'])}"
    out = [
        f"Briefing for {b['investigation']['reference']} in {incident['reference']} "
        f"({incident['title']}), {read}",
        "",
        _render(b["investigation"]),
        "",
        "Scope entities:",
    ]
    for e in b["entities"]:
        identifiers = ", ".join(f"{x['namespace']}:{x['value']}" for x in e["identifiers"])
        out.append(f"  {e['reference']}  {e['name']} [{identifiers}]")
    if not b["entities"]:
        out.append("  none named")
    out += ["", "Questions (open first):"]
    for q in b["open_questions"]:
        answer = f" -> {q['answer']}" if q["answer"] else ""
        out.append(f"  {q['reference']}  [{q['status']}] {q['question']}{answer}")
    if not b["open_questions"]:
        out.append("  none")
    out += ["", "Agent Runs (oldest first):"]
    for r in b["runs"]:
        state_ = "open" if r["closed_at"] is None else f"closed ({r['close_reason']})"
        out.append(f"  {r['reference']}  {r['agent']} {r['model']}, {r['purpose']}; {state_}")
    if not b["runs"]:
        out.append("  none")
    out += ["", "Linked Assertions:"]
    for a in b["assertions"]:
        confidence = a["assessment"]["confidence"] if a["assessment"] else "not assessed"
        out.append(
            f"  {a['reference']}  r{a['revision']['number']} [{confidence}] "
            f"{a['revision']['statement']}"
        )
    if not b["assertions"]:
        out.append("  none")
    out += ["", "Coverage (State Assertions for what this Investigation has looked at):"]
    for c in b["coverage"]:
        details = c["revision"]["details"] or {}
        subject = c["revision"]["subject"]
        out.append(
            f"  {c['reference']}  {subject['reference'] if subject else '?'} "
            f"{details.get('dimension')} {details.get('value')} "
            f"[{c['disposition']}, {c['review_status']}]"
        )
    if not b["coverage"]:
        out.append("  none recorded")
    out += ["", "What supports the linked Assertions (references only):"]
    for sup in b["support"]:
        withheld = (
            f", {sup['withheld_evidence']} Evidence withheld" if sup["withheld_evidence"] else ""
        )
        out.append(
            f"  {sup['assertion']}  observations {', '.join(sup['observations']) or 'none'}; "
            f"evidence {', '.join(sup['evidence']) or 'none'}{withheld}"
        )
    if not b["support"]:
        out.append("  none")
    out += ["", "Waiting for a Reviewer:"]
    for w in b["pending_review"]:
        out.append(f"  {w['assertion']}  [{w['disposition']}, {w['review_status']}]")
    if not b["pending_review"]:
        out.append("  none")
    out += ["", "Actions on the scope Entities (newest first):"]
    for act in b["actions"]:
        out.append(f"  {act['reference']}  [{act['status']}] {act['actor']}: {act['summary']}")
    if not b["actions"]:
        out.append("  none")
    timeline = b["timeline"]
    out += ["", "Timeline inside the window (oldest first):"]
    for item in timeline["items"]:
        at = item["time"]["earliest"] or item["time"]["latest"]
        title = "withheld" if item["content_withheld"] else (item["title"] or item["type_label"])
        out.append(f"  {utc(at) if at else 'unknown time'}  {item['reference']}  {title}")
    if not timeline["items"]:
        out.append("  nothing in the window")
    if timeline["next_cursor"]:
        window = b["investigation"]
        frm, until = window["window_from"], window["window_until"]
        flags = " ".join(f"--{k} {v}" for k, v in (("from", frm), ("to", until)) if v)
        out.append(
            f"  more follow: imladris timeline show {incident['reference']} {flags}".rstrip()
        )
    out += ["", "History (newest first):"]
    for h in b["history"]:
        out.append(
            f"  r{h['number']} {utc(h['recorded_at'])} {h['recorded_by']} [{h['status']}] "
            f"{h['reason'] or ''}".rstrip()
        )
    revision = b["investigation"]["revision_id"]
    out += ["", f"Next change to the Investigation is based on revision {revision}"]
    return "\n".join(out)


@app.command("list")
def list_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    status: Annotated[str | None, typer.Option("--status", help=f"One of {STATUSES}")] = None,
) -> None:
    """List the Incident's Investigations, by reference."""
    st = state(ctx)
    emit(
        st,
        all_rows(
            st.api, f"/incidents/{incident}/investigations", {"status": status} if status else None
        ),
        _rows,
    )


@app.command()
def show(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    as_of: AS_OF = None,
) -> None:
    """Show one Investigation (use `briefing` to resume work on it)."""
    st = state(ctx)
    params = {"as_of": as_of} if as_of else None
    emit(
        st,
        st.api.get(f"/incidents/{incident}/investigations/{investigation}", params=params),
        _render,
    )


@app.command()
def briefing(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    as_of: AS_OF = None,
) -> None:
    """Everything needed to resume an Investigation: start here, not from the Incident's lists.

    Scope, Open Questions, the Agent Runs and Assertions so far, and the history with reasons.
    """
    st = state(ctx)
    params = {"as_of": as_of} if as_of else None
    emit(
        st,
        st.api.get(f"/incidents/{incident}/investigations/{investigation}/briefing", params=params),
        _briefing,
    )


@app.command()
def history(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
) -> None:
    """List every Revision of an Investigation, newest first."""
    st = state(ctx)
    rows = all_rows(st.api, f"/incidents/{incident}/investigations/{investigation}/revisions")
    emit(
        st,
        rows,
        lambda rs: table(
            [
                (
                    r["number"],
                    utc(r["recorded_at"]),
                    r["recorded_by"],
                    r["status"],
                    r["reason"] or "",
                )
                for r in rs
            ],
            ["REV", "RECORDED", "BY", "STATUS", "WHY"],
        ),
    )


@app.command("open")
def open_(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    question: Annotated[
        str, typer.Option("--question", help="What this Investigation sets out to find")
    ],
    entity: Annotated[
        list[str] | None, typer.Option("--entity", help="Scope Entity (ENT-1); repeat for several")
    ] = None,
    window_from: Annotated[
        str | None, typer.Option("--from", help="Window start, ISO 8601 with zone")
    ] = None,
    window_until: Annotated[
        str | None, typer.Option("--until", help="Window end, ISO 8601 with zone")
    ] = None,
    reason: Annotated[str | None, typer.Option("--reason")] = None,
) -> None:
    """Open an Investigation. It starts open."""
    st = state(ctx)
    body = {
        "question": question,
        "entities": entity or [],
        "window": {"from": window_from, "until": window_until},
        "reason": reason,
    }
    emit(
        st,
        st.api.post(f"/incidents/{incident}/investigations", body),
        lambda i: f"Opened {_render(i)}",
    )


@app.command()
def revise(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    reason: Annotated[str, typer.Option("--reason", help="Why you are changing it")],
    status: Annotated[str | None, typer.Option("--status", help=f"One of {STATUSES}")] = None,
    question: Annotated[str | None, typer.Option("--question")] = None,
    conclusion: Annotated[
        str | None, typer.Option("--conclusion", help="What it found out; needed to conclude")
    ] = None,
    add_entity: Annotated[
        list[str] | None, typer.Option("--add-entity", help="Another scope Entity (ENT-1)")
    ] = None,
    window_from: Annotated[str | None, typer.Option("--from")] = None,
    window_until: Annotated[str | None, typer.Option("--until")] = None,
) -> None:
    """Record a new Revision: read the current one, apply your changes, send it.

    A status that cannot follow the current one is refused, naming those that can.
    """
    st = state(ctx)
    path = f"/incidents/{incident}/investigations/{investigation}"
    current = st.api.get(path)
    body = {
        "question": question or current["question"],
        "status": status or current["status"],
        "entities": [*[e["reference"] for e in current["entities"]], *(add_entity or [])],
        "window": {
            "from": window_from or current["window_from"],
            "until": window_until or current["window_until"],
        },
        "conclusion": conclusion if conclusion is not None else current["conclusion"],
        "based_on": current["revision_id"],
        "reason": reason,
    }
    emit(st, st.api.patch(path, body), lambda i: f"Revised {_render(i)}")


@app.command()
def link(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    assertion: Annotated[
        str | None, typer.Option("--assertion", help="Assertion (AST-1) to link")
    ] = None,
    coverage: Annotated[
        str | None,
        typer.Option(
            "--coverage", help="Coverage State Assertion (AST-2): what you have looked at"
        ),
    ] = None,
    agent_run: Annotated[
        str | None,
        typer.Option(
            "--agent-run", help="Agent Run (RUN-1) to link; leave out to link your own Run"
        ),
    ] = None,
) -> None:
    """Link an Assertion, a coverage State Assertion, or an Agent Run (your own by default).

    Linking again changes nothing. Agents: link your Run when you start working on it, and the
    coverage State Assertion (`estate propose ... coverage ...`) for what you searched.
    """
    st = state(ctx)
    if sum(x is not None for x in (assertion, coverage, agent_run)) > 1:
        typer.echo("Link one of --assertion, --coverage or --agent-run.", err=True)
        raise typer.Exit(2)
    body: dict[str, str | None]
    if assertion:
        body = {"kind": "assertion", "assertion": assertion}
    elif coverage:
        body = {"kind": "coverage_state_assertion", "assertion": coverage}
    else:
        body = {"kind": "agent_run", "agent_run": agent_run}
    emit(
        st,
        st.api.post(f"/incidents/{incident}/investigations/{investigation}/links", body),
        lambda link_: f"Linked {link_['kind']} {link_['assertion_id'] or link_['agent_run_id']}",
    )


@app.command()
def unlink(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    assertion: Annotated[
        str | None, typer.Option("--assertion", help="Assertion (AST-1) to unlink")
    ] = None,
    coverage: Annotated[
        str | None, typer.Option("--coverage", help="Coverage State Assertion (AST-2) to unlink")
    ] = None,
    agent_run: Annotated[
        str | None, typer.Option("--agent-run", help="Agent Run (RUN-1) to unlink")
    ] = None,
) -> None:
    """Remove a wrong link so the Briefing stops listing it (it stays in the audit log).

    Unlinking what is not linked changes nothing. Link it again if you removed the wrong one.
    """
    st = state(ctx)
    if sum(x is not None for x in (assertion, coverage, agent_run)) != 1:
        typer.echo("Unlink exactly one of --assertion, --coverage or --agent-run.", err=True)
        raise typer.Exit(2)
    params: dict[str, str]
    if assertion:
        params = {"kind": "assertion", "assertion": assertion}
    elif coverage:
        params = {"kind": "coverage_state_assertion", "assertion": coverage}
    else:
        params = {"kind": "agent_run", "agent_run": str(agent_run)}
    st.api.delete(f"/incidents/{incident}/investigations/{investigation}/links", params=params)
    if not st.as_json:
        typer.echo("Unlinked")


@app.command()
def ask(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    question: Annotated[str, typer.Argument(help="What is still to find out")],
) -> None:
    """Raise an Open Question for whoever works on the Investigation next."""
    st = state(ctx)
    emit(
        st,
        st.api.post(
            f"/incidents/{incident}/investigations/{investigation}/questions",
            {"question": question},
        ),
        lambda q: f"Raised question {q['reference']}",
    )


@app.command()
def settle(
    ctx: typer.Context,
    incident: Annotated[str, INCIDENT],
    investigation: Annotated[str, INVESTIGATION],
    question_id: Annotated[
        str, typer.Argument(metavar="QUESTION_ID", help="QST-1 or id, from the Briefing")
    ],
    status: Annotated[str, typer.Option("--status", help="answered, dropped or open")],
    answer: Annotated[str | None, typer.Option("--answer", help="Needed for answered")] = None,
) -> None:
    """Answer, drop or reopen an Open Question."""
    st = state(ctx)
    base = f"/incidents/{incident}/investigations/{investigation}"
    current = st.api.get(f"{base}/briefing")["open_questions"]
    found = next((q for q in current if question_id in (q["id"], q["reference"])), None)
    if found is None:
        typer.echo(f"No question {question_id} in this Investigation.", err=True)
        raise typer.Exit(1)
    body = {"status": status, "answer": answer, "version": found["version"]}
    emit(
        st,
        st.api.patch(f"{base}/questions/{found['id']}", body),
        lambda q: f"Question {q['reference']} is {q['status']}",
    )
