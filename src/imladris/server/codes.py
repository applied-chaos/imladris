import uuid

import sqlalchemy as sa
from sqlalchemy.orm import Session

_GLOBAL = uuid.UUID(int=0)


def next_code(
    session: Session, prefix: str, *, incident_id: uuid.UUID | None = None, width: int = 3
) -> str:
    """Allocate the next stable record code, e.g. INC-0001 or EV-014 (never reused)."""
    value = session.execute(
        sa.text(
            "INSERT INTO code_counter (scope, prefix, value) VALUES (:scope, :prefix, 1) "
            "ON CONFLICT (scope, prefix) DO UPDATE SET value = code_counter.value + 1 "
            "RETURNING value"
        ),
        {"scope": incident_id or _GLOBAL, "prefix": prefix},
    ).scalar_one()
    return f"{prefix}-{value:0{width}d}"
