import uuid
from collections.abc import Iterator

import pytest
import sqlalchemy as sa
from alembic import command
from alembic.script import ScriptDirectory

from imladris.server.migrate import alembic_config

BEFORE = {"events_0004": "events_0003", "review_0004": "review_0003"}
SKEW = (
    "INSERT INTO clock_skew (id, incident_id, host_id, offset_seconds, created_at, created_by, "
    "deleted_at) VALUES (:id, :inc, gen_random_uuid(), 60, :at, :inc, :deleted)"
)
IMPORT_RECORD = (
    "INSERT INTO import_record (id, incident_id, import_id, record_type, record_id, code, "
    "local_id, outcome, created_at, created_by) "
    "VALUES (gen_random_uuid(), :inc, :inc, :type, :rid, :code, 'x', :outcome, now(), :inc)"
)


@pytest.fixture
def db_before_0004(postgres_url: str) -> Iterator[str]:
    name = f"t_{uuid.uuid4().hex}"
    admin = sa.create_engine(postgres_url, isolation_level="AUTOCOMMIT")
    with admin.connect() as conn:
        conn.execute(sa.text(f"CREATE DATABASE {name}"))
    url = sa.make_url(postgres_url).set(database=name).render_as_string(hide_password=False)
    cfg = alembic_config(url)
    heads = ScriptDirectory.from_config(cfg).get_heads()
    assert BEFORE.keys() <= set(heads)
    for head in heads:
        command.upgrade(cfg, BEFORE.get(head, head))
    yield url
    with admin.connect() as conn:
        conn.execute(sa.text(f"DROP DATABASE {name} WITH (FORCE)"))
    admin.dispose()


def test_existing_rows_keep_working_and_clock_skews_get_codes(db_before_0004: str) -> None:
    first, second, imported, gone, other = (uuid.uuid4() for _ in range(5))
    inc, elsewhere = uuid.uuid4(), uuid.uuid4()
    engine = sa.create_engine(db_before_0004)
    with engine.begin() as conn:
        conn.execute(sa.text("SET session_replication_role = replica"))
        for ident, incident, at, deleted in (
            (first, inc, "2026-11-01", None),
            (imported, inc, "2026-11-02", None),
            (second, inc, "2026-11-03", None),
            (gone, inc, "2026-11-04", "2026-11-05"),
            (other, elsewhere, "2026-11-01", None),
        ):
            conn.execute(
                sa.text(SKEW), {"id": ident, "inc": incident, "at": at, "deleted": deleted}
            )
        conn.execute(
            sa.text(IMPORT_RECORD),
            {
                "inc": inc,
                "type": "clock_skew",
                "rid": imported,
                "code": "CS-007",
                "outcome": "created",
            },
        )
        conn.execute(
            sa.text("INSERT INTO code_counter (scope, prefix, value) VALUES (:inc, 'CS', 7)"),
            {"inc": inc},
        )
    command.upgrade(alembic_config(db_before_0004), "heads")

    with engine.begin() as conn:
        codes: dict[uuid.UUID, str] = {
            i: c for i, c in conn.execute(sa.text("SELECT id, code FROM clock_skew"))
        }
        counters: dict[uuid.UUID, int] = {
            i: v
            for i, v in conn.execute(
                sa.text("SELECT scope, value FROM code_counter WHERE prefix = 'CS'")
            )
        }
        conn.execute(sa.text("SET session_replication_role = replica"))
        for kind in ("observation", "clock_skew"):
            conn.execute(
                sa.text(
                    "INSERT INTO claim_review (id, incident_id, claim_kind, claim_id, state, "
                    "created_at, created_by) VALUES (gen_random_uuid(), :inc, :kind, "
                    "gen_random_uuid(), 'proposed', now(), :inc)"
                ),
                {"inc": inc, "kind": kind},
            )
        remaining = conn.execute(sa.text("SELECT count(*) FROM claim_review")).scalar_one()
    engine.dispose()

    assert codes[imported] == "CS-007"
    assert [codes[i] for i in (first, second, gone)] == ["CS-008", "CS-009", "CS-010"]
    assert codes[other] == "CS-001"
    assert counters == {inc: 10, elsewhere: 1}
    assert remaining == 2
