"""Incident Status changes, each linked to its Timeline Event."""

from alembic import op

revision = "incident_status_0001"
down_revision = None
branch_labels = ("incident_status",)
depends_on = ("incidents_0001", "events_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE incident_status_change (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            event_id uuid NOT NULL REFERENCES event (id),
            from_status varchar(32)
                CHECK (from_status IN ('open', 'contained', 'eradicated', 'recovered', 'closed')),
            to_status varchar(32) NOT NULL
                CHECK (to_status IN ('open', 'contained', 'eradicated', 'recovered', 'closed')),
            note text NOT NULL CHECK (length(note) BETWEEN 1 AND 1500),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            CHECK (from_status IS NULL OR from_status <> to_status)
        );
        CREATE UNIQUE INDEX incident_status_change_event ON incident_status_change (event_id);
        CREATE INDEX incident_status_change_incident
            ON incident_status_change (incident_id, created_at);
    """)
