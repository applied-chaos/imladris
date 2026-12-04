"""Reference Data shared across Incidents, and Incident links to it."""

from alembic import op

revision = "reference_data_0001"
down_revision = None
branch_labels = ("reference_data",)
depends_on = ("core_0001", "incidents_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE reference_data (
            id uuid PRIMARY KEY,
            kind varchar(32) NOT NULL CHECK (kind IN
                ('threat_actor', 'intrusion_set', 'attack_pattern', 'vulnerability')),
            code text NOT NULL UNIQUE,
            natural_key text NOT NULL,
            external_id text,
            stix_id text,
            name text NOT NULL,
            description text NOT NULL DEFAULT '',
            attributes jsonb NOT NULL DEFAULT '{}',
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX reference_data_key
            ON reference_data (kind, natural_key) WHERE deleted_at IS NULL;
        CREATE UNIQUE INDEX reference_data_stix
            ON reference_data (stix_id) WHERE stix_id IS NOT NULL AND deleted_at IS NULL;

        CREATE TABLE reference_relation (
            id uuid PRIMARY KEY,
            type varchar(32) NOT NULL CHECK (type IN ('uses', 'attributed-to')),
            source_id uuid NOT NULL REFERENCES reference_data (id),
            target_id uuid NOT NULL REFERENCES reference_data (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            CHECK (source_id <> target_id)
        );
        CREATE UNIQUE INDEX reference_relation_unique
            ON reference_relation (type, source_id, target_id) WHERE deleted_at IS NULL;
        CREATE INDEX reference_relation_target ON reference_relation (target_id);

        CREATE TABLE reference_sync (
            id uuid PRIMARY KEY,
            source text NOT NULL,
            counts jsonb NOT NULL,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );

        CREATE TABLE reference_link (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            type varchar(32) NOT NULL CHECK (type IN ('uses', 'attributed-to')),
            source_type varchar(32) NOT NULL
                CHECK (source_type IN ('observation', 'finding', 'event')),
            source_id uuid NOT NULL,
            reference_id uuid NOT NULL REFERENCES reference_data (id),
            confidence smallint CHECK (confidence BETWEEN 0 AND 100),
            description text NOT NULL DEFAULT '',
            review_state varchar(16) NOT NULL
                CHECK (review_state IN ('proposed', 'accepted', 'rejected')),
            reviewed_at timestamptz,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            UNIQUE (incident_id, code)
        );
        CREATE INDEX reference_link_source ON reference_link (source_type, source_id);
        CREATE INDEX reference_link_reference ON reference_link (reference_id);
        CREATE UNIQUE INDEX reference_link_unique
            ON reference_link (type, source_type, source_id, reference_id)
            WHERE deleted_at IS NULL;
    """)
