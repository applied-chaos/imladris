"""Import records for Clock Skews and Reference Data links, and the Citations an Import adds to
a record it matched."""

from alembic import op

revision = "imports_0002"
down_revision = "imports_0001"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        ALTER TABLE import_record DROP CONSTRAINT IF EXISTS import_record_record_type_check;
        ALTER TABLE import_record ADD CONSTRAINT import_record_record_type_check
            CHECK (record_type IN ('observation', 'relationship', 'event', 'finding', 'verdict',
                                   'clock_skew', 'reference_link'));
        ALTER TABLE import_record ADD COLUMN IF NOT EXISTS added jsonb NOT NULL DEFAULT '[]';
    """)
