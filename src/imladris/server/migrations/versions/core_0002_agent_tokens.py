"""Agent bearer tokens: hashed, scoped, expiring, revocable."""

from alembic import op

revision = "core_0002"
down_revision = "core_0001"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        CREATE TABLE agent_token (
            id uuid PRIMARY KEY,
            principal_id uuid NOT NULL REFERENCES principal (id),
            token_hash text NOT NULL UNIQUE,
            scopes text[] NOT NULL CHECK (scopes <@ ARRAY['read', 'propose', 'import']::text[]),
            expires_at timestamptz NOT NULL,
            created_at timestamptz NOT NULL,
            created_by uuid NOT NULL REFERENCES principal (id),
            deleted_at timestamptz,
            deleted_by uuid REFERENCES principal (id)
        );
        CREATE INDEX agent_token_principal ON agent_token (principal_id);

        CREATE TABLE agent_token_use (
            token_id uuid PRIMARY KEY REFERENCES agent_token (id),
            used_at timestamptz NOT NULL
        );
    """)
