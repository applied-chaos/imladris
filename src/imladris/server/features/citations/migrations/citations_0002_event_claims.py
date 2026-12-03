"""Events and Clock Skews can cite Evidence."""

from alembic import op

revision = "citations_0002"
down_revision = "citations_0001"


def upgrade() -> None:
    op.execute("""
        ALTER TABLE citation DROP CONSTRAINT citation_claim_type_check;
        ALTER TABLE citation ADD CONSTRAINT citation_claim_type_check
            CHECK (claim_type IN ('relationship', 'event', 'clock_skew'));
    """)
