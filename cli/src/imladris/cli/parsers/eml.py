"""EML parser: one RFC 5322 message to an Import Bundle (ADR 0005, 0029)."""

import hashlib
import re
from collections.abc import Iterator
from dataclasses import dataclass, field
from datetime import UTC
from email import message_from_bytes, policy
from email.message import EmailMessage, Message
from email.utils import parsedate_to_datetime
from html.parser import HTMLParser
from typing import Any
from urllib.parse import urlsplit, urlunsplit

from imladris.cli.parsers import parser_header

BUNDLE_VERSION = "2.0"
SOURCE = "imladris parse eml"
_EXCERPT_MAX = 1000
_NAME_MAX = 255
_ADDRESS_HEADERS = ("From", "Sender", "To", "Cc", "Bcc")
_URL = re.compile(r"""https?://[^\s<>"'`\\^{}|\[\]]+""", re.IGNORECASE)
_URL_TRAILING = ".,;:!?)>'\""
_ADDRESS = re.compile(r"^[^@\s]+@[^@\s]+$")
_ADDRESS_MAX = 254
_DEFAULT_PORTS = {"http": 80, "https": 443}


class EmlError(Exception):
    pass


@dataclass(frozen=True)
class Evidence:
    code: str
    sha256: str


@dataclass
class Parsed:
    bundle: dict[str, Any]
    warnings: list[str]


def _sha8(text: str) -> str:
    return hashlib.sha256(text.encode()).hexdigest()[:8]


def _unescape(text: str) -> str:
    """Raw UTF-8 in headers arrives as surrogate escapes."""
    return text.encode("utf-8", "surrogateescape").decode("utf-8", "replace")


def _collapse(text: str) -> str:
    return " ".join(text.split())


class _Links(HTMLParser):
    def __init__(self) -> None:
        super().__init__(convert_charrefs=True)
        self.found: list[str] = []

    def handle_starttag(self, tag: str, attrs: list[tuple[str, str | None]]) -> None:
        for name, value in attrs:
            if name == "href" and value:
                self.found.append(value.strip())

    def handle_data(self, data: str) -> None:
        self.found.extend(_URL.findall(data))


def canonical_url(raw: str) -> str | None:
    """Scheme and host lower-cased, trailing dot, default port and fragment dropped."""
    try:
        parts = urlsplit(raw.strip())
        port = parts.port
        host = parts.hostname
    except ValueError:
        return None
    scheme = parts.scheme.lower()
    if scheme not in _DEFAULT_PORTS or not host:
        return None
    host = host.lower().rstrip(".")
    if not host:
        return None
    if ":" in host:
        host = f"[{host}]"
    if port is not None and port != _DEFAULT_PORTS[scheme]:
        host = f"{host}:{port}"
    userinfo = parts.netloc.rpartition("@")[0]
    netloc = f"{userinfo}@{host}" if userinfo else host
    return urlunsplit((scheme, netloc, parts.path, parts.query, ""))


def _plain_urls(text: str) -> list[str]:
    return [m.rstrip(_URL_TRAILING) for m in _URL.findall(text)]


def _html_urls(text: str) -> list[str]:
    links = _Links()
    links.feed(text)
    links.close()
    return [u.rstrip(_URL_TRAILING) for u in links.found]


def _body_text(part: EmailMessage) -> str:
    try:
        content = part.get_content()
        return content if isinstance(content, str) else ""
    except (LookupError, ValueError, AssertionError):
        payload = part.get_payload(decode=True)
        return payload.decode("utf-8", "replace") if isinstance(payload, bytes) else ""


def _parts(msg: EmailMessage) -> Iterator[tuple[int, EmailMessage]]:
    """Numbered MIME parts, not entering an attached message/rfc822."""
    number = 0
    stack: list[Message] = [msg]
    while stack:
        part = stack.pop()
        number += 1
        if isinstance(part, EmailMessage):
            yield number, part
        if part is msg or part.get_content_type() != "message/rfc822":
            payload = part.get_payload()
            if isinstance(payload, list):
                stack.extend(p for p in reversed(payload) if isinstance(p, Message))


def _attachment_bytes(part: EmailMessage) -> bytes | None:
    if part.get_content_type() == "message/rfc822":
        inner = part.get_payload()
        if isinstance(inner, list) and inner and isinstance(inner[0], Message):
            return bytes(inner[0].as_bytes(policy=policy.default.clone(utf8=True)))
        return None
    payload = part.get_payload(decode=True)
    return payload if isinstance(payload, bytes) else None


@dataclass
class _Builder:
    evidence: Evidence
    prefix: str
    warnings: list[str] = field(default_factory=list)
    addresses: dict[str, dict[str, Any]] = field(default_factory=dict)
    files: dict[str, dict[str, Any]] = field(default_factory=dict)
    urls: dict[str, dict[str, Any]] = field(default_factory=dict)

    def cite(self, locator: str, excerpt: str = "") -> dict[str, str]:
        return {
            "evidence": self.evidence.code,
            "sha256": self.evidence.sha256,
            "locator": locator,
            "excerpt": excerpt[:_EXCERPT_MAX],
        }

    @staticmethod
    def _add(record: dict[str, Any], citation: dict[str, str]) -> None:
        if citation not in record["citations"]:
            record["citations"].append(citation)

    def address(self, value: str, display_name: str, header: str, raw: str) -> str:
        key = value.lower()
        record = self.addresses.get(key)
        if record is None:
            data: dict[str, Any] = {"kind": "email_address", "value": key}
            if display_name:
                data["display_name"] = display_name
            record = {
                "type": "observation",
                "id": f"{self.prefix}-addr-{_sha8(key)}",
                "data": data,
                "citations": [],
            }
            self.addresses[key] = record
        elif display_name and "display_name" not in record["data"]:
            record["data"]["display_name"] = display_name
        self._add(record, self.cite(f"header:{header}", raw))
        return str(record["id"])

    def file(self, name: str, content: bytes, mime_type: str, locator: str) -> str:
        digest = hashlib.sha256(content).hexdigest()
        record = self.files.get(digest)
        if record is None:
            record = {
                "type": "observation",
                "id": f"{self.prefix}-file-{digest[:8]}",
                "data": {
                    "kind": "file",
                    "name": name[:_NAME_MAX],
                    "sha256": digest,
                    "md5": hashlib.md5(content, usedforsecurity=False).hexdigest(),
                    "size_bytes": len(content),
                    "mime_type": mime_type,
                },
                "citations": [],
            }
            self.files[digest] = record
        self._add(record, self.cite(locator))
        return str(record["id"])

    def url(self, canonical: str, locator: str) -> None:
        record = self.urls.get(canonical)
        if record is None:
            record = {
                "type": "observation",
                "id": f"{self.prefix}-url-{_sha8(canonical)}",
                "data": {"kind": "url", "value": canonical},
                "citations": [],
            }
            self.urls[canonical] = record
        self._add(record, self.cite(locator))


def _header_addresses(
    builder: _Builder, msg: EmailMessage, header: str
) -> list[tuple[str, str, str]]:
    found: list[tuple[str, str, str]] = []
    for value in msg.get_all(header, []):
        raw = _collapse(str(value))
        mailboxes = getattr(value, "addresses", None)
        if mailboxes is None:
            builder.warnings.append(f"header {header}: could not read addresses from {raw!r}")
            continue
        for mailbox in mailboxes:
            spec = _unescape(mailbox.addr_spec)
            if not _ADDRESS.match(spec) or len(spec) > _ADDRESS_MAX:
                builder.warnings.append(f"header {header}: skipped invalid address {raw!r}")
                continue
            found.append((spec, _unescape(mailbox.display_name), raw))
    return found


def _date(msg: EmailMessage, warnings: list[str]) -> tuple[str | None, str]:
    raw = msg.get_all("Date", [])
    if not raw:
        return None, ""
    text = _collapse(str(raw[0]))
    try:
        moment = parsedate_to_datetime(text)
    except (TypeError, ValueError, IndexError):
        warnings.append(f"header Date: unparseable {text!r}; left out")
        return None, text
    if moment.tzinfo is None:
        warnings.append(f"header Date: {text!r} has no known zone; taken as UTC")
        moment = moment.replace(tzinfo=UTC)
    return moment.isoformat(), text


def _message_id(msg: EmailMessage, warnings: list[str]) -> tuple[str | None, str]:
    values = [_collapse(str(v)) for v in msg.get_all("Message-ID", [])]
    if not values:
        return None, ""
    if len(values) > 1:
        warnings.append(f"{len(values)} Message-ID headers; using the first")
    stripped = values[0].strip().strip("<>").strip()
    return (stripped or None), values[0]


def parse(data: bytes, evidence: Evidence, *, name: str = "message.eml") -> Parsed:
    try:
        msg = message_from_bytes(data, policy=policy.default)
    except Exception as exc:
        raise EmlError(f"{name} is not a readable RFC 5322 message: {exc}") from exc
    if not isinstance(msg, EmailMessage):
        raise EmlError(f"{name} is not a readable RFC 5322 message")
    warnings: list[str] = []
    message_id, raw_id = _message_id(msg, warnings)
    if message_id is None:
        warnings.append("no Message-ID; the message is keyed by its From, To, Date and Subject")

    prefix = f"eml-{evidence.sha256[:8]}"
    builder = _Builder(evidence, prefix, warnings)
    refs: dict[str, list[str]] = {}
    for header in _ADDRESS_HEADERS:
        ids: list[str] = []
        for address, display, raw in _header_addresses(builder, msg, header):
            local = builder.address(address, display, header, raw)
            if local not in ids:
                ids.append(local)
        refs[header] = ids
    if message_id is None and not refs["From"]:
        raise EmlError(f"{name} has no Message-ID and no From address; it is not an email message")
    for single in ("From", "Sender"):
        if len(refs[single]) > 1:
            warnings.append(f"{len(refs[single])} addresses in {single}; using the first")

    attachments: list[str] = []
    bodies: list[tuple[str, list[str]]] = []
    for number, part in _parts(msg):
        if part.is_multipart() and part.get_content_type() != "message/rfc822":
            continue
        filename = part.get_filename()
        kind = part.get_content_type()
        if part.get_content_disposition() == "attachment" or filename:
            content = _attachment_bytes(part)
            label = filename or f"part-{number}"
            if content is None:
                warnings.append(f"attachment {label}: no readable content; skipped")
                continue
            local = builder.file(label, content, kind, f"attachment:{number}:{label}")
            if local not in attachments:
                attachments.append(local)
        elif kind in ("text/plain", "text/html"):
            text = _body_text(part)
            found = _plain_urls(text) if kind == "text/plain" else _html_urls(text)
            bodies.append((f"body:{kind}", found))
    for locator, found in bodies:
        for raw in found:
            if (canonical := canonical_url(raw)) is not None:
                builder.url(canonical, locator)

    when, raw_date = _date(msg, warnings)
    subject_values = msg.get_all("Subject", [])
    subject = _collapse(str(subject_values[0])) if subject_values else ""
    received = [_collapse(str(v)) for v in msg.get_all("Received", [])]
    mdata: dict[str, Any] = {"kind": "email_message"}
    if message_id:
        mdata["message_id"] = message_id
    if subject:
        mdata["subject"] = subject
    if when:
        mdata["date"] = when
    if refs["From"]:
        mdata["from"] = refs["From"][0]
    if refs["Sender"]:
        mdata["sender"] = refs["Sender"][0]
    for header, key in (("To", "to"), ("Cc", "cc"), ("Bcc", "bcc")):
        if refs[header]:
            mdata[key] = refs[header]
    if attachments:
        mdata["attachments"] = attachments
    if received:
        mdata["received_lines"] = received

    anchor = message_id or "|".join(
        [",".join(sorted(refs["From"] + refs["To"])), when or "", subject]
    )
    message_local = f"{prefix}-msg-{_sha8(anchor)}"
    cites = [builder.cite("header:Message-ID", raw_id)] if raw_id else []
    cites += [builder.cite("header:From", _collapse(str(v))) for v in msg.get_all("From", [])]
    cites += [
        builder.cite(f"header:{header}", text)
        for header, text in (("Subject", subject), ("Date", raw_date))
        if text
    ]
    message = {"type": "observation", "id": message_local, "data": mdata, "citations": cites}

    relationships = [
        {
            "type": "relationship",
            "id": f"{prefix}-rel-{_sha8(canonical)}",
            "relationship_type": "contains",
            "source": message_local,
            "target": record["id"],
            "citations": record["citations"],
        }
        for canonical, record in builder.urls.items()
    ]
    bundle = {
        "bundle_version": BUNDLE_VERSION,
        "source": SOURCE,
        "parser": parser_header("eml"),
        "records": [
            *builder.addresses.values(),
            *builder.files.values(),
            *builder.urls.values(),
            message,
            *relationships,
        ],
    }
    return Parsed(bundle, warnings)
