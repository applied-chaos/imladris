from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state

app = typer.Typer(
    name="markings",
    help="TLP and PAP markings: Analysts and Agents may only make one stricter, a Lead may loosen",
    no_args_is_help=True,
)

Tlp = Annotated[str | None, typer.Option(help="CLEAR, GREEN, AMBER, AMBER+STRICT or RED")]
Pap = Annotated[str | None, typer.Option(help="CLEAR, GREEN, AMBER or RED")]


@app.command("set")
def set_(
    ctx: typer.Context,
    code: str,
    record: Annotated[str, typer.Argument(help="Code of the record, such as HO-001 or EV-003")],
    version: Annotated[int, typer.Option(help="The version you read (see the record)")],
    tlp: Tlp = None,
    pap: Pap = None,
) -> None:
    """Set the TLP and/or PAP of an Observation, claim or Evidence."""
    if tlp is None and pap is None:
        fail("Give --tlp or --pap")
    body: dict[str, Any] = {"version": version}
    if tlp is not None:
        body["tlp"] = tlp
    if pap is not None:
        body["pap"] = pap
    st = state(ctx)
    emit(
        st,
        st.api.put(f"/incidents/{code}/records/{record}/markings", body),
        lambda m: f"{m['code']} is TLP:{m['tlp']} PAP:{m['pap']} (version {m['version']})",
    )
