"""Analysts propose Reference Data changes; Leads and Admins review them."""

from alembic import op

revision = "reference_data_0003"
down_revision = "reference_data_0002"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        CREATE TABLE reference_proposal (
            id uuid PRIMARY KEY,
            action varchar(16) NOT NULL CHECK (action IN ('create', 'edit')),
            reference_id uuid REFERENCES reference_data (id),
            payload jsonb NOT NULL,
            state varchar(16) NOT NULL CHECK (state IN ('proposed', 'accepted', 'rejected')),
            reviewed_by uuid REFERENCES principal (id),
            reviewed_at timestamptz,
            reason text NOT NULL DEFAULT '',
            result_id uuid REFERENCES reference_data (id),
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id),
            CHECK ((action = 'edit') = (reference_id IS NOT NULL))
        );
        CREATE INDEX reference_proposal_state ON reference_proposal (state);
    """)
