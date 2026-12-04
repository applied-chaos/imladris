import enum

from pydantic import BaseModel


class HitKind(enum.StrEnum):
    OBSERVATION = "observation"
    RELATIONSHIP = "relationship"
    EVENT = "event"
    FINDING = "finding"
    VERDICT = "verdict"
    EVIDENCE = "evidence"
    IMPORT = "import"


class SearchHit(BaseModel):
    kind: HitKind
    code: str
    title: str | None
    path: str


class SearchResults(BaseModel):
    hits: list[SearchHit]
