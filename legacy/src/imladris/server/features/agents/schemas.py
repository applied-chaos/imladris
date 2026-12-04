import uuid
from datetime import datetime
from typing import Annotated

from pydantic import AwareDatetime, BaseModel, Field, StringConstraints

from imladris.server.auth import TokenScope

AgentName = Annotated[str, StringConstraints(pattern=r"^agent:[a-z0-9][a-z0-9._-]{0,62}$")]


class TokenIssue(BaseModel):
    agent: AgentName = Field(description="Agent identity, e.g. agent:triage-bot")
    expires_at: AwareDatetime = Field(description="Required; at most 90 days ahead")
    scopes: list[TokenScope] = Field(
        default=[TokenScope.READ, TokenScope.PROPOSE],
        description="`read` is always included; `propose` lets the Agent add claims",
    )
    incidents: list[str] = Field(
        default=[],
        description="Further Incident codes the token may act in; the issuer must lead each",
    )


class TokenOut(BaseModel):
    id: uuid.UUID
    agent: str
    issued_by: str
    issued_at: datetime
    scopes: list[TokenScope]
    expires_at: datetime
    expired: bool
    last_used_at: datetime | None
    incidents: list[str]


class TokenIssued(TokenOut):
    token: str = Field(description="The bearer token. Shown once; only its hash is kept")
