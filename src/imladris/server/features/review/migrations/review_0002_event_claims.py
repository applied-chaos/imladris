"""Events are reviewable claims; their old review_state column moves into claim_review."""

from alembic import op

revision = "review_0002"
down_revision = "review_0001"
branch_labels = None
depends_on = "events_0001"


def upgrade() -> None:
    op.execute("""
        ALTER TABLE claim_review DROP CONSTRAINT claim_review_claim_kind_check;
        ALTER TABLE claim_review ADD CONSTRAINT claim_review_claim_kind_check
            CHECK (claim_kind IN ('finding', 'relationship', 'event'));

        INSERT INTO claim_review
            (id, incident_id, claim_kind, claim_id, state, reviewed_by, reviewed_at, reason,
             created_at, created_by)
        SELECT gen_random_uuid(), e.incident_id, 'event', e.id, e.review_state,
               CASE WHEN e.review_state = 'proposed' THEN NULL ELSE e.created_by END,
               CASE WHEN e.review_state = 'proposed' THEN NULL ELSE now() END,
               CASE WHEN e.review_state = 'rejected'
                    THEN 'Rejected before Review State moved to the review queue' ELSE '' END,
               now(), e.created_by
        FROM event e
        WHERE e.deleted_at IS NULL AND e.review_state <> 'accepted';
    """)
