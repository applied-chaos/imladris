"""Incident Report approvals and export records."""

from alembic import op

revision = "report_0001"
down_revision = None
branch_labels = ("report",)
depends_on = ("incidents_0001",)


def upgrade() -> None:
    op.execute("""
        CREATE TABLE report_approval (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            version integer NOT NULL CHECK (version >= 1),
            content_sha256 char(64) NOT NULL,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX report_approval_version
            ON report_approval (incident_id, version) WHERE deleted_at IS NULL;
        CREATE TABLE report_export (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            format varchar(16) NOT NULL CHECK (format IN ('markdown', 'pdf', 'json')),
            sha256 char(64) NOT NULL,
            size_bytes bigint NOT NULL,
            version_label varchar(32) NOT NULL,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE INDEX report_export_incident ON report_export (incident_id, created_at);
    """)
