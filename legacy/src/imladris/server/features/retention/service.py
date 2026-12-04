from datetime import datetime

import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.audit import utcnow
from imladris.server.features.incidents.models import Incident
from imladris.server.features.retention.models import RetentionPeriod, SystemSetting

ALLOWED_YEARS = (1, 2, 3, 5)
FALLBACK_YEARS = 2
DEFAULT_KEY = "default_retention_years"


def default_years(session: Session) -> int:
    value = session.scalar(sa.select(SystemSetting.value).where(SystemSetting.key == DEFAULT_KEY))
    return value if isinstance(value, int) and value in ALLOWED_YEARS else FALLBACK_YEARS


def set_default_years(session: Session, years: int) -> None:
    setting = session.scalar(sa.select(SystemSetting).where(SystemSetting.key == DEFAULT_KEY))
    if setting is None:
        session.add(SystemSetting(key=DEFAULT_KEY, value=years))
    else:
        setting.value = years


def add_years(moment: datetime, years: int) -> datetime:
    try:
        return moment.replace(year=moment.year + years)
    except ValueError:
        return moment.replace(year=moment.year + years, day=28)


def live_retention(session: Session, incident: Incident) -> RetentionPeriod | None:
    return session.scalar(
        sa.select(RetentionPeriod).where(
            RetentionPeriod.incident_id == incident.id, RetentionPeriod.deleted_at.is_(None)
        )
    )


def start_retention(session: Session, incident: Incident, years: int | None) -> RetentionPeriod:
    """Set the Retention Period as the Incident closes; the caller commits."""
    years = default_years(session) if years is None else years
    closed_at = utcnow()
    period = RetentionPeriod(
        incident_id=incident.id,
        years=years,
        closed_at=closed_at,
        expires_at=add_years(closed_at, years),
    )
    session.add(period)
    return period


def clear_retention(session: Session, incident: Incident) -> None:
    """Reopening an Incident ends its Retention Period; closing again sets a new one."""
    period = live_retention(session, incident)
    if period is not None:
        period.soft_delete()
