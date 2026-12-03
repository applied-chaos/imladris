import uuid
from datetime import datetime
from typing import Annotated

from pydantic import BaseModel, Field, StringConstraints

from imladris.server.features.citations.models import Stance

EvidenceRef = Annotated[str, StringConstraints(pattern=r"^EV-\d+$")]


class CitationIn(BaseModel):
    evidence: EvidenceRef = Field(description="Code of the Evidence in this Incident")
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
