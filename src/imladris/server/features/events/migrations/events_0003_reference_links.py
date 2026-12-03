"""Threat Actors are Observations and Attack Patterns are reference_link rows, not free text.

Free-text Threat Actor links that name a Threat Actor Observation of the same Incident become
Observation links. Other free-text links cannot be resolved without a record to point at and are
removed; the audit log keeps them.
"""

from alembic import op

revision = "events_0003"
down_revision = "events_0002"
branch_labels = None
depends_on = "observations_0003"


def upgrade() -> None:
    op.execute("""
        UPDATE event_link l SET observation_id = o.id, ref_type = NULL, ref_code = NULL
        FROM observation o
        WHERE l.ref_type = 'threat_actor' AND l.deleted_at IS NULL
          AND o.incident_id = l.incident_id AND o.kind = 'threat_actor' AND o.code = l.ref_code
          AND o.deleted_at IS NULL
          AND NOT EXISTS (
              SELECT 1 FROM event_link x
              WHERE x.event_id = l.event_id AND x.observation_id = o.id AND x.deleted_at IS NULL);
        DELETE FROM event_link WHERE ref_type IS NOT NULL;
        ALTER TABLE event_link
            DROP CONSTRAINT event_link_check,
            DROP CONSTRAINT event_link_check1,
            DROP COLUMN ref_type,
            DROP COLUMN ref_code,
            ALTER COLUMN observation_id SET NOT NULL;
    """)
