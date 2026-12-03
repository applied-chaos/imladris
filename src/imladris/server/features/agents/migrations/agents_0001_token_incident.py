"""Which Incidents an Agent token may act in."""

from alembic import op

revision = "agents_0001"
down_revision = None
branch_labels = ("agents",)
depends_on = ("core_0002", "incidents_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE agent_token_incident (
            id uuid PRIMARY KEY,
            token_id uuid NOT NULL REFERENCES agent_token (id),
            incident_id uuid NOT NULL REFERENCES incident (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX agent_token_incident_unique
            ON agent_token_incident (token_id, incident_id) WHERE deleted_at IS NULL;
        CREATE INDEX agent_token_incident_incident ON agent_token_incident (incident_id);
    """)
