import sqlalchemy as sa
from sqlalchemy.orm import Session

from imladris.server.features.retention.purge import owned_tables

# Tables that hold no Incident's rows. A new table must be classified here or be reachable by Purge.
NOT_INCIDENT_DATA = {
    "agent_token",
    "agent_token_use",
    "alembic_version",
    "code_counter",
    "incident_tombstone",
    "principal",
    "reference_data",
    "reference_proposal",
    "reference_relation",
    "reference_sync",
    "system_setting",
}


def test_every_table_is_purged_or_explicitly_not_incident_data(database_url: str) -> None:
    engine = sa.create_engine(database_url)
    with Session(engine) as session:
        owned = {o.table for o in owned_tables(session)}
        tables = set(
            session.execute(
                sa.text("SELECT tablename FROM pg_tables WHERE schemaname = 'public'")
            ).scalars()
        )
    engine.dispose()
    assert tables - owned - NOT_INCIDENT_DATA == set()
    assert owned & NOT_INCIDENT_DATA == set()
