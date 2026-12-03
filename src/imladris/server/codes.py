import re
import uuid
from typing import NewType

import sqlalchemy as sa
from sqlalchemy.orm import Session

_GLOBAL = uuid.UUID(int=0)
CODE_PATTERN = r"^[A-Z]{2,3}-\d+$"
RecordCode = NewType("RecordCode", str)
_CODE = re.compile(CODE_PATTERN)


def as_record_code(value: str) -> RecordCode | None:
    """The value as a RecordCode if it has the shape of one (HO-003, EVT-014), else None."""
    return RecordCode(value) if _CODE.match(value) else None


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
