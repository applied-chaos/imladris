"""Merge: tombstone pointer on Observation and the record of each Merge."""

from alembic import op

revision = "observations_0002"
down_revision = "observations_0001"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        ALTER TABLE observation ADD COLUMN merged_into_id uuid REFERENCES observation (id);
        DROP INDEX observation_natural_key;
        CREATE UNIQUE INDEX observation_natural_key
            ON observation (incident_id, kind, natural_key)
            WHERE deleted_at IS NULL AND merged_into_id IS NULL;

        CREATE TABLE observation_merge (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            survivor_id uuid NOT NULL REFERENCES observation (id),
            absorbed_id uuid NOT NULL REFERENCES observation (id),
            duplicate_of_id uuid NOT NULL REFERENCES relationship (id),
            changed jsonb NOT NULL,
            moved jsonb NOT NULL,
            reversed_at timestamptz,
            reversed_by uuid REFERENCES principal (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            CHECK (survivor_id <> absorbed_id),
            CHECK ((reversed_at IS NULL) = (reversed_by IS NULL))
        );
        CREATE INDEX observation_merge_survivor ON observation_merge (survivor_id);
        CREATE INDEX observation_merge_absorbed ON observation_merge (absorbed_id);
        CREATE UNIQUE INDEX observation_merge_active
            ON observation_merge (absorbed_id) WHERE reversed_at IS NULL;
    """)
