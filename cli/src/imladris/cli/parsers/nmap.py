"""Reference parser: nmap XML (`nmap -oX`) to an Import Bundle (ADR 0005).

The server never sees the XML. This runs on the client and writes the bundle the server accepts.
Hosts that are up become Host and IP Address Observations joined by `assigned-to`; open ports
become Service Observations on their Host. A `-sV` service CPE becomes a Software Observation
(ADR 0028) that the Service names and that is `installed-on` the Host.
"""

import hashlib
import ipaddress
import re
from dataclasses import dataclass
from datetime import UTC, datetime
from typing import Any
from urllib.parse import unquote
from xml.etree.ElementTree import Element

from defusedxml import DefusedXmlException
from defusedxml.ElementTree import ParseError, fromstring

BUNDLE_VERSION = "1.0"
_PROTOCOLS = {"tcp", "udp"}
_FREE_TEXT = 255


class NmapError(Exception):
    pass


@dataclass(frozen=True)
class Evidence:
    code: str
    sha256: str


_CPE_URI = "cpe:/"
_CPE_FIELDS = ("vendor", "product", "version", "update", "edition", "language")
_CPE_PACKED = ("edition", "sw_edition", "target_sw", "target_hw", "other")
_CPE_SAFE = re.compile(r"[A-Za-z0-9_.-]")


def _cpe_component(raw: str) -> str:
    if raw == "":
        return "*"
    if raw == "-":
        return "-"
    out: list[str] = []
    for piece in re.split(r"(%01|%02)", raw):
        if piece == "%01":
            out.append("?")
        elif piece == "%02":
            out.append("*")
        else:
            out.extend(c if _CPE_SAFE.fullmatch(c) else f"\\{c}" for c in unquote(piece))
    return "".join(out)


def cpe_to_2_3(uri: str) -> dict[str, str] | None:
    """The CPE 2.3 string and name parts for an application `cpe:/a:` URI, else None."""
    if not uri.lower().startswith(_CPE_URI + "a:"):
        return None
    parts = uri[len(_CPE_URI) :].split(":")[1:]
    fields = dict(zip(_CPE_FIELDS, parts, strict=False))
    if not fields.get("vendor") or not fields.get("product"):
        return None
    edition = fields.get("edition", "")
    packed = edition.split("~")[1:] if edition.startswith("~") else []
    extra = dict(zip(_CPE_PACKED, packed, strict=False)) if packed else {"edition": edition}
    components = [
        _cpe_component(fields["vendor"]),
        _cpe_component(fields["product"]),
        _cpe_component(fields.get("version", "")),
        _cpe_component(fields.get("update", "")),
        _cpe_component(extra.get("edition", "")),
        _cpe_component(fields.get("language", "")),
        *(_cpe_component(extra.get(k, "")) for k in _CPE_PACKED[1:]),
    ]
    return {
        "cpe": "cpe:2.3:a:" + ":".join(components),
        "vendor": unquote(fields["vendor"]),
        "product": unquote(fields["product"]),
        "version": unquote(fields.get("version", "")),
    }


def _utc(epoch: str | None) -> str | None:
    if not epoch or not epoch.isdigit():
        return None
    return datetime.fromtimestamp(int(epoch), UTC).isoformat().replace("+00:00", "Z")


def _slug(value: str) -> str:
    return re.sub(r"[^A-Za-z0-9_.:-]", "-", value)


def _observation(local: str, data: dict[str, Any]) -> dict[str, Any]:
    return {"type": "observation", "id": local, "data": data}


def _citations(evidence: Evidence | None, locator: str) -> list[dict[str, str]]:
    if evidence is None:
        return []
    return [{"evidence": evidence.code, "sha256": evidence.sha256, "locator": locator}]


def _software(
    host_id: str, address: str, service: Element | None, evidence: Evidence | None
) -> tuple[list[dict[str, Any]], str | None]:
    """Software and `installed-on` records for a service's CPEs, and the first Software id."""
    if service is None:
        return [], None
    records: list[dict[str, Any]] = []
    first: str | None = None
    locator = f"host {address} service CPE"
    for node in service.findall("cpe"):
        parsed = cpe_to_2_3((node.text or "").strip())
        if parsed is None:
            continue
        local = f"sw-{hashlib.sha256(parsed['cpe'].encode()).hexdigest()[:8]}"
        data: dict[str, Any] = {
            "kind": "software",
            "name": (service.get("product") or parsed["product"])[:_FREE_TEXT],
            "vendor": parsed["vendor"][:_FREE_TEXT],
            "cpe": parsed["cpe"],
        }
        if parsed["version"]:
            data["product_version"] = parsed["version"][:_FREE_TEXT]
        records.append(_observation(local, data))
        records.append(
            {
                "type": "relationship",
                "id": f"installed-{local}-{host_id}",
                "relationship_type": "installed-on",
                "source": local,
                "target": host_id,
            }
            | ({"citations": cites} if (cites := _citations(evidence, locator)) else {})
        )
        first = first or local
    return records, first


def _host_records(
    index: int, host: Element, evidence: Evidence | None, seen: set[str]
) -> list[dict[str, Any]]:
    addresses = [
        a.get("addr", "")
        for a in host.findall("address")
        if a.get("addrtype") in ("ipv4", "ipv6") and a.get("addr")
    ]
    if not addresses:
        return []
    names = [h.get("name", "") for h in host.findall("hostnames/hostname") if h.get("name")]
    host_id = f"host-{index}"
    data: dict[str, Any] = {"kind": "host", "name": (names or addresses)[0]}
    match = host.find("os/osmatch")
    if match is not None and match.get("name"):
        data["os"] = match.get("name", "")[:_FREE_TEXT]
    for field, attr in (("first_seen", "starttime"), ("last_seen", "endtime")):
        stamp = _utc(host.get(attr))
        if stamp:
            data[field] = stamp
    records = [_observation(host_id, data)]
    for n, address in enumerate(addresses, 1):
        ip_id = f"ip-{index}-{n}"
        try:
            ipaddress.ip_address(address)
        except ValueError:
            continue
        records.append(_observation(ip_id, {"kind": "ip_address", "address": address}))
        records.append(
            {
                "type": "relationship",
                "id": f"assigned-{index}-{n}",
                "relationship_type": "assigned-to",
                "source": ip_id,
                "target": host_id,
            }
        )
    for port in host.findall("ports/port"):
        state = port.find("state")
        protocol = port.get("protocol", "")
        if state is None or state.get("state") != "open" or protocol not in _PROTOCOLS:
            continue
        service = port.find("service")
        svc: dict[str, Any] = {
            "kind": "service",
            "protocol": protocol,
            "port": int(port.get("portid", "0")),
            "host": host_id,
        }
        if service is not None:
            svc["product"] = service.get("product", "")[:_FREE_TEXT]
            svc["product_version"] = service.get("version", "")[:_FREE_TEXT]
        installs, software_id = _software(host_id, addresses[0], service, evidence)
        if software_id:
            svc["software"] = software_id
        for record in installs:
            if record["id"] not in seen:
                seen.add(record["id"])
                records.append(record)
        records.append(_observation(_slug(f"svc-{index}-{protocol}-{svc['port']}"), svc))
    return records


def convert(xml: bytes, *, evidence: Evidence | None = None) -> dict[str, Any]:
    """An Import Bundle for the scan; raises NmapError when the file is not nmap XML."""
    try:
        root = fromstring(xml)
    except ParseError as exc:
        raise NmapError(f"Not valid XML: {exc}") from exc
    except DefusedXmlException as exc:
        raise NmapError(f"Refused: {exc}") from exc
    if root.tag != "nmaprun":
        raise NmapError("Not an nmap XML report (expected <nmaprun>)")
    records: list[dict[str, Any]] = []
    seen: set[str] = set()
    for index, host in enumerate(root.findall("host"), 1):
        status = host.find("status")
        if status is not None and status.get("state") != "up":
            continue
        records.extend(_host_records(index, host, evidence, seen))
    return {"bundle_version": BUNDLE_VERSION, "source": "nmap scan", "records": records}
