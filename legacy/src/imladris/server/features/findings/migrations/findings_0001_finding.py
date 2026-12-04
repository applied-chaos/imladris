"""Findings, and their Citations of Relationships and other Findings."""

from alembic import op

revision = "findings_0001"
down_revision = None
branch_labels = ("findings",)
depends_on = ("incidents_0001", "citations_0002")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE finding (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            code text NOT NULL,
            statement text NOT NULL CHECK (length(statement) BETWEEN 1 AND 300),
            narrative text NOT NULL DEFAULT '' CHECK (length(narrative) <= 20000),
            confidence smallint CHECK (confidence BETWEEN 0 AND 100),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE UNIQUE INDEX finding_code ON finding (incident_id, code) WHERE deleted_at IS NULL;

        CREATE TABLE finding_link (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            finding_id uuid NOT NULL REFERENCES finding (id),
            target_type varchar(32) NOT NULL CHECK (target_type IN ('relationship', 'finding')),
            target_id uuid NOT NULL,
            stance varchar(32) NOT NULL CHECK (stance IN ('supports', 'refutes')),
            locator text NOT NULL DEFAULT '' CHECK (length(locator) <= 500),
            excerpt text NOT NULL DEFAULT '' CHECK (length(excerpt) <= 5000),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE INDEX finding_link_finding ON finding_link (finding_id);
        CREATE INDEX finding_link_target ON finding_link (target_type, target_id);
        CREATE UNIQUE INDEX finding_link_once ON finding_link (finding_id, target_type, target_id)
            WHERE deleted_at IS NULL;
    """)
