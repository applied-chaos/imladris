from enum import StrEnum
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="observations",
    help="Observations: Hosts, IP Addresses, Domain Names, Networks, Services and Files",
    no_args_is_help=True,
)


class Kind(StrEnum):
    HOST = "host"
    IP = "ip"
    DOMAIN = "domain"
    NETWORK = "network"
    SERVICE = "service"
    FILE = "file"


class ApiKind(StrEnum):
    HOST = "host"
    IP_ADDRESS = "ip_address"
    DOMAIN_NAME = "domain_name"
    NETWORK = "network"
    SERVICE = "service"
    FILE = "file"


_API_KIND = {
    Kind.HOST: "host",
    Kind.IP: "ip_address",
    Kind.DOMAIN: "domain_name",
    Kind.NETWORK: "network",
    Kind.SERVICE: "service",
    Kind.FILE: "file",
}
_VALUE_FIELD = {
    Kind.HOST: "name",
    Kind.IP: "address",
    Kind.DOMAIN: "name",
    Kind.NETWORK: "cidr",
    Kind.FILE: "name",
}

OS = Annotated[str | None, typer.Option("--os", help="Host: operating system")]
HostType = Annotated[str | None, typer.Option(help="Host: physical, virtual, container or cloud")]
OnHost = Annotated[str | None, typer.Option("--host", help="Service or File: code of its Host")]
Product = Annotated[str | None, typer.Option(help="Service: product")]
Version = Annotated[str | None, typer.Option(help="Service: version")]
Path = Annotated[str | None, typer.Option("--path", help="File: path")]
Sha256 = Annotated[str | None, typer.Option(help="File: SHA-256")]
Size = Annotated[int | None, typer.Option(help="File: size in bytes")]


def _fields(**options: Any) -> dict[str, Any]:
    return {k: v for k, v in options.items() if v is not None}


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [(o["code"], o["kind"], o["name"], o["relationships"], o["created_by"]) for o in items]
    return table(rows, ["CODE", "KIND", "NAME", "RELATIONSHIPS", "RECORDED BY"])


def _relationship_rows(items: list[dict[str, Any]], side: str) -> list[tuple[Any, ...]]:
    other = "target" if side == "outgoing" else "source"
    return [
        (
            r["code"],
            side,
            r["type"],
            f"{r[other]['code']} {r[other]['name']}",
            _window(r),
            r["confidence_label"] or "-",
            len(r["citations"]),
        )
        for r in items
    ]


def _window(r: dict[str, Any]) -> str:
    if not (r["start_time"] or r["stop_time"]):
        return "-"
    start = utc(r["start_time"]) if r["start_time"] else "..."
    stop = utc(r["stop_time"]) if r["stop_time"] else "now"
    return f"{start} to {stop}"


def _render_one(o: dict[str, Any]) -> str:
    lines = [("Observation", f"{o['code']}  {o['name']}"), ("Kind", o["kind"])]
    lines += [(k, str(v)) for k, v in o["attributes"].items() if v not in (None, "")]
    lines += [("Recorded", f"{utc(o['created_at'])} by {o['created_by']}")]
    text = "\n".join(f"{k:<14}{v}" for k, v in lines)
    rows = _relationship_rows(o["outgoing"], "outgoing") + _relationship_rows(
        o["incoming"], "incoming"
    )
    if rows:
        text += "\n\n" + table(
            rows,
            ["CODE", "DIRECTION", "TYPE", "OTHER RECORD", "TIME RANGE", "CONFIDENCE", "CITATIONS"],
        )
    return text


def _base(code: str) -> str:
    return f"/incidents/{code}/observations"


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    kind: Annotated[ApiKind | None, typer.Option()] = None,
    q: Annotated[str | None, typer.Option(help="Match code, name or key")] = None,
) -> None:
    """List an Incident's Observations in the order they were recorded."""
    st = state(ctx)
    params = {k: v for k, v in {"kind": kind, "q": q}.items() if v}
    emit(st, st.api.get(_base(code), params=params), _render_list)


@app.command()
def show(ctx: typer.Context, code: str, observation: str) -> None:
    """Show an Observation's attributes and Relationships."""
    st = state(ctx)
    emit(st, st.api.get(f"{_base(code)}/{observation}"), _render_one)


@app.command()
def add(
    ctx: typer.Context,
    code: str,
    kind: Annotated[Kind, typer.Argument(help="What was seen")],
    value: Annotated[
        str,
        typer.Argument(
            help="Name, address, CIDR range or port/protocol (e.g. 445/tcp); a File's name"
        ),
    ],
    os: OS = None,
    host_type: HostType = None,
    on_host: OnHost = None,
    product: Product = None,
    version: Version = None,
    path: Path = None,
    sha256: Sha256 = None,
    size_bytes: Size = None,
) -> None:
    """Record an Observation. Natural keys are unique within the Incident."""
    st = state(ctx)
    body: dict[str, Any] = {"kind": _API_KIND[kind]}
    if kind is Kind.SERVICE:
        port, _, protocol = value.partition("/")
        if not port.isdigit() or not protocol:
            fail("A Service is given as port/protocol, for example 445/tcp")
        body |= {"port": int(port), "protocol": protocol}
    else:
        body[_VALUE_FIELD[kind]] = value
    body |= _fields(
        os=os,
        host_type=host_type,
        host=on_host,
        product=product,
        version=version,
        path=path,
        sha256=sha256,
        size_bytes=size_bytes,
    )
    created = st.api.post(_base(code), body)
    emit(st, created, lambda o: f"Recorded {o['code']} {o['name']}")


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    observation: str,
    name: Annotated[str | None, typer.Option(help="Host, Domain Name or File name")] = None,
    os: OS = None,
    host_type: HostType = None,
    on_host: OnHost = None,
    product: Product = None,
    version: Version = None,
    path: Path = None,
    sha256: Sha256 = None,
    size_bytes: Size = None,
) -> None:
    """Change attributes; earlier values stay in the audit log."""
    st = state(ctx)
    body = _fields(
        name=name,
        os=os,
        host_type=host_type,
        host=on_host,
        product=product,
        version=version,
        path=path,
        sha256=sha256,
        size_bytes=size_bytes,
    )
    if not body:
        fail("Nothing to change")
    updated = st.api.patch(f"{_base(code)}/{observation}", body)
    emit(st, updated, lambda o: f"Updated {o['code']} {o['name']}")
