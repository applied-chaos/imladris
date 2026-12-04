"""Review State of claims."""

from alembic import op

revision = "review_0001"
down_revision = None
branch_labels = ("review",)
depends_on = "incidents_0001"


def upgrade() -> None:
    op.execute("""
        CREATE TABLE claim_review (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            claim_kind varchar(32) NOT NULL CHECK (claim_kind IN ('finding', 'relationship')),
            claim_id uuid NOT NULL,
            state varchar(32) NOT NULL CHECK (state IN ('proposed', 'accepted', 'rejected')),
            reviewed_by uuid REFERENCES principal (id),
            reviewed_at timestamptz,
            reason text NOT NULL DEFAULT '',
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            CHECK ((state = 'proposed' AND reviewed_by IS NULL AND reviewed_at IS NULL)
                OR (state <> 'proposed' AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)),
            CHECK (state <> 'rejected' OR length(btrim(reason)) > 0)
        );
        CREATE UNIQUE INDEX claim_review_claim
            ON claim_review (claim_kind, claim_id) WHERE deleted_at IS NULL;
        CREATE INDEX claim_review_incident_state ON claim_review (incident_id, state);
    """)
