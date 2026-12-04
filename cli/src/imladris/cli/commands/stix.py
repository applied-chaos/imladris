"""STIX 2.1 export of an Incident, and pushing a bundle to an external TAXII 2.1 server."""

import json
import os
import time
from pathlib import Path
from typing import Annotated, Any

import httpx
import typer

from imladris.cli import exports
from imladris.cli.client import fail
from imladris.cli.output import state

app = typer.Typer(name="stix", help="STIX 2.1 export and TAXII push", no_args_is_help=True)

TAXII = "application/taxii+json;version=2.1"
STATUS_POLL_SECONDS = 1.0


@app.command()
def export(
    ctx: typer.Context,
    code: str,
    output: Annotated[
        Path | None, typer.Option(help="File to write (default: ./<code>-stix.json)")
    ] = None,
    ceiling: Annotated[
        str | None,
        typer.Option(
            help="Export Ceiling: CLEAR, GREEN, AMBER, AMBER+STRICT or RED (default: Incident TLP)"
        ),
    ] = None,
    name_individuals: Annotated[
        bool, typer.Option(help="Name authors instead of the organisation (Lead only)")
    ] = False,
    timeout: Annotated[int, typer.Option(help="Seconds to wait for the export job")] = 600,
) -> None:
    """Export the Incident as a STIX 2.1 bundle: accepted claims only, Findings and Verdicts only
    when Supported, nothing above the Export Ceiling."""
    st = state(ctx)
    base = f"/incidents/{code}/stix-exports"
    body: dict[str, Any] = {}
    if ceiling:
        body["ceiling"] = ceiling
    if name_individuals:
        body["name_individuals"] = True
    job = exports.await_job(st, base, st.api.post(base, body), timeout)
    left_out, withheld = job.get("omitted_above_ceiling") or 0, job.get("citations_withheld") or 0
    if (left_out or withheld) and not st.as_json:
        typer.echo(
            f"Export Ceiling {job['ceiling']}: {left_out} records and {withheld} "
            "Citations left out",
            err=True,
        )
    exports.save(st, base, job, output or Path(f"{code}-stix.json"))


def taxii_client(headers: dict[str, str], auth: tuple[str, str] | None) -> httpx.Client:
    return httpx.Client(headers=headers, auth=auth, timeout=60)


def _api_root(collection_url: str) -> str:
    root, sep, _ = collection_url.rstrip("/").partition("/collections/")
    if not sep:
        fail("The collection URL must look like https://host/root/collections/<id>/")
    return root


def _batches(objects: list[Any], size: int) -> list[list[Any]]:
    return [objects[i : i + size] for i in range(0, len(objects), size)]


@app.command()
def push(
    ctx: typer.Context,
    collection_url: Annotated[str, typer.Argument(help="TAXII 2.1 collection URL")],
    code: Annotated[str | None, typer.Option(help="Incident to export first")] = None,
    file: Annotated[
        Path | None, typer.Option(help="A bundle already exported with `stix export`")
    ] = None,
    ceiling: Annotated[str | None, typer.Option(help="Export Ceiling when exporting first")] = None,
    token: Annotated[
        str | None, typer.Option(envvar="TAXII_TOKEN", help="Bearer token for the TAXII server")
    ] = None,
    username: Annotated[str | None, typer.Option(envvar="TAXII_USERNAME")] = None,
    password: Annotated[str | None, typer.Option(envvar="TAXII_PASSWORD")] = None,
    batch_size: Annotated[int, typer.Option(help="Objects per request")] = 250,
    timeout: Annotated[
        int, typer.Option(help="Seconds to wait for the export job and for each batch")
    ] = 600,
) -> None:
    """Push a STIX bundle to an external TAXII 2.1 server. Give `--code` to export the Incident
    first (same rules as `stix export`) or `--file` for a bundle you already have."""
    if (code is None) == (file is None):
        fail("Give exactly one of --code and --file")
    st = state(ctx)
    if file is not None:
        bundle = json.loads(file.read_text())
    else:
        base = f"/incidents/{code}/stix-exports"
        body = {"ceiling": ceiling} if ceiling else {}
        job = exports.await_job(st, base, st.api.post(base, body), timeout)
        bundle = json.loads(st.api.download(f"{base}/{job['id']}/download"))
    objects = bundle["objects"]

    headers = {"Accept": TAXII, "Content-Type": TAXII}
    if token:
        headers["Authorization"] = f"Bearer {token}"
    auth = (username, password or os.environ.get("TAXII_PASSWORD", "")) if username else None
    root = _api_root(collection_url)
    with taxii_client(headers, auth) as client:
        for batch in _batches(objects, batch_size):
            response = client.post(
                f"{collection_url.rstrip('/')}/objects/", json={"objects": batch}
            )
            if response.status_code not in (200, 202):
                fail(f"TAXII server answered {response.status_code}: {response.text[:200]}")
            status = response.json()
            deadline = time.monotonic() + timeout
            while status.get("status") == "pending":
                if time.monotonic() >= deadline:
                    fail(f"TAXII status {status['id']} is still pending")
                time.sleep(STATUS_POLL_SECONDS)
                polled = client.get(f"{root}/status/{status['id']}/")
                polled.raise_for_status()
                status = polled.json()
            if status.get("failure_count"):
                failures = json.dumps(status.get("failures", []))[:300]
                fail(f"TAXII server rejected {status['failure_count']} objects: {failures}")
    typer.echo(f"Pushed {len(objects)} objects to {collection_url}")
