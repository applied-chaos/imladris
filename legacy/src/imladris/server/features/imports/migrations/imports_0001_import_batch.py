"""Imports (batches loaded from an Import Bundle) and the records each one touched."""

from alembic import op

revision = "imports_0001"
down_revision = None
branch_labels = ("imports",)
depends_on = "incidents_0001"


def upgrade() -> None:
    op.execute("""
        CREATE TABLE import_batch (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            source text NOT NULL,
            bundle_version text NOT NULL,
            bundle_sha256 text NOT NULL,
            rolled_back_at timestamptz,
            rolled_back_by uuid REFERENCES principal (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            UNIQUE (incident_id, code)
        );
        CREATE UNIQUE INDEX import_batch_live_bundle
            ON import_batch (incident_id, bundle_sha256)
            WHERE rolled_back_at IS NULL AND deleted_at IS NULL;

        CREATE TABLE import_record (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            import_id uuid NOT NULL REFERENCES import_batch (id),
            record_type varchar(16) NOT NULL
                CHECK (record_type IN
                    ('observation', 'relationship', 'event', 'finding', 'verdict')),
            record_id uuid NOT NULL,
            code text NOT NULL,
            local_id text NOT NULL,
            outcome varchar(16) NOT NULL CHECK (outcome IN ('created', 'matched')),
            warnings jsonb NOT NULL DEFAULT '[]',
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE INDEX import_record_import ON import_record (import_id);
        CREATE INDEX import_record_record ON import_record (record_type, record_id);
    """)
