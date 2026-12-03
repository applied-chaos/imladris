"""Load an offline STIX 2.1 bundle (MITRE ATT&CK, or a CVE bundle) into Reference Data."""

import re
from typing import Any, NamedTuple

import sqlalchemy as sa
from pydantic import BaseModel, ConfigDict, Field, ValidationError
from sqlalchemy.orm import Session

from imladris.server.codes import next_code
from imladris.server.features.reference_data.models import (
    CODE_PREFIX,
    LinkType,
    ReferenceItem,
    ReferenceRelation,
    ReferenceSync,
    RefKind,
)

_TYPES = {
    "attack-pattern": RefKind.ATTACK_PATTERN,
    "intrusion-set": RefKind.INTRUSION_SET,
    "threat-actor": RefKind.THREAT_ACTOR,
    "vulnerability": RefKind.VULNERABILITY,
}
_ATTACK_ID = re.compile(r"^T\d{4}(\.\d{3})?$")
_CVE_ID = re.compile(r"^CVE-\d{4}-\d{4,}$")


class BundleError(ValueError):
    pass


class _ExternalRef(BaseModel):
    model_config = ConfigDict(extra="ignore")

    source_name: str = ""
    external_id: str = ""
    url: str = ""
    description: str = ""


class _Phase(BaseModel):
    model_config = ConfigDict(extra="ignore")

    kill_chain_name: str = ""
    phase_name: str = ""


class _Object(BaseModel):
    model_config = ConfigDict(extra="ignore", populate_by_name=True)

    type: str
    id: str
    name: str = ""
    description: str = ""
    aliases: list[str] = []
    primary_motivation: str = ""
    threat_actor_types: list[str] = []
    revoked: bool = False
    deprecated: bool = Field(default=False, alias="x_mitre_deprecated")
    platforms: list[str] = Field(default=[], alias="x_mitre_platforms")
    kill_chain_phases: list[_Phase] = []
    external_references: list[_ExternalRef] = []
    relationship_type: str = ""
    source_ref: str = ""
    target_ref: str = ""


def _external_id(obj: _Object, *sources: str) -> str | None:
    for ref in obj.external_references:
        if ref.source_name in sources and ref.external_id:
            return ref.external_id
    return None


class _Values(NamedTuple):
    natural_key: str
    external_id: str | None
    attributes: dict[str, Any]


def _values(obj: _Object, kind: RefKind) -> _Values | None:
    refs = [
        {
            "source": r.source_name,
            "external_id": r.external_id,
            "url": r.url,
            "description": r.description,
        }
        for r in obj.external_references
    ]
    match kind:
        case RefKind.ATTACK_PATTERN:
            ext = _external_id(obj, "mitre-attack", "mitre-mobile-attack", "mitre-ics-attack")
            if ext is None or not _ATTACK_ID.match(ext):
                return None
            tactics = [p.phase_name for p in obj.kill_chain_phases]
            return _Values(
                ext,
                ext,
                {"tactics": tactics, "platforms": obj.platforms, "external_references": refs},
            )
        case RefKind.VULNERABILITY:
            ext = (_external_id(obj, "cve") or obj.name).upper()
            if not _CVE_ID.match(ext):
                return None
            return _Values(ext, ext, {"external_references": refs})
        case RefKind.INTRUSION_SET:
            if not obj.name:
                return None
            return _Values(
                obj.name.lower(),
                _external_id(obj, "mitre-attack"),
                {
                    "aliases": [a for a in obj.aliases if a != obj.name],
                    "motivation": obj.primary_motivation,
                    "external_references": refs,
                },
            )
        case RefKind.THREAT_ACTOR:
            if not obj.name:
                return None
            return _Values(
                obj.name.lower(),
                None,
                {
                    "aliases": [a for a in obj.aliases if a != obj.name],
                    "motivation": obj.primary_motivation,
                    "threat_actor_types": obj.threat_actor_types,
                    "external_references": refs,
                },
            )


def _parse(bundle: object) -> list[_Object]:
    if not isinstance(bundle, dict) or bundle.get("type") != "bundle":
        raise BundleError("Not a STIX 2.1 bundle (expected type: bundle)")
    objects = bundle.get("objects")
    if not isinstance(objects, list):
        raise BundleError("The bundle has no objects")
    parsed: list[_Object] = []
    for raw in objects:
        try:
            parsed.append(_Object.model_validate(raw))
        except ValidationError:
            continue
    return parsed


def load_bundle(session: Session, bundle: object, origin: str) -> tuple[dict[str, int], int]:
    """Upsert every usable object; safe to run again with the same or a newer bundle.

    Returns counts of items created or changed by kind and the number of objects skipped.
    The caller must have set the Author and commits.
    """
    objects = _parse(bundle)
    by_stix: dict[str, ReferenceItem] = {}
    counts = {k.value: 0 for k in RefKind}
    counts["relations"] = 0
    skipped = 0

    for obj in objects:
        kind = _TYPES.get(obj.type)
        if kind is None or obj.revoked or obj.deprecated:
            continue
        values = _values(obj, kind)
        if values is None:
            skipped += 1
            continue
        key, ext, attrs = values
        item = session.scalar(
            sa.select(ReferenceItem).where(
                ReferenceItem.kind == kind,
                ReferenceItem.deleted_at.is_(None),
                sa.or_(ReferenceItem.stix_id == obj.id, ReferenceItem.natural_key == key),
            )
        )
        name = obj.name or key
        if item is None:
            prefix, width = CODE_PREFIX[kind]
            item = ReferenceItem(
                kind=kind,
                code=next_code(session, prefix, width=width),
                natural_key=key,
                external_id=ext,
                stix_id=obj.id,
                name=name,
                description=obj.description,
                attributes=attrs,
            )
            session.add(item)
            counts[kind.value] += 1
        else:
            before = (item.name, item.description, item.attributes, item.stix_id)
            item.name, item.description, item.stix_id = name, obj.description, obj.id
            item.attributes = {**item.attributes, **attrs}
            if before != (item.name, item.description, item.attributes, item.stix_id):
                counts[kind.value] += 1
        by_stix[obj.id] = item
    session.flush()

    for obj in objects:
        if obj.type != "relationship" or obj.relationship_type not in {"uses", "attributed-to"}:
            continue
        source, target = by_stix.get(obj.source_ref), by_stix.get(obj.target_ref)
        if source is None or target is None:
            continue
        pair = (source.kind, target.kind)
        ltype = LinkType(obj.relationship_type)
        allowed = {
            LinkType.USES: {
                (RefKind.INTRUSION_SET, RefKind.ATTACK_PATTERN),
                (RefKind.THREAT_ACTOR, RefKind.ATTACK_PATTERN),
            },
            LinkType.ATTRIBUTED_TO: {(RefKind.THREAT_ACTOR, RefKind.INTRUSION_SET)},
        }
        if pair not in allowed[ltype]:
            continue
        exists = session.scalar(
            sa.select(ReferenceRelation.id).where(
                ReferenceRelation.type == ltype,
                ReferenceRelation.source_id == source.id,
                ReferenceRelation.target_id == target.id,
                ReferenceRelation.deleted_at.is_(None),
            )
        )
        if exists is None:
            session.add(ReferenceRelation(type=ltype, source_id=source.id, target_id=target.id))
            counts["relations"] += 1

    session.add(ReferenceSync(source=origin, counts=counts))
    session.flush()
    return counts, skipped
