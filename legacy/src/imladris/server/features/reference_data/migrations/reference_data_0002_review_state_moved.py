"""Review State of Reference Data links now lives in claim_review."""

from alembic import op

revision = "reference_data_0002"
down_revision = "reference_data_0001"
branch_labels = None
depends_on = "review_0003"


def upgrade() -> None:
    op.execute("ALTER TABLE reference_link DROP COLUMN review_state, DROP COLUMN reviewed_at;")
