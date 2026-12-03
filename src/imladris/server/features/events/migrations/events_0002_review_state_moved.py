"""Review State of Events now lives in claim_review."""

from alembic import op

revision = "events_0002"
down_revision = "events_0001"
branch_labels = None
depends_on = "review_0002"


def upgrade() -> None:
    op.execute("ALTER TABLE event DROP COLUMN review_state;")
