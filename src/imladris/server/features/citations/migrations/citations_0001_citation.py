"""Citations: pointers from claims to Evidence."""

from alembic import op

revision = "citations_0001"
down_revision = None
branch_labels = ("citations",)
depends_on = ("incidents_0001", "evidence_0001")


def upgrade() -> None:
    op.execute("""
        CREATE TABLE citation (
            id uuid PRIMARY KEY,
            incident_id uuid NOT NULL REFERENCES incident (id),
            claim_type varchar(32) NOT NULL CHECK (claim_type IN ('relationship')),
            claim_id uuid NOT NULL,
            evidence_id uuid NOT NULL REFERENCES evidence (id),
            locator text NOT NULL DEFAULT '' CHECK (length(locator) <= 500),
            excerpt text NOT NULL DEFAULT '' CHECK (length(excerpt) <= 5000),
            stance varchar(32) NOT NULL CHECK (stance IN ('supports', 'refutes')),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE INDEX citation_claim ON citation (claim_type, claim_id);
        CREATE INDEX citation_evidence ON citation (evidence_id);
    """)
