"""A Finding can cite an Event."""

from alembic import op

revision = "findings_0002"
down_revision = "findings_0001"


def upgrade() -> None:
    op.execute("""
        ALTER TABLE finding_link DROP CONSTRAINT finding_link_target_type_check;
        ALTER TABLE finding_link ADD CONSTRAINT finding_link_target_type_check
            CHECK (target_type IN ('relationship', 'finding', 'event'));
    """)
