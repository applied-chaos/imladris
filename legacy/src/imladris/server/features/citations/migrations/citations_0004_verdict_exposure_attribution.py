"""Verdicts, Observations (Exposures) and Reference Data links can cite Evidence."""

from imladris.server.migration_checks import set_in_check

revision = "citations_0004"
down_revision = "citations_0003"
branch_labels = None
depends_on = None


def upgrade() -> None:
    set_in_check(
        "citation",
        "claim_type",
        [
            "relationship",
            "finding",
            "event",
            "clock_skew",
            "observation",
            "verdict",
            "reference_link",
        ],
    )
