import enum

from imladris.server.auth import Principal, PrincipalKind


class ReviewState(enum.StrEnum):
    PROPOSED = "proposed"
    ACCEPTED = "accepted"
    REJECTED = "rejected"


def initial_review_state(author: Principal) -> ReviewState:
    """ADR 0003: a claim by an agent starts proposed; a human's starts accepted."""
    return ReviewState.PROPOSED if author.kind == PrincipalKind.AGENT else ReviewState.ACCEPTED
