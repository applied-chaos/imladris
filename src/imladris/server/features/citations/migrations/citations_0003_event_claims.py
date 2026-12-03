"""Events and Clock Skews can cite Evidence."""

from imladris.server.migration_checks import set_in_check

revision = "citations_0003"
down_revision = "citations_0002"


def upgrade() -> None:
    set_in_check("citation", "claim_type", ["relationship", "finding", "event", "clock_skew"])
