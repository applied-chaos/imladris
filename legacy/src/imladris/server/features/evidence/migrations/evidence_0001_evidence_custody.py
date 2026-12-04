"""Evidence and its Chain of Custody; both are immutable or append-only."""

from alembic import op

revision = "evidence_0001"
down_revision = None
branch_labels = ("evidence",)
depends_on = ("core_0001", "incidents_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE evidence (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            title text NOT NULL CHECK (length(title) BETWEEN 1 AND 200),
            type varchar(32) NOT NULL CHECK (type IN
                ('file', 'log_extract', 'command_output', 'screenshot', 'written_observation')),
            description text NOT NULL DEFAULT '',
            filename text,
            sha256 char(64) NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
            size_bytes bigint NOT NULL CHECK (size_bytes >= 0),
            storage varchar(32) NOT NULL CHECK (storage IN ('stored', 'external')),
            external_location text,
            source_system text NOT NULL DEFAULT '',
            collection_method text NOT NULL DEFAULT '',
            collected_at timestamptz NOT NULL,
            collected_by uuid NOT NULL REFERENCES principal (id),
            supersedes_id uuid REFERENCES evidence (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            UNIQUE (incident_id, code),
            CHECK (supersedes_id IS DISTINCT FROM id),
            CHECK ((storage = 'external') = (external_location IS NOT NULL))
        );
        CREATE INDEX evidence_incident ON evidence (incident_id);
        CREATE INDEX evidence_supersedes ON evidence (supersedes_id);

        CREATE TABLE custody_entry (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            evidence_id uuid NOT NULL REFERENCES evidence (id),
            occurred_at timestamptz NOT NULL,
            by_id uuid NOT NULL REFERENCES principal (id),
            action varchar(32) NOT NULL CHECK (action IN
                ('collected', 'accessed', 'transferred', 'exported', 'verified')),
            detail text NOT NULL DEFAULT '',
            hash_verified boolean NOT NULL DEFAULT false
        );
        CREATE INDEX custody_entry_evidence ON custody_entry (evidence_id, id);

        CREATE FUNCTION evidence_is_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            RAISE EXCEPTION '% is immutable', TG_TABLE_NAME
                USING ERRCODE = 'insufficient_privilege';
        END $$;
        CREATE TRIGGER evidence_no_update_delete BEFORE UPDATE OR DELETE ON evidence
            FOR EACH ROW EXECUTE FUNCTION evidence_is_immutable();
        CREATE TRIGGER evidence_no_truncate BEFORE TRUNCATE ON evidence
            FOR EACH STATEMENT EXECUTE FUNCTION evidence_is_immutable();
        CREATE TRIGGER custody_entry_no_update_delete BEFORE UPDATE OR DELETE ON custody_entry
            FOR EACH ROW EXECUTE FUNCTION evidence_is_immutable();
        CREATE TRIGGER custody_entry_no_truncate BEFORE TRUNCATE ON custody_entry
            FOR EACH STATEMENT EXECUTE FUNCTION evidence_is_immutable();
    """)
