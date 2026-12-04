"""Follow a server-side export job and write its file, checking the SHA-256 it recorded."""

import hashlib
import time
from pathlib import Path
from typing import Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import State

POLL_SECONDS = 1.0


def await_job(st: State, base: str, job: dict[str, Any], timeout: int) -> dict[str, Any]:
    deadline = time.monotonic() + timeout
    while job["status"] in ("queued", "running"):
        if time.monotonic() >= deadline:
            fail(f"Export {job['id']} is still {job['status']}; see `{base}`")
        time.sleep(POLL_SECONDS)
        job = st.api.get(f"{base}/{job['id']}")
    if job["status"] == "failed":
        fail(f"Export failed: {job['error']}")
    return job


def save(st: State, base: str, job: dict[str, Any], target: Path) -> None:
    content = st.api.download(f"{base}/{job['id']}/download")
    digest = hashlib.sha256(content).hexdigest()
    if digest != job["sha256"]:
        fail(f"The downloaded file does not match the recorded SHA-256 {job['sha256']}")
    target.write_bytes(content)
    if st.as_json:
        typer.echo(f'{{"path": "{target}", "sha256": "{digest}", "size_bytes": {len(content)}}}')
    else:
        typer.echo(f"Wrote {target} (sha256 {digest})")
