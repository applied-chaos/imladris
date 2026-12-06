"""Linux log parser: auth.log/secure, journald JSON and RFC 5424 syslog to a bundle (ADR 0005).

The server never sees the log. Each recognised line (sshd logins, sudo, useradd) becomes an
Event citing the source line, with Host, IP Address and User Account Observations. RFC 3164 lines
carry no year or zone, so the caller must supply both; they are recorded in the bundle `parser`.
"""

import ipaddress
import json
import re
from dataclasses import dataclass, field
from datetime import UTC, datetime, timedelta
from typing import Any
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

from imladris.cli.parsers import parser_header
from imladris.cli.parsers.titles import clip_title

BUNDLE_VERSION = "2.1"
_DESCRIPTION_MAX = 2000
_EXCERPT_MAX = 5000
_SOURCE_MAX = 200
_MONTHS = {
    m: n
    for n, m in enumerate(
        ("Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"), 1
    )
}

_RFC3164 = re.compile(
    r"^(?:<\d{1,3}>)?(?P<mon>[A-Z][a-z]{2}) +(?P<day>\d{1,2}) (?P<h>\d\d):(?P<m>\d\d):(?P<s>\d\d)"
    r" (?P<host>\S+) (?P<ident>[^\s:\[]+)(?:\[\d+\])?: ?(?P<msg>.*)$"
)
_RFC3339_LINE = re.compile(
    r"^(?P<ts>\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)?)"
    r" (?P<host>\S+) (?P<ident>[^\s:\[]+)(?:\[\d+\])?: ?(?P<msg>.*)$"
)
_RFC5424 = re.compile(
    r"^<\d{1,3}>1 (?P<ts>\S+) (?P<host>\S+) (?P<ident>\S+) \S+ \S+"
    r" (?:-|(?:\[(?:[^\]\\]|\\.)*\])+)(?: (?P<msg>.*))?$"
)

_SSH_ACCEPTED = re.compile(r"^Accepted (?P<method>\S+) for (?P<user>\S+) from (?P<ip>\S+) port \d+")
_SSH_FAILED = re.compile(
    r"^Failed (?P<method>\S+) for (?P<invalid>invalid user )?(?P<user>\S+)"
    r" from (?P<ip>\S+) port \d+"
)
_SSH_INVALID = re.compile(r"^Invalid user (?P<user>\S*) from (?P<ip>\S+)")
_SUDO = re.compile(r"^\s*(?P<user>\S+) : (?P<fields>.*)$")
_USERADD = re.compile(r"^new user: name=(?P<user>[^,]+), UID=(?P<uid>\d+)")


class LinuxError(Exception):
    pass


@dataclass(frozen=True)
class Evidence:
    code: str
    sha256: str


@dataclass(frozen=True)
class Line:
    number: int
    raw: str
    time: datetime
    original: str
    zone: str
    host: str
    ident: str
    message: str


@dataclass
class _Builder:
    evidence: Evidence | None
    observations: list[dict[str, Any]] = field(default_factory=list)
    events: list[dict[str, Any]] = field(default_factory=list)
    ids: dict[tuple[str, str], str] = field(default_factory=dict)

    def citation(self, line: Line) -> list[dict[str, str]]:
        if self.evidence is None:
            return []
        return [
            {
                "evidence": self.evidence.code,
                "sha256": self.evidence.sha256,
                "locator": f"line {line.number}",
                "excerpt": line.raw[:_EXCERPT_MAX],
            }
        ]

    def observe(self, line: Line, kind: str, key: str, data: dict[str, Any]) -> str:
        known = self.ids.get((kind, key.lower()))
        if known:
            return known
        local = f"{kind}-{sum(1 for k, _ in self.ids if k == kind) + 1}"
        self.ids[(kind, key.lower())] = local
        record: dict[str, Any] = {"type": "observation", "id": local, "data": {"kind": kind} | data}
        if citation := self.citation(line):
            record["citations"] = citation
        self.observations.append(record)
        return local

    def host(self, line: Line) -> str:
        return self.observe(line, "host", line.host, {"name": line.host})

    def account(self, line: Line, login: str) -> str:
        return self.observe(line, "user_account", login, {"account_type": "linux", "login": login})

    def address(self, line: Line, value: str) -> list[str]:
        try:
            ipaddress.ip_address(value)
        except ValueError:
            return []
        return [self.observe(line, "ip_address", value, {"address": value})]

    def event(
        self, line: Line, kind: str, title: str, description: str, observations: list[str]
    ) -> None:
        self.events.append(
            {
                "type": "event",
                "id": f"evt-{line.number}",
                "title": clip_title(title),
                "description": description[:_DESCRIPTION_MAX],
                "time": _iso(line.time),
                "kind": kind,
                "precision": "second",
                "original_timestamp": line.original[:200],
                "source_zone": line.zone,
                "observations": observations,
                "citations": self.citation(line),
            }
        )


def _iso(moment: datetime) -> str:
    return moment.astimezone(UTC).replace(microsecond=0).isoformat().replace("+00:00", "Z")


def _zone(tz: str | None) -> ZoneInfo | None:
    if tz is None:
        return None
    try:
        return ZoneInfo(tz)
    except (ZoneInfoNotFoundError, ValueError) as exc:
        raise LinuxError(
            f"Unknown time zone {tz!r}; use an IANA name such as Europe/London"
        ) from exc


def _zone_label(stamp: str, tz: str | None) -> str:
    if stamp.endswith("Z"):
        return "UTC"
    offset = re.search(r"[+-]\d\d:\d\d$", stamp)
    return offset[0] if offset else tz or "UTC"


def _rfc3339(number: int, text: str, zone: ZoneInfo | None) -> datetime:
    try:
        moment = datetime.fromisoformat(text)
    except ValueError as exc:
        raise LinuxError(f"line {number}: bad timestamp {text!r}") from exc
    if moment.tzinfo is None:
        if zone is None:
            raise LinuxError(f"line {number}: timestamp {text!r} has no offset; pass --tz")
        moment = moment.replace(tzinfo=zone)
    return moment


def _journal_message(value: Any) -> str:
    if isinstance(value, list) and all(isinstance(b, int) and 0 <= b < 256 for b in value):
        return bytes(value).decode("utf-8", "replace")
    return value if isinstance(value, str) else ""


def _journal_line(number: int, raw: str) -> Line | None:
    try:
        entry = json.loads(raw)
    except json.JSONDecodeError:
        return None
    if not isinstance(entry, dict) or "__REALTIME_TIMESTAMP" not in entry:
        return None
    stamp = str(entry["__REALTIME_TIMESTAMP"])
    if not stamp.isdigit():
        raise LinuxError(f"line {number}: bad __REALTIME_TIMESTAMP {stamp!r}")
    moment = datetime.fromtimestamp(0, UTC) + timedelta(microseconds=int(stamp))
    ident = entry.get("SYSLOG_IDENTIFIER") or entry.get("_COMM") or ""
    return Line(
        number,
        raw,
        moment.replace(microsecond=0),
        stamp,
        "UTC",
        str(entry.get("_HOSTNAME", "")),
        str(ident),
        _journal_message(entry.get("MESSAGE")),
    )


def _rfc3164_line(
    number: int, raw: str, match: re.Match[str], year: int | None, zone: ZoneInfo | None, tz: str
) -> Line:
    if year is None or zone is None:
        raise LinuxError(
            f"line {number}: RFC 3164 timestamps carry no year or zone; pass --year and --tz"
        )
    month = _MONTHS.get(match["mon"])
    if month is None:
        raise LinuxError(f"line {number}: unknown month {match['mon']!r}")
    try:
        moment = datetime(
            year,
            month,
            int(match["day"]),
            int(match["h"]),
            int(match["m"]),
            int(match["s"]),
            tzinfo=zone,
        )
    except ValueError as exc:
        raise LinuxError(f"line {number}: {exc} (with --year {year})") from exc
    stamp = f"{match['mon']} {match['day']} {match['h']}:{match['m']}:{match['s']}"
    return Line(number, raw, moment, stamp, tz, match["host"], match["ident"], match["msg"])


def parse_lines(data: bytes, *, year: int | None, tz: str | None) -> tuple[list[Line], list[str]]:
    """Lines with a usable timestamp, and the formats seen."""
    zone = _zone(tz)
    lines: list[Line] = []
    formats: list[str] = []

    def seen(name: str) -> None:
        if name not in formats:
            formats.append(name)

    for number, raw in enumerate(data.decode("utf-8", "replace").splitlines(), 1):
        text = raw.rstrip()
        if not text:
            continue
        if text.startswith("{"):
            if (line := _journal_line(number, text)) is not None:
                seen("journald")
                lines.append(line)
            continue
        if m := _RFC5424.match(text):
            if m["ts"] == "-":
                continue
            seen("rfc5424")
            lines.append(
                Line(
                    number,
                    text,
                    _rfc3339(number, m["ts"], zone),
                    m["ts"],
                    _zone_label(m["ts"], tz),
                    m["host"],
                    m["ident"],
                    m["msg"] or "",
                )
            )
        elif m := _RFC3339_LINE.match(text):
            seen("rfc3339")
            lines.append(
                Line(
                    number,
                    text,
                    _rfc3339(number, m["ts"], zone),
                    m["ts"],
                    _zone_label(m["ts"], tz),
                    m["host"],
                    m["ident"],
                    m["msg"],
                )
            )
        elif m := _RFC3164.match(text):
            seen("rfc3164")
            lines.append(_rfc3164_line(number, text, m, year, zone, tz or ""))
    return lines, formats


def _classify(builder: _Builder, line: Line) -> None:
    host = builder.host(line)
    message = line.message
    if line.ident == "sshd":
        if m := _SSH_ACCEPTED.match(message):
            builder.event(
                line,
                "authentication",
                f"sshd: accepted {m['method']} for {m['user']} from {m['ip']}",
                f"sshd accepted {m['method']} login for {m['user']} from {m['ip']} on {line.host}",
                [host, builder.account(line, m["user"]), *builder.address(line, m["ip"])],
            )
        elif m := _SSH_FAILED.match(message):
            known = [] if m["invalid"] else [builder.account(line, m["user"])]
            who = f"invalid user {m['user']}" if m["invalid"] else m["user"]
            builder.event(
                line,
                "authentication",
                f"sshd: failed {m['method']} for {who} from {m['ip']}",
                f"sshd failed {m['method']} login for {who} from {m['ip']} on {line.host}",
                [host, *known, *builder.address(line, m["ip"])],
            )
        elif m := _SSH_INVALID.match(message):
            builder.event(
                line,
                "authentication",
                f"sshd: invalid user {m['user']} from {m['ip']}",
                f"sshd rejected invalid user {m['user']} from {m['ip']} on {line.host}",
                [host, *builder.address(line, m["ip"])],
            )
    elif line.ident == "sudo" and (m := _SUDO.match(message)):
        fields = dict(part.split("=", 1) for part in m["fields"].split(" ; ") if "=" in part)
        if "COMMAND" in fields:
            target = fields.get("USER", "root")
            builder.event(
                line,
                "execution",
                f"sudo: {m['user']} ran {fields['COMMAND']}",
                f"sudo: {m['user']} ran as {target} on {line.host}: {fields['COMMAND']}",
                [host, builder.account(line, m["user"])],
            )
    elif line.ident == "useradd" and (m := _USERADD.match(message)):
        builder.event(
            line,
            "other",
            f"useradd: created user {m['user']}",
            f"useradd created user {m['user']} (UID {m['uid']}) on {line.host}",
            [host, builder.account(line, m["user"])],
        )


def convert(
    data: bytes,
    *,
    name: str = "log",
    year: int | None = None,
    tz: str | None = None,
    evidence: Evidence | None = None,
) -> dict[str, Any]:
    """An Import Bundle for the log; raises LinuxError when nothing in it is recognised."""
    lines, formats = parse_lines(data, year=year, tz=tz)
    if not lines:
        raise LinuxError("No journald JSON, RFC 5424, RFC 3339 or RFC 3164 lines found")
    builder = _Builder(evidence)
    for line in lines:
        if line.host:
            _classify(builder, line)
    if not builder.events:
        raise LinuxError("No sshd logins, sudo commands or useradd events found")
    tail = f" ({', '.join(formats)})"
    source = f"Linux log {name[: _SOURCE_MAX - len('Linux log ') - len(tail)]}{tail}"
    options = {"year": year, "tz": tz} if "rfc3164" in formats else None
    return {
        "bundle_version": BUNDLE_VERSION,
        "source": source,
        "parser": parser_header("linux", options=options),
        "records": [*builder.observations, *builder.events],
    }
