from enum import StrEnum
from typing import Annotated, Any

import typer

from imladris.cli.client import fail
from imladris.cli.options import (
    CategoryName,
    Excerpt,
    Locator,
    NoCategory,
    SavedOption,
    Stance,
    StanceOption,
    TagColour,
    TagNames,
    apply_tags,
    category_change,
    citation_body,
    cite_record,
    incident_path,
    parse_confidence,
    resolve_filter,
    withdraw_citation,
)
from imladris.cli.output import emit, state, table, utc

app = typer.Typer(
    name="observations",
    help="Observations: Hosts, IP Addresses, Domain Names, Networks, Services, Files and Software",
    no_args_is_help=True,
)


class Kind(StrEnum):
    HOST = "host"
    IP = "ip"
    DOMAIN = "domain"
    NETWORK = "network"
    SERVICE = "service"
    FILE = "file"
    USER_ACCOUNT = "user-account"
    IDENTITY = "identity"
    THREAT_ACTOR = "threat-actor"
    EXPOSURE = "exposure"
    SOFTWARE = "software"
    MUTEX = "mutex"
    X509_CERTIFICATE = "x509-certificate"
    REGISTRY_KEY = "registry-key"
    URL = "url"
    NETWORK_TRAFFIC = "network-traffic"
    EMAIL_ADDRESS = "email-address"
    EMAIL_MESSAGE = "email-message"
    PROCESS = "process"


class ApiKind(StrEnum):
    HOST = "host"
    IP_ADDRESS = "ip_address"
    DOMAIN_NAME = "domain_name"
    NETWORK = "network"
    SERVICE = "service"
    FILE = "file"
    USER_ACCOUNT = "user_account"
    IDENTITY = "identity"
    THREAT_ACTOR = "threat_actor"
    EXPOSURE = "exposure"
    SOFTWARE = "software"
    MUTEX = "mutex"
    X509_CERTIFICATE = "x509_certificate"
    REGISTRY_KEY = "registry_key"
    URL = "url"
    NETWORK_TRAFFIC = "network_traffic"
    EMAIL_ADDRESS = "email_address"
    EMAIL_MESSAGE = "email_message"
    PROCESS = "process"


_API_KIND = {
    Kind.HOST: "host",
    Kind.IP: "ip_address",
    Kind.DOMAIN: "domain_name",
    Kind.NETWORK: "network",
    Kind.SERVICE: "service",
    Kind.FILE: "file",
    Kind.USER_ACCOUNT: "user_account",
    Kind.IDENTITY: "identity",
    Kind.THREAT_ACTOR: "threat_actor",
    Kind.EXPOSURE: "exposure",
    Kind.SOFTWARE: "software",
    Kind.MUTEX: "mutex",
    Kind.X509_CERTIFICATE: "x509_certificate",
    Kind.REGISTRY_KEY: "registry_key",
    Kind.URL: "url",
    Kind.NETWORK_TRAFFIC: "network_traffic",
    Kind.EMAIL_ADDRESS: "email_address",
    Kind.EMAIL_MESSAGE: "email_message",
    Kind.PROCESS: "process",
}
_VALUE_FIELD = {
    Kind.HOST: "name",
    Kind.IP: "address",
    Kind.DOMAIN: "name",
    Kind.NETWORK: "cidr",
    Kind.FILE: "name",
    Kind.USER_ACCOUNT: "login",
    Kind.IDENTITY: "name",
    Kind.THREAT_ACTOR: "name",
    Kind.EXPOSURE: "target",
    Kind.SOFTWARE: "name",
    Kind.MUTEX: "name",
    Kind.X509_CERTIFICATE: "sha256",
    Kind.REGISTRY_KEY: "key",
    Kind.URL: "value",
    Kind.NETWORK_TRAFFIC: "dst",
    Kind.EMAIL_ADDRESS: "value",
    Kind.EMAIL_MESSAGE: "message_id",
    Kind.PROCESS: "command_line",
}

Vendor = Annotated[str | None, typer.Option(help="Software: vendor")]
Cpe = Annotated[str | None, typer.Option(help="Software: CPE 2.3 formatted string")]
Swid = Annotated[str | None, typer.Option(help="Software: SWID tag")]
Languages = Annotated[
    list[str] | None, typer.Option("--language", help="Software: programming language; repeatable")
]
OS = Annotated[str | None, typer.Option("--os", help="Host: operating system")]
HostType = Annotated[str | None, typer.Option(help="Host: physical, virtual, container or cloud")]
OnHost = Annotated[
    str | None,
    typer.Option("--host", help="Service, File, Mutex, Registry Key or Process: code of its Host"),
]
Product = Annotated[str | None, typer.Option(help="Service: product")]
ProductVersion = Annotated[
    str | None, typer.Option("--product-version", help="Service or Software: version")
]
RecordVersion = Annotated[
    int, typer.Option("--version", help="Version of the record you read (see `show`)")
]
Path = Annotated[str | None, typer.Option("--path", help="File: path")]
Sha256 = Annotated[str | None, typer.Option(help="File: SHA-256")]
Size = Annotated[int | None, typer.Option(help="File: size in bytes")]
AccountType = Annotated[
    str | None, typer.Option(help="User Account: STIX account-type, e.g. windows-domain")
]
IdentityClass = Annotated[
    str | None, typer.Option(help="Identity: individual, group, system, organization, ...")
]
ActorTypes = Annotated[
    list[str] | None, typer.Option("--threat-actor-type", help="Threat Actor: type; repeatable")
]
ValueName = Annotated[
    str | None, typer.Option(help="Registry Key: value name (empty is the key itself)")
]
ValueData = Annotated[str | None, typer.Option(help="Registry Key: value data")]
DataType = Annotated[str | None, typer.Option(help="Registry Key: REG_SZ, REG_DWORD, ...")]
Src = Annotated[
    str | None, typer.Option("--src", help="Network Traffic: IP Address or Domain Name code")
]
Protocols = Annotated[
    list[str] | None,
    typer.Option(
        "--protocol", help="Network Traffic: lower-case, outermost first, e.g. ipv4; repeatable"
    ),
]
Start = Annotated[str | None, typer.Option(help="Network Traffic: start, ISO 8601 with offset")]
End = Annotated[str | None, typer.Option(help="Network Traffic: end, ISO 8601 with offset")]
SrcPort = Annotated[int | None, typer.Option(help="Network Traffic: source port")]
DstPort = Annotated[int | None, typer.Option(help="Network Traffic: destination port")]
BytesOut = Annotated[int | None, typer.Option(help="Network Traffic: bytes source to destination")]
BytesIn = Annotated[int | None, typer.Option(help="Network Traffic: bytes destination to source")]
Packets = Annotated[int | None, typer.Option(help="Network Traffic: packet count")]
DisplayName = Annotated[str | None, typer.Option(help="Email Address: display name")]
Subject = Annotated[str | None, typer.Option(help="Email Message: subject")]
MessageDate = Annotated[
    str | None, typer.Option("--date", help="Email Message: Date header as ISO 8601 with offset")
]
Sender = Annotated[str | None, typer.Option("--from", help="Email Message: From Email Address")]
SenderHeader = Annotated[
    str | None, typer.Option("--sender", help="Email Message: Sender Email Address")
]
To = Annotated[list[str] | None, typer.Option("--to", help="Email Message: To; repeatable")]
Cc = Annotated[list[str] | None, typer.Option("--cc", help="Email Message: Cc; repeatable")]
Bcc = Annotated[list[str] | None, typer.Option("--bcc", help="Email Message: Bcc; repeatable")]
Attachment = Annotated[
    list[str] | None, typer.Option("--attachment", help="Email Message: attached File; repeatable")
]
ReceivedLine = Annotated[
    list[str] | None,
    typer.Option("--received-line", help="Email Message: a Received header value; repeatable"),
]
Image = Annotated[str | None, typer.Option(help="Process: code of its image File")]
RunAs = Annotated[
    str | None, typer.Option("--user", help="Process: code of the User Account it ran as")
]
Parent = Annotated[str | None, typer.Option(help="Process: code of its parent Process")]
Pid = Annotated[int | None, typer.Option(help="Process: PID (recycled, so add --created-time)")]
ProcessGuid = Annotated[str | None, typer.Option(help="Process: GUID, e.g. Sysmon ProcessGuid")]
CreatedTime = Annotated[str | None, typer.Option(help="Process: start time with an offset")]
Cwd = Annotated[str | None, typer.Option(help="Process: working directory")]
IntegrityLevel = Annotated[
    str | None, typer.Option(help="Process: untrusted, low, medium, high or system")
]
Cve = Annotated[str | None, typer.Option("--cve", help="Exposure: CVE id in Reference Data")]
Weakness = Annotated[str | None, typer.Option(help="Exposure: a weakness in your own words")]
ExposureStatus = Annotated[
    str | None,
    typer.Option("--status", help="Exposure: suspected, confirmed, exploited, remediated"),
]
ExposureConfidence = Annotated[
    int | None,
    typer.Option(
        "--confidence",
        parser=parse_confidence,
        metavar="TEXT",
        help="Exposure: none, low, med, high or 0-100",
    ),
]


def _fields(**options: Any) -> dict[str, Any]:
    return {k: v for k, v in options.items() if v is not None}


def _render_list(items: list[dict[str, Any]]) -> str:
    rows = [
        (o["code"], o["kind"], o["name"], o["relationships"], o["created_by"], o["review_state"])
        for o in items
    ]
    return table(rows, ["CODE", "KIND", "NAME", "RELATIONSHIPS", "RECORDED BY", "REVIEW STATE"])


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
    if "version" in o:
        lines.append(("Version", str(o["version"])))
    lines += [(k, str(v)) for k, v in o["attributes"].items() if v not in (None, "")]
    lines += [("Recorded", f"{utc(o['created_at'])} by {o['created_by']}")]
    lines += [("Review State", o["review_state"])]
    if o.get("category"):
        lines.append(
            ("Category", o["category"] + (" (retired)" if o.get("category_retired") else ""))
        )
    if o.get("tags"):
        lines.append(("Tags", ", ".join(t["name"] for t in o["tags"])))
    text = "\n".join(f"{k:<14}{v}" for k, v in lines)
    rows = _relationship_rows(o["outgoing"], "outgoing") + _relationship_rows(
        o["incoming"], "incoming"
    )
    if rows:
        text += "\n\n" + table(
            rows,
            ["CODE", "DIRECTION", "TYPE", "OTHER RECORD", "TIME RANGE", "CONFIDENCE", "CITATIONS"],
        )
    cites = o.get("citations") or []
    if cites:
        text += "\n\n" + table(
            [
                (c["id"], c.get("version", "-"), c["evidence"], c["stance"], c["locator"] or "-")
                for c in cites
            ],
            ["CITATION", "VERSION", "EVIDENCE", "STANCE", "LOCATOR"],
        )
    return text


def _base(code: str) -> str:
    return incident_path(code, "observations")


@app.command("list")
def list_(
    ctx: typer.Context,
    code: str,
    kind: Annotated[ApiKind | None, typer.Option()] = None,
    q: Annotated[str | None, typer.Option(help="Match code, name or key")] = None,
    filter_: Annotated[
        str | None,
        typer.Option(
            "--filter",
            help="field:value terms (kind, state, author, import, tlp, pap, created, updated, "
            "cited, attr, ip, verdict, related, on, seen, merged, cve, cvss, kev), "
            "e.g. 'kind:host -state:rejected \"web 01\"'",
        ),
    ] = None,
    limit: Annotated[int | None, typer.Option(min=1, help="Page size")] = None,
    offset: Annotated[int | None, typer.Option(min=0, help="Rows to skip")] = None,
    saved: SavedOption = None,
) -> None:
    """List an Incident's Observations in the order they were recorded."""
    st = state(ctx)
    filter_ = resolve_filter(st, code, "observations", filter_, saved)
    raw = {"kind": kind, "q": q, "filter": filter_, "limit": limit, "offset": offset}
    params = {k: v for k, v in raw.items() if v is not None and v != ""}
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
            help=(
                "Name, address, CIDR range or port/protocol (e.g. 445/tcp); a File's name, "
                "a Mutex name, a certificate's SHA-256 fingerprint, a registry key path, a URL, "
                "an email address, a message's Message-ID, a Network Traffic destination code "
                "or a Process command line"
            )
        ),
    ],
    os: OS = None,
    host_type: HostType = None,
    on_host: OnHost = None,
    product: Product = None,
    product_version: ProductVersion = None,
    path: Path = None,
    sha256: Sha256 = None,
    size_bytes: Size = None,
    account_type: AccountType = None,
    identity_class: IdentityClass = None,
    threat_actor_types: ActorTypes = None,
    vendor: Vendor = None,
    cpe: Cpe = None,
    swid: Swid = None,
    languages: Languages = None,
    cve: Cve = None,
    weakness: Weakness = None,
    exposure_status: ExposureStatus = None,
    value_name: ValueName = None,
    value_data: ValueData = None,
    data_type: DataType = None,
    src: Src = None,
    protocols: Protocols = None,
    start: Start = None,
    end: End = None,
    src_port: SrcPort = None,
    dst_port: DstPort = None,
    bytes_out: BytesOut = None,
    bytes_in: BytesIn = None,
    packets: Packets = None,
    display_name: DisplayName = None,
    subject: Subject = None,
    message_date: MessageDate = None,
    from_: Sender = None,
    sender: SenderHeader = None,
    to: To = None,
    cc: Cc = None,
    bcc: Bcc = None,
    attachments: Attachment = None,
    received_lines: ReceivedLine = None,
    image: Image = None,
    run_as: RunAs = None,
    parent: Parent = None,
    pid: Pid = None,
    process_guid: ProcessGuid = None,
    created_time: CreatedTime = None,
    cwd: Cwd = None,
    integrity_level: IntegrityLevel = None,
    confidence: ExposureConfidence = None,
    category: CategoryName = None,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Record an Observation. Natural keys are unique within the Incident.

    VALUE is the login of a User Account, the name of an Identity, Threat Actor or Software, or the
    code of the Host or Service an Exposure affects."""
    st = state(ctx)
    if kind is Kind.USER_ACCOUNT and not account_type:
        fail("A User Account needs --account-type, for example windows-domain")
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
        product_version=product_version,
        path=path,
        sha256=sha256,
        size_bytes=size_bytes,
        account_type=account_type,
        identity_class=identity_class,
        threat_actor_types=threat_actor_types,
        vendor=vendor,
        cpe=cpe,
        swid=swid,
        languages=languages,
        vulnerability=cve,
        weakness=weakness,
        status=exposure_status,
        value_name=value_name,
        value_data=value_data,
        data_type=data_type,
        src=src,
        protocols=protocols,
        start=start,
        end=end,
        src_port=src_port,
        dst_port=dst_port,
        bytes_out=bytes_out,
        bytes_in=bytes_in,
        packets=packets,
        display_name=display_name,
        subject=subject,
        date=message_date,
        **{"from": from_},
        sender=sender,
        to=to,
        cc=cc,
        bcc=bcc,
        attachments=attachments,
        received_lines=received_lines,
        image=image,
        user=run_as,
        parent=parent,
        pid=pid,
        process_guid=process_guid,
        created_time=created_time,
        cwd=cwd,
        integrity_level=integrity_level,
        confidence=confidence,
    )
    created = st.api.post(_base(code), {**body, **category_change(category, False)})
    apply_tags(st, f"{_base(code)}/{created['code']}", tag, tag_colour)
    emit(st, created, lambda o: f"Recorded {o['code']} {o['name']}")


@app.command()
def edit(
    ctx: typer.Context,
    code: str,
    observation: str,
    version: RecordVersion,
    name: Annotated[
        str | None, typer.Option(help="Host, Domain Name, File or Software name")
    ] = None,
    os: OS = None,
    host_type: HostType = None,
    on_host: OnHost = None,
    product: Product = None,
    product_version: ProductVersion = None,
    path: Path = None,
    sha256: Sha256 = None,
    size_bytes: Size = None,
    login: Annotated[str | None, typer.Option(help="User Account: login")] = None,
    account_type: AccountType = None,
    identity_class: IdentityClass = None,
    threat_actor_types: ActorTypes = None,
    target: Annotated[str | None, typer.Option(help="Exposure: Host or Service code")] = None,
    vendor: Vendor = None,
    cpe: Cpe = None,
    swid: Swid = None,
    languages: Languages = None,
    dst: Annotated[str | None, typer.Option(help="Network Traffic: destination code")] = None,
    cve: Cve = None,
    weakness: Weakness = None,
    exposure_status: ExposureStatus = None,
    value_name: ValueName = None,
    value_data: ValueData = None,
    data_type: DataType = None,
    src: Src = None,
    protocols: Protocols = None,
    start: Start = None,
    end: End = None,
    src_port: SrcPort = None,
    dst_port: DstPort = None,
    bytes_out: BytesOut = None,
    bytes_in: BytesIn = None,
    packets: Packets = None,
    display_name: DisplayName = None,
    subject: Subject = None,
    message_date: MessageDate = None,
    from_: Sender = None,
    sender: SenderHeader = None,
    to: To = None,
    cc: Cc = None,
    bcc: Bcc = None,
    attachments: Attachment = None,
    received_lines: ReceivedLine = None,
    image: Image = None,
    run_as: RunAs = None,
    parent: Parent = None,
    pid: Pid = None,
    process_guid: ProcessGuid = None,
    created_time: CreatedTime = None,
    cwd: Cwd = None,
    integrity_level: IntegrityLevel = None,
    confidence: ExposureConfidence = None,
    category: CategoryName = None,
    no_category: NoCategory = False,
    tag: TagNames = None,
    tag_colour: TagColour = None,
) -> None:
    """Change attributes; earlier values stay in the audit log."""
    st = state(ctx)
    body = _fields(
        name=name,
        os=os,
        host_type=host_type,
        host=on_host,
        product=product,
        product_version=product_version,
        path=path,
        sha256=sha256,
        size_bytes=size_bytes,
        login=login,
        account_type=account_type,
        identity_class=identity_class,
        threat_actor_types=threat_actor_types,
        target=target,
        vendor=vendor,
        cpe=cpe,
        swid=swid,
        languages=languages,
        dst=dst,
        vulnerability=cve,
        weakness=weakness,
        status=exposure_status,
        value_name=value_name,
        value_data=value_data,
        data_type=data_type,
        src=src,
        protocols=protocols,
        start=start,
        end=end,
        src_port=src_port,
        dst_port=dst_port,
        bytes_out=bytes_out,
        bytes_in=bytes_in,
        packets=packets,
        display_name=display_name,
        subject=subject,
        date=message_date,
        **{"from": from_},
        sender=sender,
        to=to,
        cc=cc,
        bcc=bcc,
        attachments=attachments,
        received_lines=received_lines,
        image=image,
        user=run_as,
        parent=parent,
        pid=pid,
        process_guid=process_guid,
        created_time=created_time,
        cwd=cwd,
        integrity_level=integrity_level,
        confidence=confidence,
    )
    body = {**body, **category_change(category, no_category)}
    if not body and not tag:
        fail("Nothing to change")
    updated = (
        st.api.patch(f"{_base(code)}/{observation}", {**body, "version": version})
        if body
        else st.api.get(f"{_base(code)}/{observation}")
    )
    apply_tags(st, f"{_base(code)}/{observation}", tag, tag_colour)
    emit(st, updated, lambda o: f"Updated {o['code']} {o['name']}")


@app.command()
def cite(
    ctx: typer.Context,
    code: str,
    observation: str,
    evidence: str,
    stance: StanceOption = Stance.SUPPORTS,
    locator: Locator = "",
    excerpt: Excerpt = "",
) -> None:
    """Cite Evidence for an Observation itself, such as the Evidence behind an Exposure."""
    cite_record(
        state(ctx),
        f"{_base(code)}/{observation}/citations",
        observation,
        "evidence",
        evidence,
        stance,
        locator,
        excerpt,
    )


@app.command()
def uncite(
    ctx: typer.Context,
    code: str,
    observation: str,
    citation_id: str,
    version: Annotated[int, typer.Option("--version", help="Citation version (see `show`)")],
) -> None:
    """Withdraw a Citation added in error; it stays in the history."""
    withdraw_citation(
        state(ctx),
        f"{_base(code)}/{observation}/citations/{citation_id}",
        citation_id,
        version=version,
    )


def _render_history(h: dict[str, Any]) -> str:
    lines = []
    for e in h["entries"]:
        lines.append(
            f"#{e['id']}  {e['occurred_at']}  {e['author']}  {e['action']}  {e['subject']}"
        )
        lines += [
            f"    {c['field']}: {c['before'] or '-'} -> {c['after'] or '-'}" for c in e["changes"]
        ]
    lines.append(f"{len(h['entries'])} of {h['total']} entries")
    if h["next_cursor"] is not None:
        lines.append(f"More: --cursor {h['next_cursor']}")
    return "\n".join(lines)


@app.command()
def history(
    ctx: typer.Context,
    code: str,
    observation: str,
    limit: Annotated[int | None, typer.Option(help="Entries per page (1-200)")] = None,
    cursor: Annotated[int | None, typer.Option(help="`next_cursor` of the last page")] = None,
) -> None:
    """Show every change to an Observation and what touched it, newest first."""
    st = state(ctx)
    params = {k: v for k, v in {"limit": limit, "cursor": cursor}.items() if v is not None}
    emit(st, st.api.get(f"{_base(code)}/{observation}/history", params=params), _render_history)


def _render_preview(p: dict[str, Any]) -> str:
    s, a = p["survivor"], p["absorbed"]

    def label(o: dict[str, Any]) -> str:
        version = f" (version {o['version']})" if "version" in o else ""
        return f"{o['code']} {o['name']}{version}"

    head = f"{label(a)} would be absorbed by {label(s)}"
    fields = table(
        [(f["field"], f["survivor"] or "-", f["absorbed"] or "-", f["state"]) for f in p["fields"]],
        ["FIELD", s["code"], a["code"], "STATE"],
    )
    moves = ", ".join(f"{m['count']} {m['label']}" for m in p["moves"])
    text = f"{head}\n\n{fields}\n\nMoves to {s['code']}: {moves}"
    for m in p["moves"]:
        for c in m.get("collisions", []):
            text += (
                f"\n{c['absorbed']} already exists on the survivor as {c['survivor']}; it merges"
            )
    for claim in p.get("proposed", []):
        text += f"\nStill proposed: {claim['code']} by {claim['author']}"
    return text


def _keep(values: list[str] | None) -> dict[str, str]:
    out: dict[str, str] = {}
    for value in values or []:
        field, _, choice = value.partition("=")
        if choice not in ("survivor", "absorbed", "both"):
            fail("--keep is FIELD=survivor, FIELD=absorbed or FIELD=both")
        out[field] = choice
    return out


@app.command()
def merge(
    ctx: typer.Context,
    code: str,
    observation: Annotated[str, typer.Argument(help="Code of the duplicate that is absorbed")],
    into: Annotated[str, typer.Option(help="Code of the Observation that survives")],
    version: Annotated[
        int | None, typer.Option(help="Version of the duplicate you read (see --preview)")
    ] = None,
    into_version: Annotated[
        int | None, typer.Option(help="Version of the survivor you read (see --preview)")
    ] = None,
    preview: Annotated[bool, typer.Option(help="Compare only; record nothing")] = False,
    keep: Annotated[
        list[str] | None,
        typer.Option(help="FIELD=survivor|absorbed|both for each conflict; repeatable"),
    ] = None,
    cite: Annotated[
        list[str] | None,
        typer.Option(help="Evidence code for the duplicate-of claim; repeatable, at least one"),
    ] = None,
    locator: Annotated[str, typer.Option(help="Line range, offset or record id")] = "",
    excerpt: Annotated[str, typer.Option(help="Quoted text from the Evidence")] = "",
) -> None:
    """Merge a duplicate into another Observation. Reversible with `unmerge`."""
    st = state(ctx)
    if preview:
        data = st.api.get(f"{_base(code)}/{observation}/merge-preview", params={"into": into})
        emit(st, data, _render_preview)
        return
    if not cite:
        fail("A Merge needs at least one --cite Evidence code")
    if version is None or into_version is None:
        fail("A Merge needs --version and --into-version, the versions shown by --preview")
    body = {
        "into": into,
        "version": version,
        "into_version": into_version,
        "resolutions": _keep(keep),
        "citations": [
            citation_body("evidence", ev, Stance.SUPPORTS, locator, excerpt) for ev in cite
        ],
    }
    done = st.api.post(f"{_base(code)}/{observation}/merge", body)
    emit(
        st,
        done,
        lambda m: (
            f"Merged {m['absorbed']} into {m['survivor']['code']}; "
            f"recorded {m['duplicate_of']['code']} duplicate-of (merge {m['id']})"
        ),
    )


@app.command()
def merges(ctx: typer.Context, code: str, observation: str) -> None:
    """List the Merges an Observation took part in."""
    st = state(ctx)
    items = st.api.get(f"{_base(code)}/{observation}/merges")
    emit(
        st,
        items,
        lambda rows: table(
            [
                (
                    m["id"],
                    m["absorbed"],
                    m["survivor"],
                    m["duplicate_of"],
                    f"{m['merged_by']} {utc(m['merged_at'])}",
                    "reversed" if m["reversed"] else "active",
                )
                for m in rows
            ],
            ["ID", "ABSORBED", "SURVIVOR", "DUPLICATE-OF", "MERGED", "STATE"],
        ),
    )


@app.command()
def unmerge(ctx: typer.Context, code: str, merge_id: str) -> None:
    """Reverse a Merge: restore the absorbed Observation and everything that moved."""
    st = state(ctx)
    done = st.api.post(f"/incidents/{code}/merges/{merge_id}/reverse", {})
    emit(st, done, lambda m: f"Reversed: {m['absorbed']} is separate from {m['survivor']} again")
