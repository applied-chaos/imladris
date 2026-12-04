import enum
import uuid
from datetime import datetime
from typing import Any

import sqlalchemy as sa
from sqlalchemy.dialects.postgresql import JSONB
from sqlalchemy.orm import Mapped, mapped_column

from imladris.server.audit import Record
from imladris.server.db import Base, text_enum, uuid_pk


class RefKind(enum.StrEnum):
    THREAT_ACTOR = "threat_actor"
    INTRUSION_SET = "intrusion_set"
    ATTACK_PATTERN = "attack_pattern"
    VULNERABILITY = "vulnerability"


CODE_PREFIX: dict[RefKind, tuple[str, int]] = {
    RefKind.THREAT_ACTOR: ("REF-TA", 2),
    RefKind.INTRUSION_SET: ("REF-IS", 2),
    RefKind.ATTACK_PATTERN: ("REF-AP", 4),
    RefKind.VULNERABILITY: ("REF-VU", 4),
}


class LinkType(enum.StrEnum):
    USES = "uses"
    ATTRIBUTED_TO = "attributed-to"


class ReferenceItem(Base, Record):
    """A fact that holds in every Incident (ADR 0001), so it has no Incident."""

    __tablename__ = "reference_data"

    id: Mapped[uuid.UUID] = uuid_pk()
    kind: Mapped[RefKind] = mapped_column(text_enum(RefKind))
    code: Mapped[str]
    natural_key: Mapped[str]
    external_id: Mapped[str | None]
    stix_id: Mapped[str | None]
    name: Mapped[str]
    description: Mapped[str] = mapped_column(default="")
    attributes: Mapped[dict[str, Any]] = mapped_column(JSONB, default=dict)


class ReferenceRelation(Base, Record):
    """A shared fact joining two items: an Intrusion Set `uses` an Attack Pattern."""

    __tablename__ = "reference_relation"

    id: Mapped[uuid.UUID] = uuid_pk()
    type: Mapped[LinkType] = mapped_column(text_enum(LinkType))
    source_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("reference_data.id"))
    target_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("reference_data.id"))


class ReferenceSync(Base, Record):
    """One load of an offline bundle, so the UI can say when the data was last synced."""

    __tablename__ = "reference_sync"

    id: Mapped[uuid.UUID] = uuid_pk()
    source: Mapped[str]
    counts: Mapped[dict[str, Any]] = mapped_column(JSONB)


class SourceType(enum.StrEnum):
    OBSERVATION = "observation"
    FINDING = "finding"
    EVENT = "event"


class ReferenceLink(Base, Record):
    """An Incident's claim that something `uses` an Attack Pattern or is `attributed-to` an
    Intrusion Set. The source is polymorphic (Observation, Finding, Event) so it has no FK."""

    __tablename__ = "reference_link"
    __audit_incident_attr__ = "incident_id"

    id: Mapped[uuid.UUID] = uuid_pk()
    incident_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("incident.id"))
    code: Mapped[str]
    type: Mapped[LinkType] = mapped_column(text_enum(LinkType))
    source_type: Mapped[SourceType] = mapped_column(text_enum(SourceType))
    source_id: Mapped[uuid.UUID]
    reference_id: Mapped[uuid.UUID] = mapped_column(sa.ForeignKey("reference_data.id"))
    confidence: Mapped[int | None]
    description: Mapped[str] = mapped_column(default="")


class ProposalAction(enum.StrEnum):
    CREATE = "create"
    EDIT = "edit"


class ProposalState(enum.StrEnum):
    PROPOSED = "proposed"
    ACCEPTED = "accepted"
    REJECTED = "rejected"


class ReferenceProposal(Base, Record):
    """An Analyst's proposed addition or change to Reference Data, held until a Lead or Admin
    reviews it. Reference Data has no Incident, so this cannot use the per-Incident claim review."""

    __tablename__ = "reference_proposal"

    id: Mapped[uuid.UUID] = uuid_pk()
    action: Mapped[ProposalAction] = mapped_column(text_enum(ProposalAction))
    reference_id: Mapped[uuid.UUID | None] = mapped_column(sa.ForeignKey("reference_data.id"))
    payload: Mapped[dict[str, Any]] = mapped_column(JSONB)
    state: Mapped[ProposalState] = mapped_column(text_enum(ProposalState))
    reviewed_by: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("principal.id"), default=None
    )
    reviewed_at: Mapped[datetime | None] = mapped_column(default=None)
    reason: Mapped[str] = mapped_column(default="")
    result_id: Mapped[uuid.UUID | None] = mapped_column(
        sa.ForeignKey("reference_data.id"), default=None
    )
