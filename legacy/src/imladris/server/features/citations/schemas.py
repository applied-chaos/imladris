import uuid
from datetime import datetime
from typing import Annotated

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.features.citations.models import Stance

EvidenceRef = Annotated[str, StringConstraints(pattern=r"^EV-\d+$")]
Sha256 = Annotated[str, StringConstraints(pattern=r"^[0-9a-f]{64}$")]


class CitationIn(BaseModel):
    evidence: EvidenceRef = Field(description="Code of the Evidence in this Incident")
    sha256: Sha256 | None = Field(
        default=None,
        description="SHA-256 of the Evidence bytes. When given, the Evidence is found by hash "
        "and the code only breaks a tie; no match refuses the Citation.",
    )
    stance: Stance = Stance.SUPPORTS
    locator: str = Field(default="", max_length=500, description="Line range, offset or record id")
    excerpt: str = Field(default="", max_length=5000)


class CitationOut(BaseModel):
    id: uuid.UUID
    evidence: str
    evidence_title: str
    stance: Stance
    locator: str
    excerpt: str
    cited_by: str
    cited_at: datetime
    restricted: bool = Field(
        default=False,
        description="Restricted Evidence the caller is not named on; details are blank",
    )
