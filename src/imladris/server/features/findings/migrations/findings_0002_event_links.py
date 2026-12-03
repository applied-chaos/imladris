"""A Finding can cite an Event."""

from imladris.server.migration_checks import set_in_check

revision = "findings_0002"
down_revision = "findings_0001"


def upgrade() -> None:
    set_in_check("finding_link", "target_type", ["relationship", "finding", "event"])
