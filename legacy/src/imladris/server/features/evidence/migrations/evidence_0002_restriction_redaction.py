"""Restricted Evidence (named members) and Redaction (`redacted_from`)."""

from alembic import op

revision = "evidence_0002"
down_revision = "evidence_0001"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        ALTER TABLE evidence
            ADD COLUMN redacted_from_id uuid REFERENCES evidence (id),
            ADD CONSTRAINT evidence_redacted_not_self CHECK (redacted_from_id IS DISTINCT FROM id);
        CREATE INDEX evidence_redacted_from ON evidence (redacted_from_id);

        ALTER TABLE custody_entry DROP CONSTRAINT custody_entry_action_check;
        ALTER TABLE custody_entry ADD CONSTRAINT custody_entry_action_check CHECK (action IN
            ('collected', 'accessed', 'transferred', 'exported', 'verified', 'redaction_created'));

        CREATE TABLE evidence_named_member (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            evidence_id uuid NOT NULL REFERENCES evidence (id),
            principal_id uuid NOT NULL REFERENCES principal (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX evidence_named_member_active
            ON evidence_named_member (evidence_id, principal_id) WHERE deleted_at IS NULL;
        CREATE INDEX evidence_named_member_incident ON evidence_named_member (incident_id);
    """)
