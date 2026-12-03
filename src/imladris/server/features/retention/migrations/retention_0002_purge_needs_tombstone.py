"""Purge deletes pass only once the Incident's tombstone exists, not on the setting alone."""

from alembic import op

revision = "retention_0002"
down_revision = "retention_0001"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        CREATE OR REPLACE FUNCTION purge_allowed(target uuid) RETURNS boolean
        LANGUAGE sql STABLE AS $$
            SELECT target IS NOT NULL
               AND target::text = current_setting('imladris.purging', true)
               AND EXISTS (SELECT 1 FROM incident_tombstone t WHERE t.incident_id = target)
        $$;

        CREATE OR REPLACE FUNCTION audit_log_is_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            IF TG_OP = 'DELETE' AND purge_allowed(OLD.incident_id) THEN
                RETURN OLD;
            END IF;
            RAISE EXCEPTION 'audit_log is append-only' USING ERRCODE = 'insufficient_privilege';
        END $$;

        CREATE OR REPLACE FUNCTION evidence_is_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            IF TG_OP = 'DELETE' THEN
                IF TG_TABLE_NAME = 'evidence' THEN
                    IF purge_allowed(OLD.incident_id) THEN
                        RETURN OLD;
                    END IF;
                ELSIF TG_TABLE_NAME = 'custody_entry' THEN
                    IF purge_allowed(
                        (SELECT e.incident_id FROM evidence e WHERE e.id = OLD.evidence_id)
                    ) THEN
                        RETURN OLD;
                    END IF;
                END IF;
            END IF;
            RAISE EXCEPTION '% is immutable', TG_TABLE_NAME
                USING ERRCODE = 'insufficient_privilege';
        END $$;
    """)
