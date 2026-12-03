"""Principals, append-only audit log and record code counters."""

from alembic import op

revision = "core_0001"
down_revision = None
branch_labels = ("core",)
depends_on = None


def upgrade() -> None:
    op.execute("""
        CREATE TABLE principal (
            id uuid PRIMARY KEY,
            kind varchar(32) NOT NULL CHECK (kind IN ('human', 'agent')),
            issuer text,
            subject text,
            username text NOT NULL UNIQUE,
            display_name text NOT NULL,
            is_admin boolean NOT NULL DEFAULT false,
            created_at timestamptz NOT NULL,
            UNIQUE (issuer, subject)
        );

        CREATE TABLE audit_log (
            id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            occurred_at timestamptz NOT NULL,
            author_id uuid NOT NULL REFERENCES principal (id),
            incident_id uuid,
            entity_type text NOT NULL,
            entity_id uuid NOT NULL,
            action text NOT NULL CHECK (action IN ('create', 'update', 'delete', 'restore')),
            before jsonb,
            after jsonb
        );
        CREATE INDEX audit_log_incident ON audit_log (incident_id, occurred_at);
        CREATE INDEX audit_log_entity ON audit_log (entity_type, entity_id);

        CREATE FUNCTION audit_log_is_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            RAISE EXCEPTION 'audit_log is append-only' USING ERRCODE = 'insufficient_privilege';
        END $$;
        CREATE TRIGGER audit_log_no_update_delete BEFORE UPDATE OR DELETE ON audit_log
            FOR EACH ROW EXECUTE FUNCTION audit_log_is_append_only();
        CREATE TRIGGER audit_log_no_truncate BEFORE TRUNCATE ON audit_log
            FOR EACH STATEMENT EXECUTE FUNCTION audit_log_is_append_only();

        CREATE TABLE code_counter (
            scope uuid NOT NULL,
            prefix text NOT NULL,
            value integer NOT NULL,
            PRIMARY KEY (scope, prefix)
        );
    """)
