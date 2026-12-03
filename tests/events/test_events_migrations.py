import importlib.util
import uuid
from pathlib import Path

import pytest
import sqlalchemy as sa
from alembic.migration import MigrationContext
from alembic.operations import Operations

MIGRATION = (
    Path(__file__).parents[2]
    / "src/imladris/server/features/events/migrations/events_0003_reference_links.py"
)
# The schema as it was before events_0003, rebuilt on a migrated database.
BEFORE = """
    ALTER TABLE event_link
        ADD COLUMN ref_type varchar(32) CHECK (ref_type IN ('threat_actor', 'attack_pattern')),
        ADD COLUMN ref_code text,
        ALTER COLUMN observation_id DROP NOT NULL;
    ALTER TABLE event_link
        ADD CONSTRAINT event_link_check
            CHECK ((observation_id IS NOT NULL) <> (ref_type IS NOT NULL)),
        ADD CONSTRAINT event_link_check1 CHECK ((ref_type IS NULL) = (ref_code IS NULL));
"""

LINK = (
    "INSERT INTO event_link (id, incident_id, event_id, ref_type, ref_code, created_at, "
    "created_by, deleted_at) VALUES (gen_random_uuid(), :i, :e, :t, :c, now(), :i, :d)"
)


def test_events_0003_deletes_free_text_links_and_reports_the_counts(
    database_url: str, capsys: pytest.CaptureFixture[str]
) -> None:
    spec = importlib.util.spec_from_file_location("events_0003", MIGRATION)
    assert spec is not None
    assert spec.loader is not None
    migration = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(migration)
    engine = sa.create_engine(database_url)
    i, e = uuid.uuid4(), uuid.uuid4()
    with engine.begin() as conn:
        conn.execute(sa.text("SET session_replication_role = replica"))
        conn.execute(sa.text(BEFORE))
        conn.execute(
            sa.text(
                "INSERT INTO event (id, incident_id, code, kind, description, starts_at, "
                "precision, recorded_at, created_at, created_by) "
                "VALUES (:e, :i, 'EVT-001', 'other', 'x', now(), 'second', now(), "
                "now(), :i)"
            ),
            {"e": e, "i": i},
        )
        for ref_type, code, deleted in (
            ("threat_actor", "TA-001", "NULL"),
            ("threat_actor", "TA-002", "now()"),
            ("attack_pattern", "T1021", "NULL"),
        ):
            conn.execute(
                sa.text(LINK.replace(":d", deleted)),
                {"i": i, "e": e, "t": ref_type, "c": code},
            )
        capsys.readouterr()
        with Operations.context(MigrationContext.configure(conn)):
            migration.upgrade()
        assert conn.execute(sa.text("SELECT count(*) FROM event_link")).scalar_one() == 0
    engine.dispose()

    printed = capsys.readouterr().out
    assert "deleting 1 free-text attack_pattern links (1 not soft-deleted)" in printed
    assert "deleting 2 free-text threat_actor links (1 not soft-deleted)" in printed
