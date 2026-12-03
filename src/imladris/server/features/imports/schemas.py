from datetime import datetime
from typing import Annotated

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.auth import PrincipalKind
from imladris.server.features.imports.models import Outcome, RecordType
from imladris.server.features.review.models import ReviewState

ImportCode = Annotated[str, StringConstraints(pattern=r"^IM-\d+$")]


class ReviewCounts(BaseModel):
    proposed: int
    accepted: int
    rejected: int


class TypeCount(BaseModel):
    type: RecordType
    records: int = Field(description="Records this Import created or matched")
    created: int
    matched: int
    review: ReviewCounts | None = Field(
        description="Review State of the created records; null for Observations, which are not "
        "claims"
    )


class WarningGroup(BaseModel):
    message: str
    count: int
    type: RecordType


class Duplicate(BaseModel):
    code: str = Field(description="The Observation this Import created")
    of: str = Field(description="The existing Observation it likely duplicates")
    value: str


class ImportSummary(BaseModel):
    code: str
    source: str
    bundle_version: str
    sha256: str = Field(description="Of the bundle bytes as received")
    author: str
    author_kind: PrincipalKind
    author_issuer: str | None = Field(
        description="For an Agent author, the human who issued its latest token"
    )
    received_at: datetime
    review_state: ReviewState = Field(
        description="`proposed` while any claim this Import created awaits review"
    )
    records: int
    created: int
    matched: int
    warnings: int
    rolled_back_at: datetime | None
    rolled_back_by: str | None


class ImportDetail(ImportSummary):
    counts: list[TypeCount]
    validation_warnings: list[WarningGroup]
    duplicates: list[Duplicate] = Field(
        description="Likely duplicates of existing Observations; open Merge to resolve"
    )


class ImportResult(BaseModel):
    batch: ImportDetail
    already_imported: bool = Field(
        description="True when this exact bundle is already loaded; nothing was changed"
    )


class ImportRecordOut(BaseModel):
    code: str
    type: RecordType
    record: str
    outcome: Outcome
    warnings: list[str]
    review_state: ReviewState | None = Field(description="Null for Observations")
    tombstoned: bool = Field(description="Rolled back and not restored")


class ImportRecordsOut(BaseModel):
    total: int
    items: list[ImportRecordOut]


class Dependent(BaseModel):
    claim: str
    kind: str
    author: str
    author_kind: PrincipalKind
    cites: str
    effect: str


class RollbackPreview(BaseModel):
    code: str
    counts: dict[RecordType, int]
    total: int
    dependents: list[Dependent]


class RollbackIn(BaseModel):
    confirm: str = Field(description="The Import code, typed to confirm")


class AcceptSkipped(BaseModel):
    code: str
    reason: str


class AcceptResult(BaseModel):
    accepted: list[str]
    skipped: list[AcceptSkipped]


class SourceImport(BaseModel):
    code: str
    author: str
    author_kind: PrincipalKind
    review_state: ReviewState
