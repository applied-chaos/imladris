import json
from pathlib import Path
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.commands.imports import _await
from imladris.cli.enrichment import agent
from imladris.cli.enrichment import config as enrichment_config
from imladris.cli.enrichment import software as software_agent
from imladris.cli.enrichment.sources import NVD, SOURCES, VIRUSTOTAL_TERMS
from imladris.cli.output import emit, state

app = typer.Typer(
    name="enrich",
    help="Enrichment Agent: look Observations up in third-party sources (ADR 0018)",
    no_args_is_help=True,
)


@app.command()
def run(
    ctx: typer.Context,
    incident: str,
    observation: Annotated[
        list[str] | None, typer.Option("--observation", help="Only this Observation (repeatable)")
    ] = None,
    source: Annotated[
        list[str] | None, typer.Option("--source", help=f"Only this source: {', '.join(SOURCES)}")
    ] = None,
    refresh: Annotated[
        bool, typer.Option("--refresh", help="Look up again even within 7 days of a lookup")
    ] = False,
    config: Annotated[
        Path | None, typer.Option("--config", help="Settings file (default: the user config dir)")
    ] = None,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for a queued Import")] = 600,
) -> None:
    """Look up the IP Addresses and Domain Names of an Incident and propose Verdicts.

    Needs an Agent token for the Incident (`imladris agents issue`). Each response is uploaded as
    Evidence; Verdicts that meet a configured threshold are submitted as one proposed Import.
    PAP RED Observations are never looked up; PAP AMBER ones use passive sources only.
    """
    st = state(ctx)
    try:
        settings = enrichment_config.load(config)
    except enrichment_config.ConfigError as exc:
        fail(str(exc))
    names = source or []
    for name in names:
        if name not in SOURCES:
            fail(f"Unknown source {name!r}; known: {', '.join(SOURCES)}")
        if not settings.sources[name].enabled:
            fail(f"{name} is not enabled; set sources.{name}.enabled in the config. {_terms(name)}")
    active = names or [n for n in SOURCES if settings.sources[n].enabled]
    if "virustotal" in active:
        typer.echo(f"warning: {VIRUSTOTAL_TERMS}", err=True)

    def push(bundle: dict[str, Any]) -> dict[str, Any]:
        result = st.api.send_bytes(
            f"/incidents/{incident}/imports", _dump(bundle), "application/json"
        )
        return _await(st, incident, result["batch"], timeout)

    with st.lookup_factory() as lookup:
        report = agent.run(
            st,
            incident,
            settings,
            lookup,
            observations=observation or [],
            sources=names,
            refresh=refresh,
            timeout=timeout,
            on_import=push,
        )
    summary = {
        "evidence": report.evidence,
        "verdicts": [v["id"] for v in report.verdicts],
        "import": report.import_code,
        "failed": report.failed,
    }

    def render(_: Any) -> str:
        lines = [*report.lines]
        if report.import_code:
            lines.append(
                f"Proposed {len(report.verdicts)} Verdicts in {report.import_code} for review."
            )
        else:
            lines.append("Nothing to propose.")
        return "\n".join(lines)

    emit(st, summary, render)
    if report.failed:
        raise typer.Exit(1)


@app.command()
def software(
    ctx: typer.Context,
    incident: str,
    observation: Annotated[
        list[str] | None, typer.Option("--observation", help="Only this Software (repeatable)")
    ] = None,
    refresh: Annotated[
        bool, typer.Option("--refresh", help="Look up again even within 7 days of a lookup")
    ] = False,
    config: Annotated[
        Path | None, typer.Option("--config", help="Settings file (default: the user config dir)")
    ] = None,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for a queued Import")] = 600,
) -> None:
    """Match Software CPEs against NVD and propose Exposures (ADR 0034).

    Needs an Agent token for the Incident. Only live Software with a CPE that names a concrete
    version is looked up, one NVD request per CPE; each response is uploaded as Evidence and the
    matched CVEs are submitted as one proposed Import of Exposures. PAP RED Software is never
    looked up.
    """
    st = state(ctx)
    try:
        settings = enrichment_config.load(config)
    except enrichment_config.ConfigError as exc:
        fail(str(exc))
    if not settings.sources[NVD].enabled:
        fail(f"{NVD} is not enabled; set sources.{NVD}.enabled in the config.")

    def push(bundle: dict[str, Any]) -> dict[str, Any]:
        result = st.api.send_bytes(
            f"/incidents/{incident}/imports", _dump(bundle), "application/json"
        )
        return _await(st, incident, result["batch"], timeout)

    with st.lookup_factory() as lookup:
        report = software_agent.run(
            st,
            incident,
            settings,
            lookup,
            observations=observation or [],
            refresh=refresh,
            timeout=timeout,
            on_import=push,
        )
    summary = {
        "evidence": report.evidence,
        "exposures": [e["id"] for e in report.exposures],
        "import": report.import_code,
        "failed": report.failed,
    }

    def render(_: Any) -> str:
        lines = [*report.lines]
        if report.import_code:
            lines.append(
                f"Proposed {len(report.exposures)} Exposures in {report.import_code} for review."
            )
        else:
            lines.append("Nothing to propose.")
        return "\n".join(lines)

    emit(st, summary, render)
    if report.failed:
        raise typer.Exit(1)


def _terms(name: str) -> str:
    return VIRUSTOTAL_TERMS if name == "virustotal" else ""


def _dump(bundle: dict[str, Any]) -> bytes:
    return json.dumps(bundle).encode()
