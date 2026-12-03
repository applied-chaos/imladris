"""Review State of Verdicts now lives in claim_review."""

from alembic import op

revision = "verdicts_0002"
down_revision = "verdicts_0001"
branch_labels = None
depends_on = "review_0003"


def upgrade() -> None:
    op.execute("ALTER TABLE verdict DROP COLUMN review_state, DROP COLUMN reviewed_at;")
