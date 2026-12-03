# Keeps the CS code an Import already assigned; the rest are numbered after the Incident counter.
from alembic import op

revision = "events_0004"
down_revision = "events_0003"
branch_labels = None
depends_on = "imports_0002"


def upgrade() -> None:
    op.execute("""
        ALTER TABLE clock_skew ADD COLUMN code text;
        UPDATE clock_skew s SET code = r.code
        FROM import_record r
        WHERE r.record_type = 'clock_skew' AND r.outcome = 'created' AND r.record_id = s.id;

        INSERT INTO code_counter (scope, prefix, value)
        SELECT incident_id, 'CS', 0 FROM clock_skew WHERE code IS NULL GROUP BY incident_id
        ON CONFLICT (scope, prefix) DO NOTHING;

        WITH numbered AS (
            SELECT k.id, k.incident_id, c.value + row_number() OVER (
                PARTITION BY k.incident_id ORDER BY k.created_at, k.id) AS num
            FROM clock_skew k
            JOIN code_counter c ON c.scope = k.incident_id AND c.prefix = 'CS'
            WHERE k.code IS NULL
        ), coded AS (
            UPDATE clock_skew s
            SET code = 'CS-' || repeat('0', greatest(3 - length(n.num::text), 0)) || n.num::text
            FROM numbered n WHERE n.id = s.id
            RETURNING s.incident_id
        )
        UPDATE code_counter c SET value = c.value + n.added
        FROM (SELECT incident_id, count(*) AS added FROM coded GROUP BY incident_id) n
        WHERE c.scope = n.incident_id AND c.prefix = 'CS';

        ALTER TABLE clock_skew ALTER COLUMN code SET NOT NULL;
        ALTER TABLE clock_skew ADD CONSTRAINT clock_skew_code UNIQUE (incident_id, code);
    """)
