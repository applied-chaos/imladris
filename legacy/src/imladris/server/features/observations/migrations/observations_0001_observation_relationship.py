"""Asset Observations and typed Relationships."""

from alembic import op

revision = "observations_0001"
down_revision = None
branch_labels = ("observations",)
depends_on = ("core_0001", "incidents_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE observation (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            kind varchar(32) NOT NULL CHECK (kind IN
                ('host', 'ip_address', 'domain_name', 'network', 'service', 'file')),
            code text NOT NULL,
            natural_key text NOT NULL,
            name text NOT NULL,
            attributes jsonb NOT NULL,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            UNIQUE (incident_id, code)
        );
        CREATE UNIQUE INDEX observation_natural_key
            ON observation (incident_id, kind, natural_key) WHERE deleted_at IS NULL;
        CREATE INDEX observation_correlate ON observation (kind, natural_key);

        CREATE TABLE relationship (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            type text NOT NULL CHECK (type ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
            source_id uuid NOT NULL REFERENCES observation (id),
            target_id uuid NOT NULL REFERENCES observation (id),
            start_time timestamptz,
            stop_time timestamptz,
            confidence smallint CHECK (confidence BETWEEN 0 AND 100),
            description text NOT NULL DEFAULT '',
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            UNIQUE (incident_id, code),
            CHECK (source_id <> target_id),
            CHECK (stop_time IS NULL OR start_time IS NULL OR stop_time >= start_time)
        );
        CREATE INDEX relationship_source ON relationship (source_id);
        CREATE INDEX relationship_target ON relationship (target_id);
    """)
