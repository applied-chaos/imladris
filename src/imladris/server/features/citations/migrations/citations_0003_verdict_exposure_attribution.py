"""Verdicts, Observations (Exposures) and Reference Data links can cite Evidence."""

from alembic import op

revision = "citations_0003"
down_revision = "citations_0002"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        ALTER TABLE citation DROP CONSTRAINT citation_claim_type_check;
        ALTER TABLE citation ADD CONSTRAINT citation_claim_type_check
            CHECK (claim_type IN
                ('relationship', 'finding', 'observation', 'verdict', 'reference_link'));
    """)
