"""Retention Periods, system settings, tombstones and the Purge exception to immutability."""

from alembic import op

revision = "retention_0001"
down_revision = None
branch_labels = ("retention",)
depends_on = ("incidents_0001", "incident_status_0001", "evidence_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE system_setting (
            id uuid PRIMARY KEY,
            key text NOT NULL UNIQUE,
            value jsonb NOT NULL
        );

        CREATE TABLE retention_period (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            years smallint NOT NULL CHECK (years IN (1, 2, 3, 5)),
            closed_at timestamptz NOT NULL,
            expires_at timestamptz NOT NULL,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX retention_period_live ON retention_period (incident_id)
            WHERE deleted_at IS NULL;

        -- Closed Incidents from before Retention Periods existed get the 2 year default.
        INSERT INTO retention_period
            (id, incident_id, years, closed_at, expires_at, created_at, created_by)
        SELECT gen_random_uuid(), i.id, 2, c.closed_at, c.closed_at + interval '2 years',
               c.closed_at, c.closed_by
        FROM incident i
        CROSS JOIN LATERAL (
            SELECT coalesce(max(s.created_at), i.created_at) AS closed_at,
                   coalesce((array_agg(s.created_by ORDER BY s.created_at DESC))[1], i.created_by)
                       AS closed_by
            FROM incident_status_change s
            WHERE s.incident_id = i.id AND s.to_status = 'closed' AND s.deleted_at IS NULL
        ) c
        WHERE i.status = 'closed' AND i.deleted_at IS NULL;

        -- What remains after a Purge. No FK to incident: the Incident row is gone.
        CREATE TABLE incident_tombstone (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL UNIQUE,
            code text NOT NULL UNIQUE,
            title text NOT NULL,
            opened_at timestamptz NOT NULL,
            closed_at timestamptz NOT NULL,
            retention_years smallint NOT NULL,
            retention_set_by uuid NOT NULL REFERENCES principal (id),
            expires_at timestamptz NOT NULL,
            purged_at timestamptz NOT NULL,
            purged_by uuid NOT NULL REFERENCES principal (id),
            manifest jsonb NOT NULL,
            manifest_sha256 text NOT NULL CHECK (manifest_sha256 ~ '^[0-9a-f]{64}$'),
            blobs_removed_at timestamptz
        );

        CREATE FUNCTION tombstone_is_permanent() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            IF TG_OP = 'UPDATE'
               AND (to_jsonb(NEW) - 'blobs_removed_at') = (to_jsonb(OLD) - 'blobs_removed_at')
               AND OLD.blobs_removed_at IS NULL THEN
                RETURN NEW;
            END IF;
            RAISE EXCEPTION 'incident_tombstone is permanent'
                USING ERRCODE = 'insufficient_privilege';
        END $$;
        CREATE TRIGGER tombstone_no_update_delete BEFORE UPDATE OR DELETE ON incident_tombstone
            FOR EACH ROW EXECUTE FUNCTION tombstone_is_permanent();
        CREATE TRIGGER tombstone_no_truncate BEFORE TRUNCATE ON incident_tombstone
            FOR EACH STATEMENT EXECUTE FUNCTION tombstone_is_permanent();

        -- Purge is the only hard delete: it sets imladris.purging to the Incident's id for the
        -- transaction, and only DELETEs of that Incident's rows pass. UPDATE and TRUNCATE never do.
        CREATE OR REPLACE FUNCTION audit_log_is_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
        BEGIN
            IF TG_OP = 'DELETE' AND OLD.incident_id IS NOT NULL
               AND OLD.incident_id::text = current_setting('imladris.purging', true) THEN
                RETURN OLD;
            END IF;
            RAISE EXCEPTION 'audit_log is append-only' USING ERRCODE = 'insufficient_privilege';
        END $$;

        CREATE OR REPLACE FUNCTION evidence_is_immutable() RETURNS trigger LANGUAGE plpgsql AS $$
        DECLARE purging text := current_setting('imladris.purging', true);
        BEGIN
            IF TG_OP = 'DELETE' AND purging IS NOT NULL AND purging <> '' THEN
                IF TG_TABLE_NAME = 'evidence' THEN
                    IF OLD.incident_id::text = purging THEN
                        RETURN OLD;
                    END IF;
                ELSIF TG_TABLE_NAME = 'custody_entry' THEN
                    IF EXISTS (SELECT 1 FROM evidence e
                               WHERE e.id = OLD.evidence_id AND e.incident_id::text = purging) THEN
                        RETURN OLD;
                    END IF;
                END IF;
            END IF;
            RAISE EXCEPTION '% is immutable', TG_TABLE_NAME
                USING ERRCODE = 'insufficient_privilege';
        END $$;
    """)
