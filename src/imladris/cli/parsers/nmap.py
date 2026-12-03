"""Reference parser: nmap XML (`nmap -oX`) to an Import Bundle (ADR 0005).

The server never sees the XML. This runs on the client and writes the bundle the server accepts.
Hosts that are up become Host and IP Address Observations joined by `assigned-to`; open ports
become Service Observations on their Host.
"""

import ipaddress
import re
from datetime import UTC, datetime
from typing import Any
from xml.etree.ElementTree import Element

from defusedxml import DefusedXmlException
from defusedxml.ElementTree import ParseError, fromstring

BUNDLE_VERSION = "1.0"
_PROTOCOLS = {"tcp", "udp"}
_FREE_TEXT = 255


class NmapError(Exception):
    pass


def _utc(epoch: str | None) -> str | None:
    if not epoch or not epoch.isdigit():
        return None
    return datetime.fromtimestamp(int(epoch), UTC).isoformat().replace("+00:00", "Z")


def _slug(value: str) -> str:
    return re.sub(r"[^A-Za-z0-9_.:-]", "-", value)


def _observation(local: str, data: dict[str, Any]) -> dict[str, Any]:
    return {"type": "observation", "id": local, "data": data}


def _host_records(index: int, host: Element) -> list[dict[str, Any]]:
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
            svc["version"] = service.get("version", "")[:_FREE_TEXT]
        records.append(_observation(_slug(f"svc-{index}-{protocol}-{svc['port']}"), svc))
    return records


def convert(xml: bytes) -> dict[str, Any]:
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
    for index, host in enumerate(root.findall("host"), 1):
        status = host.find("status")
        if status is not None and status.get("state") != "up":
            continue
        records.extend(_host_records(index, host))
    return {"bundle_version": BUNDLE_VERSION, "source": "nmap scan", "records": records}
