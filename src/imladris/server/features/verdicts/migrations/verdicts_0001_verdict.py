"""Verdicts on Observations."""

from alembic import op

revision = "verdicts_0001"
down_revision = None
branch_labels = ("verdicts",)
depends_on = ("incidents_0001", "observations_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE verdict (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            observation_id uuid NOT NULL REFERENCES observation (id),
            verdict varchar(16) NOT NULL
                CHECK (verdict IN ('malicious', 'suspicious', 'benign', 'unknown')),
            confidence smallint CHECK (confidence BETWEEN 0 AND 100),
            review_state varchar(16) NOT NULL
                CHECK (review_state IN ('proposed', 'accepted', 'rejected')),
            reviewed_at timestamptz,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            UNIQUE (incident_id, code)
        );
        CREATE INDEX verdict_observation ON verdict (observation_id);
    """)
