"""Custody action `restriction_changed`; provenance has no default."""

from alembic import op

revision = "evidence_0003"
down_revision = "evidence_0002"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        ALTER TABLE evidence ALTER COLUMN source_system DROP DEFAULT,
            ALTER COLUMN collection_method DROP DEFAULT;

        ALTER TABLE custody_entry DROP CONSTRAINT custody_entry_action_check;
        ALTER TABLE custody_entry ADD CONSTRAINT custody_entry_action_check CHECK (action IN
            ('collected', 'accessed', 'transferred', 'exported', 'verified', 'redaction_created',
             'restriction_changed'));
    """)
