"""Incidents and their membership."""

from alembic import op

revision = "incidents_0001"
down_revision = None
branch_labels = ("incidents",)
depends_on = "core_0001"


def upgrade() -> None:
    op.execute("""
        CREATE TABLE incident (
            id uuid PRIMARY KEY,
            code text NOT NULL UNIQUE,
            title text NOT NULL CHECK (length(title) BETWEEN 1 AND 200),
            summary text NOT NULL DEFAULT '',
            status varchar(32) NOT NULL DEFAULT 'open'
                CHECK (status IN ('open', 'contained', 'eradicated', 'recovered', 'closed')),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );

        CREATE TABLE membership (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            principal_id uuid NOT NULL REFERENCES principal (id),
            role varchar(32) NOT NULL CHECK (role IN ('viewer', 'analyst', 'lead')),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX membership_active ON membership (incident_id, principal_id)
            WHERE deleted_at IS NULL;
        CREATE INDEX membership_principal ON membership (principal_id) WHERE deleted_at IS NULL;
    """)
