"""Verdicts and Reference Data links are reviewable claims; their review_state columns move here."""

from alembic import op

revision = "review_0003"
down_revision = "review_0002"
branch_labels = None
depends_on = ("verdicts_0001", "reference_data_0001")


_BACKFILL = """
        INSERT INTO claim_review
            (id, incident_id, claim_kind, claim_id, state, reviewed_by, reviewed_at, reason,
             created_at, created_by)
        SELECT gen_random_uuid(), t.incident_id, '@kind', t.id, t.review_state,
               CASE WHEN t.review_state = 'proposed' THEN NULL ELSE t.created_by END,
               CASE WHEN t.review_state = 'proposed' THEN NULL ELSE now() END,
               CASE WHEN t.review_state = 'rejected'
                    THEN 'Rejected before Review State moved to the review queue' ELSE '' END,
               now(), t.created_by
        FROM @table t
        WHERE t.deleted_at IS NULL AND t.review_state <> 'accepted';
"""


def _backfill(kind: str, table: str) -> str:
    return _BACKFILL.replace("@kind", kind).replace("@table", table)


def upgrade() -> None:
    op.execute(
        """
        ALTER TABLE claim_review DROP CONSTRAINT claim_review_claim_kind_check;
        ALTER TABLE claim_review ADD CONSTRAINT claim_review_claim_kind_check
            CHECK (claim_kind IN
                ('finding', 'relationship', 'event', 'verdict', 'reference_link'));
        """
        + _backfill("verdict", "verdict")
        + _backfill("reference_link", "reference_link")
    )
