"""User Account, Identity, Threat Actor and Exposure Observations."""

from alembic import op

revision = "observations_0003"
down_revision = "observations_0002"
branch_labels = None
depends_on = None


def upgrade() -> None:
    op.execute("""
        ALTER TABLE observation DROP CONSTRAINT observation_kind_check;
        ALTER TABLE observation ADD CONSTRAINT observation_kind_check CHECK (kind IN
            ('host', 'ip_address', 'domain_name', 'network', 'service', 'file',
             'user_account', 'identity', 'threat_actor', 'exposure'));
    """)
