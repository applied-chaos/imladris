"""Events, Clock Skew, saved Timeline filters and Timeline export records."""

from alembic import op

revision = "events_0001"
down_revision = None
branch_labels = ("events",)
depends_on = ("incidents_0001", "observations_0001", "evidence_0001", "citations_0002")

_AUDIT = """
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)"""


def upgrade() -> None:
    op.execute(f"""
        CREATE TABLE event (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            kind varchar(32) NOT NULL
                CHECK (kind IN ('authentication', 'execution', 'network', 'file', 'other')),
            description text NOT NULL CHECK (length(description) BETWEEN 1 AND 2000),
            starts_at timestamptz NOT NULL,
            ends_at timestamptz,
            precision varchar(16) NOT NULL
                CHECK (precision IN ('second', 'minute', 'hour', 'day')),
            original_timestamp text NOT NULL DEFAULT '' CHECK (length(original_timestamp) <= 200),
            source_zone text NOT NULL DEFAULT 'UTC',
            recorded_at timestamptz NOT NULL,
            review_state varchar(16) NOT NULL
                CHECK (review_state IN ('proposed', 'accepted', 'rejected')),
            import_code text,
            {_AUDIT},
            CHECK (ends_at IS NULL OR ends_at >= starts_at),
            UNIQUE (incident_id, code)
        );
        CREATE INDEX event_incident_time ON event (incident_id, starts_at);

        CREATE TABLE event_link (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            event_id uuid NOT NULL REFERENCES event (id),
            observation_id uuid REFERENCES observation (id),
            ref_type varchar(32) CHECK (ref_type IN ('threat_actor', 'attack_pattern')),
            ref_code text,
            {_AUDIT},
            CHECK ((observation_id IS NOT NULL) <> (ref_type IS NOT NULL)),
            CHECK ((ref_type IS NULL) = (ref_code IS NULL))
        );
        CREATE UNIQUE INDEX event_link_observation
            ON event_link (event_id, observation_id)
            WHERE observation_id IS NOT NULL AND deleted_at IS NULL;
        CREATE UNIQUE INDEX event_link_ref
            ON event_link (event_id, ref_type, ref_code)
            WHERE ref_type IS NOT NULL AND deleted_at IS NULL;

        CREATE TABLE clock_skew (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            host_id uuid NOT NULL REFERENCES observation (id),
            offset_seconds integer NOT NULL,
            note text NOT NULL DEFAULT '' CHECK (length(note) <= 1000),
            {_AUDIT}
        );
        CREATE UNIQUE INDEX clock_skew_host ON clock_skew (host_id) WHERE deleted_at IS NULL;

        CREATE TABLE saved_filter (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            name text NOT NULL CHECK (length(name) BETWEEN 1 AND 100),
            filters jsonb NOT NULL,
            columns jsonb NOT NULL,
            {_AUDIT}
        );
        CREATE UNIQUE INDEX saved_filter_name
            ON saved_filter (incident_id, lower(name)) WHERE deleted_at IS NULL;

        CREATE TABLE timeline_export (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            format varchar(16) NOT NULL CHECK (format IN ('pdf', 'csv', 'json', 'stix')),
            sha256 char(64) NOT NULL,
            size_bytes bigint NOT NULL,
            event_count integer NOT NULL,
            filters jsonb NOT NULL,
            columns jsonb NOT NULL,
            options jsonb NOT NULL,
            {_AUDIT}
        );
    """)
