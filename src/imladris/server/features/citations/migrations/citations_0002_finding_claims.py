"""Findings can cite Evidence."""

from imladris.server.migration_checks import set_in_check

revision = "citations_0002"
down_revision = "citations_0001"
branch_labels = None
depends_on = None


def upgrade() -> None:
    set_in_check("citation", "claim_type", ["relationship", "finding"])
