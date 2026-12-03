import uuid
from typing import Any

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.events.models import EventLink
from imladris.server.features.observations.merge import PARTICIPANTS, Participant
from imladris.server.features.observations.models import Observation


def _links(session: Session, observation: Observation) -> list[EventLink]:
    return list(
        session.scalars(
            sa.select(EventLink)
            .where(EventLink.observation_id == observation.id, EventLink.deleted_at.is_(None))
            .order_by(EventLink.created_at, EventLink.id)
        )
    )


def _already_linked(session: Session, link: EventLink, survivor: Observation) -> bool:
    return (
        session.scalar(
            sa.select(sa.func.count())
            .select_from(EventLink)
            .where(
                EventLink.event_id == link.event_id,
                EventLink.observation_id == survivor.id,
                EventLink.deleted_at.is_(None),
            )
        )
        or 0
    ) > 0


def _count(session: Session, absorbed: Observation, survivor: Observation) -> int:
    return len({link.event_id for link in _links(session, absorbed)})


def _move(session: Session, absorbed: Observation, survivor: Observation) -> Any:
    moved: list[str] = []
    dropped: list[str] = []
    for link in _links(session, absorbed):
        if _already_linked(session, link, survivor):
            link.soft_delete()
            dropped.append(str(link.id))
        else:
            link.observation_id = survivor.id
            moved.append(str(link.id))
        session.flush()
    return {"moved": moved, "dropped": dropped}


def _restore(session: Session, absorbed: Observation, stored: Any) -> None:
    for lid in stored["moved"]:
        session.get_one(EventLink, uuid.UUID(lid)).observation_id = absorbed.id
    for lid in stored["dropped"]:
        link = session.get_one(EventLink, uuid.UUID(lid))
        link.deleted_at = None
        link.deleted_by = None


PARTICIPANTS.append(Participant("events", "Events", None, _count, _move, _restore))
