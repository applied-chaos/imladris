"""Parser: Windows EVTX and Sysmon logs to an Import Bundle (ADR 0005).

The server never sees the log. This runs on the client and writes the bundle the server accepts.
Each selected record becomes an Event citing the uploaded `.evtx` (locator `EventRecordID=N`),
with the Hosts, User Accounts, IP Addresses, Domain Names and Files it names as Observations
joined by Relationships. Only a curated set of Event IDs is read unless more are asked for.
"""

import hashlib
import io
import ipaddress
import re
from collections.abc import Callable, Iterable
from dataclasses import dataclass, field
from datetime import UTC, datetime
from typing import Any

from defusedxml import DefusedXmlException
from defusedxml.ElementTree import ParseError, fromstring
from evtx import PyEvtxParser

BUNDLE_VERSION = "2.0"
SOURCE = "Windows event log"
SYSMON = "Microsoft-Windows-Sysmon"
_FREE_TEXT = 255
_PATH = 1000
_DESCRIPTION = 2000
_NS = "{http://schemas.microsoft.com/win/2004/08/events/event}"
_DOMAIN_LABEL = re.compile(r"^(?!-)[a-z0-9_-]{1,63}(?<!-)$")
_SHA256 = re.compile(r"SHA256=([0-9A-Fa-f]{64})")
_IMPHASH = re.compile(r"IMPHASH=([0-9A-Fa-f]{32})")
_SID = re.compile(r"^S-1-\d+(-\d+)+$", re.IGNORECASE)


class EvtxError(Exception):
    pass


@dataclass(frozen=True)
class Entry:
    """The parts of one log record the mappers read."""

    event_id: int
    provider: str
    system_time: str
    record_id: int
    computer: str
    data: dict[str, str]

    @property
    def sysmon(self) -> bool:
        return self.provider == SYSMON


@dataclass
class Parsed:
    bundle: dict[str, Any]
    warnings: list[str] = field(default_factory=list)
    scanned: int = 0


def _local(tag: str) -> str:
    return tag.rsplit("}", 1)[-1]


def _entry(xml: str) -> Entry:
    root = fromstring(xml)
    system = root.find(f"{_NS}System")
    if system is None:
        raise ValueError("no System element")

    def text(name: str) -> str:
        node = system.find(f"{_NS}{name}")
        return (node.text or "").strip() if node is not None else ""

    provider = system.find(f"{_NS}Provider")
    stamp = system.find(f"{_NS}TimeCreated")
    data: dict[str, str] = {}
    section = root.find(f"{_NS}EventData")
    if section is not None:
        for node in section.findall(f"{_NS}Data"):
            if node.get("Name"):
                data[node.get("Name", "")] = (node.text or "").strip()
    user_data = root.find(f"{_NS}UserData")
    if user_data is not None:
        for child in user_data:
            for node in child:
                data[_local(node.tag)] = (node.text or "").strip()
    return Entry(
        event_id=int(text("EventID")),
        provider=provider.get("Name", "") if provider is not None else "",
        system_time=stamp.get("SystemTime", "") if stamp is not None else "",
        record_id=int(text("EventRecordID")),
        computer=text("Computer"),
        data=data,
    )


def _utc(system_time: str) -> str:
    moment = datetime.fromisoformat(system_time).astimezone(UTC)
    return moment.isoformat().replace("+00:00", "Z")


def _clip(value: str, limit: int) -> str:
    return value[:limit]


def _present(value: str | None) -> str:
    return "" if value in (None, "-") else value or ""


class Builder:
    """Collects de-duplicated records with stable bundle ids."""

    def __init__(self) -> None:
        self.observations: dict[str, dict[str, Any]] = {}
        self.relationships: dict[str, dict[str, Any]] = {}
        self.events: list[dict[str, Any]] = []

    def _id(self, prefix: str, key: str) -> str:
        return f"{prefix}-{hashlib.sha1(key.encode(), usedforsecurity=False).hexdigest()[:12]}"

    def _observation(self, prefix: str, key: str, data: dict[str, Any]) -> str:
        local = self._id(prefix, key)
        self.observations.setdefault(local, {"type": "observation", "id": local, "data": data})
        return local

    def host(self, name: str) -> str:
        return self._observation(
            "host", name.lower(), {"kind": "host", "name": _clip(name, _FREE_TEXT)}
        )

    def user(
        self, domain: str, name: str, account_type: str = "windows", sid: str | None = None
    ) -> str | None:
        name, domain = _present(name), _present(domain)
        if not name:
            return None
        login = f"{domain}\\{name}" if domain else name
        local = self._observation(
            "user",
            f"{account_type}|{login.lower()}",
            {"kind": "user_account", "account_type": account_type, "login": _clip(login, 255)},
        )
        if sid and _SID.match(sid):
            self.observations[local]["data"].setdefault("user_id", sid.upper())
        return local

    def ip(self, address: str) -> str | None:
        try:
            parsed = ipaddress.ip_address(_present(address).split("%")[0])
        except ValueError:
            return None
        return self._observation("ip", str(parsed), {"kind": "ip_address", "address": str(parsed)})

    def domain(self, name: str) -> str | None:
        canonical = _present(name).rstrip(".").lower()
        labels = canonical.split(".")
        if not canonical or len(canonical) > 253:
            return None
        if not all(_DOMAIN_LABEL.match(label) for label in labels):
            return None
        return self._observation("dom", canonical, {"kind": "domain_name", "name": canonical})

    def file(
        self, host: str, path: str, sha256: str | None = None, imphash: str | None = None
    ) -> str | None:
        path = _present(path)
        if not path and not sha256:
            return None
        data: dict[str, Any] = {"kind": "file", "host": host}
        if path:
            data["path"] = _clip(path, _PATH)
            data["name"] = _clip(re.split(r"[\\/]", path)[-1], _FREE_TEXT)
        if sha256:
            data["sha256"] = sha256.lower()
        local = self._observation("file", f"{host}|{sha256 or ''}|{path.lower()}", data)
        if imphash:
            self.observations[local]["data"].setdefault("imphash", imphash.lower())
        return local

    def relate(self, kind: str, source: str | None, target: str | None) -> None:
        if source is None or target is None:
            return
        local = self._id("rel", f"{kind}|{source}|{target}")
        self.relationships.setdefault(
            local,
            {
                "type": "relationship",
                "id": local,
                "relationship_type": kind,
                "source": source,
                "target": target,
            },
        )


@dataclass(frozen=True)
class Mapped:
    kind: str
    description: str
    observations: list[str | None]


Mapper = Callable[[Builder, Entry, str], Mapped]


def _account(entry: Entry, prefix: str) -> str:
    domain, name = (
        _present(entry.data.get(f"{prefix}DomainName")),
        _present(entry.data.get(f"{prefix}UserName")),
    )
    return f"{domain}\\{name}" if domain and name else name or "unknown account"


def _logon(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    user = b.user(
        d.get("TargetDomainName", ""),
        d.get("TargetUserName", ""),
        sid=d.get("TargetUserSid"),
    )
    ip = b.ip(d.get("IpAddress", ""))
    origin = _present(d.get("IpAddress")) or _present(d.get("WorkstationName")) or "the console"
    b.relate("logged-on-to", user, host)
    b.relate("authenticated-as", ip, user)
    description = (
        f"Logon of {_account(e, 'Target')} (type {d.get('LogonType', '?')}) "
        f"on {e.computer} from {origin}"
    )
    return Mapped("authentication", description, [host, user, ip])


def _failed_logon(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    user = b.user(d.get("TargetDomainName", ""), d.get("TargetUserName", ""))
    ip = b.ip(d.get("IpAddress", ""))
    origin = _present(d.get("IpAddress")) or _present(d.get("WorkstationName")) or "the console"
    description = (
        f"Failed logon for {_account(e, 'Target')} (type {d.get('LogonType', '?')}) "
        f"on {e.computer} from {origin}, status {d.get('Status', '?')}"
    )
    return Mapped("authentication", description, [host, user, ip])


def _privileges(b: Builder, e: Entry, host: str) -> Mapped:
    user = b.user(e.data.get("SubjectDomainName", ""), e.data.get("SubjectUserName", ""))
    description = f"Special privileges assigned to {_account(e, 'Subject')} on {e.computer}"
    return Mapped("authentication", description, [host, user])


def _process_4688(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    user = b.user(d.get("SubjectDomainName", ""), d.get("SubjectUserName", ""))
    image = b.file(host, d.get("NewProcessName", ""))
    b.relate("found-on", image, host)
    command = _present(d.get("CommandLine"))
    description = f"Process {_present(d.get('NewProcessName'))} started by {_account(e, 'Subject')}"
    if command:
        description += f": {command}"
    return Mapped("execution", description, [host, user, image])


def _account_created(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    created = b.user(
        d.get("TargetDomainName", ""), d.get("TargetUserName", ""), sid=d.get("TargetSid")
    )
    actor = b.user(d.get("SubjectDomainName", ""), d.get("SubjectUserName", ""))
    description = f"User account {_account(e, 'Target')} created by {_account(e, 'Subject')}"
    return Mapped("other", description, [host, created, actor])


def _group_member_added(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    member_name = _present(d.get("MemberName")) or _present(d.get("MemberSid"))
    member = b.user("", member_name, sid=d.get("MemberSid"))
    group = b.user(d.get("TargetDomainName", ""), d.get("TargetUserName", ""), "windows_group")
    actor = b.user(d.get("SubjectDomainName", ""), d.get("SubjectUserName", ""))
    b.relate("member-of", member, group)
    description = (
        f"{member_name or 'unknown member'} added to group {_account(e, 'Target')} "
        f"by {_account(e, 'Subject')}"
    )
    return Mapped("other", description, [host, member, group, actor])


def _service_installed(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    image = b.file(host, _present(d.get("ImagePath")).strip('"'))
    b.relate("found-on", image, host)
    description = (
        f"Service {d.get('ServiceName', '?')} installed on {e.computer} "
        f"with image {_present(d.get('ImagePath'))}"
    )
    return Mapped("execution", description, [host, image])


def _log_cleared(b: Builder, e: Entry, host: str) -> Mapped:
    user = b.user(e.data.get("SubjectDomainName", ""), e.data.get("SubjectUserName", ""))
    description = f"Audit log cleared on {e.computer} by {_account(e, 'Subject')}"
    return Mapped("other", description, [host, user])


def _sysmon_image(b: Builder, e: Entry, host: str, path_field: str = "Image") -> str | None:
    hashes = e.data.get("Hashes", "")
    match, imp = _SHA256.search(hashes), _IMPHASH.search(hashes)
    # Sysmon writes an all-zero IMPHASH for files that are not PE images.
    imphash = imp.group(1) if imp and imp.group(1).strip("0") else None
    image = b.file(host, e.data.get(path_field, ""), match.group(1) if match else None, imphash)
    b.relate("found-on", image, host)
    return image


def _sysmon_process(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    image = _sysmon_image(b, e, host)
    user = b.user("", d.get("User", ""))
    description = f"Process {d.get('Image', '?')} started: {d.get('CommandLine', '')}".rstrip(": ")
    if _present(d.get("ParentImage")):
        description += f" (parent {d['ParentImage']})"
    return Mapped("execution", description, [host, image, user])


def _sysmon_connection(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    image = _sysmon_image(b, e, host)
    destination = b.ip(d.get("DestinationIp", ""))
    b.relate("communicates-with", host, destination)
    description = (
        f"{d.get('Image', '?')} opened a {d.get('Protocol', '?')} connection from "
        f"{d.get('SourceIp', '?')}:{d.get('SourcePort', '?')} to "
        f"{d.get('DestinationIp', '?')}:{d.get('DestinationPort', '?')}"
    )
    return Mapped("network", description, [host, image, destination])


def _sysmon_file_created(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    image = _sysmon_image(b, e, host)
    created = b.file(host, d.get("TargetFilename", ""))
    b.relate("found-on", created, host)
    description = f"{d.get('Image', '?')} created file {d.get('TargetFilename', '?')}"
    return Mapped("file", description, [host, image, created])


def _sysmon_registry(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    image = _sysmon_image(b, e, host)
    description = (
        f"{d.get('Image', '?')} set registry value {d.get('TargetObject', '?')} "
        f"to {d.get('Details', '')}"
    ).rstrip()
    return Mapped("other", description, [host, image])


def _sysmon_dns(b: Builder, e: Entry, host: str) -> Mapped:
    d = e.data
    image = _sysmon_image(b, e, host)
    name = b.domain(d.get("QueryName", ""))
    b.relate("communicates-with", host, name)
    answers = [b.ip(part.removeprefix("::ffff:")) for part in d.get("QueryResults", "").split(";")]
    for answer in answers[:10]:
        b.relate("resolves-to", name, answer)
    description = f"{d.get('Image', '?')} queried {d.get('QueryName', '?')}"
    if d.get("QueryResults"):
        description += f": {d['QueryResults']}"
    return Mapped("network", description, [host, image, name, *answers[:10]])


def _other(b: Builder, e: Entry, host: str) -> Mapped:
    fields = "; ".join(f"{k}={v}" for k, v in e.data.items() if _present(v))
    description = f"{e.provider} event {e.event_id} on {e.computer}"
    return Mapped("other", f"{description}: {fields}" if fields else description, [host])


# (is Sysmon, Event ID) to its mapper; these are read by default.
CURATED: dict[tuple[bool, int], Mapper] = {
    (False, 4624): _logon,
    (False, 4625): _failed_logon,
    (False, 4672): _privileges,
    (False, 4688): _process_4688,
    (False, 4720): _account_created,
    (False, 4732): _group_member_added,
    (False, 7045): _service_installed,
    (False, 1102): _log_cleared,
    (True, 1): _sysmon_process,
    (True, 3): _sysmon_connection,
    (True, 11): _sysmon_file_created,
    (True, 13): _sysmon_registry,
    (True, 22): _sysmon_dns,
}


def _records(parser: PyEvtxParser, warnings: list[str]) -> Iterable[str]:
    """Yield each record's XML; a damaged chunk ends the read with a warning, not a failure."""
    iterator = iter(parser.records())
    while True:
        try:
            record = next(iterator)
        except StopIteration:
            return
        except RuntimeError as exc:
            warnings.append(f"Stopped reading at damaged data: {exc}")
            return
        if record is None:
            return
        yield record["data"]


def parse(data: bytes, evidence: str, extra_event_ids: Iterable[int] = ()) -> Parsed:
    """The bundle for a log whose bytes are Evidence `evidence`; raises EvtxError if unreadable."""
    try:
        parser = PyEvtxParser(io.BytesIO(data))
    except (RuntimeError, OSError, ValueError) as exc:
        raise EvtxError(f"Not a readable EVTX file: {exc}") from exc
    extras = set(extra_event_ids)
    sha = hashlib.sha256(data).hexdigest()
    result = Parsed(bundle={})
    builder = Builder()
    unreadable = 0
    for xml in _records(parser, result.warnings):
        result.scanned += 1
        try:
            entry = _entry(xml)
        except (ParseError, DefusedXmlException, ValueError):
            unreadable += 1
            continue
        mapper = CURATED.get((entry.sysmon, entry.event_id))
        if mapper is None and entry.event_id in extras:
            mapper = _other
        if mapper is not None and entry.computer:
            _add_event(builder, entry, mapper, evidence, sha)
    if unreadable:
        result.warnings.append(f"{unreadable} records could not be read and were skipped")
    if result.scanned == 0 and result.warnings:
        raise EvtxError(result.warnings[0])
    result.bundle = {
        "bundle_version": BUNDLE_VERSION,
        "source": SOURCE,
        "records": [
            *builder.observations.values(),
            *builder.relationships.values(),
            *builder.events,
        ],
    }
    return result


def _add_event(builder: Builder, entry: Entry, mapper: Mapper, evidence: str, sha: str) -> None:
    host = builder.host(entry.computer)
    mapped = mapper(builder, entry, host)
    builder.events.append(
        {
            "type": "event",
            "id": f"evt-{sha[:8]}-{entry.record_id}",
            "kind": mapped.kind,
            "description": _clip(mapped.description, _DESCRIPTION),
            "time": _utc(entry.system_time),
            "original_timestamp": entry.system_time,
            "observations": list(dict.fromkeys(o for o in mapped.observations if o)),
            "citations": [
                {
                    "evidence": evidence,
                    "sha256": sha,
                    "locator": f"EventRecordID={entry.record_id}",
                }
            ],
        }
    )


def convert(data: bytes, evidence: str, extra_event_ids: Iterable[int] = ()) -> dict[str, Any]:
    return parse(data, evidence, extra_event_ids).bundle
