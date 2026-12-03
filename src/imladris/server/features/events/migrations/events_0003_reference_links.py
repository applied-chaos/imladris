"""Drops free-text Threat Actor and Attack Pattern links, including soft-deleted ones.

Nothing can be resolved to a record yet, so they are deleted and counted; audit rows keep them.
"""

import sqlalchemy as sa
from alembic import op

revision = "events_0003"
down_revision = "events_0002"
branch_labels = None
depends_on = "observations_0003"


def upgrade() -> None:
    counts = op.get_bind().execute(
        sa.text(
            "SELECT ref_type, count(*), count(*) FILTER (WHERE deleted_at IS NULL) "
            "FROM event_link WHERE ref_type IS NOT NULL GROUP BY ref_type ORDER BY ref_type"
        )
    )
    for ref_type, total, live in counts:
        print(f"events_0003: deleting {total} free-text {ref_type} links ({live} not soft-deleted)")
    op.execute("""
        DELETE FROM event_link WHERE ref_type IS NOT NULL;
        ALTER TABLE event_link
            DROP CONSTRAINT event_link_check,
            DROP CONSTRAINT event_link_check1,
            DROP COLUMN ref_type,
            DROP COLUMN ref_code,
            ALTER COLUMN observation_id SET NOT NULL;
    """)
