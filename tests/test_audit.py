from collections.abc import Iterator

import pytest
import sqlalchemy as sa
from sqlalchemy.exc import DBAPIError
from sqlalchemy.orm import Session
from support import Api

from imladris.server.audit import AuditError, set_author
from imladris.server.auth import Principal
from imladris.server.features.incidents.models import Incident, Membership


@pytest.fixture
def incident(api: Api) -> str:
    api.sign_in("m.arden")
    created = api.as_("j.okafor").post(
        "/api/incidents",
        json={
            "title": "Finance file-server intrusion",
            "members": [{"username": "m.arden", "role": "analyst"}],
        },
    )
    code: str = created.json()["code"]
    return code


def test_every_change_is_audited_with_author_time_and_before_after(api: Api, incident: str) -> None:
    lead = api.as_("j.okafor")
    lead.patch(f"/api/incidents/{incident}/members/m.arden", json={"role": "viewer"})
    lead.delete(f"/api/incidents/{incident}/members/m.arden")

    log = lead.get(f"/api/incidents/{incident}/audit").json()

    assert [(e["author"], e["entity_type"], e["action"]) for e in log] == [
        ("j.okafor", "membership", "delete"),
        ("j.okafor", "membership", "update"),
        ("j.okafor", "incident_status_change", "create"),
        ("j.okafor", "event", "create"),
        ("j.okafor", "membership", "create"),
        ("j.okafor", "membership", "create"),
        ("j.okafor", "incident", "create"),
    ]
    delete, update, *_, created = log
    assert (update["before"]["role"], update["after"]["role"]) == ("analyst", "viewer")
    assert delete["before"]["deleted_at"] is None
    assert delete["after"]["deleted_at"] is not None
    assert created["before"] is None
    assert created["after"]["title"] == "Finance file-server intrusion"
    assert all(e["occurred_at"] for e in log)


def test_deletes_are_soft_and_the_record_survives(
    api: Api, incident: str, database_url: str
) -> None:
    api.as_("j.okafor").delete(f"/api/incidents/{incident}/members/m.arden")

    engine = sa.create_engine(database_url)
    with engine.connect() as conn:
        rows = conn.execute(
            sa.text(
                "SELECT p.username, m.deleted_at IS NOT NULL, d.username FROM membership m "
                "JOIN principal p ON p.id = m.principal_id "
                "LEFT JOIN principal d ON d.id = m.deleted_by ORDER BY p.username"
            )
        ).all()
    engine.dispose()

    assert [tuple(r) for r in rows] == [("j.okafor", False, None), ("m.arden", True, "j.okafor")]


@pytest.mark.parametrize(
    "statement",
    ["UPDATE audit_log SET action = 'update'", "DELETE FROM audit_log", "TRUNCATE audit_log"],
)
def test_audit_log_is_append_only_in_the_database(
    api: Api, incident: str, database_url: str, statement: str
) -> None:
    engine = sa.create_engine(database_url)
    with engine.connect() as conn, pytest.raises(DBAPIError, match="append-only"):
        conn.execute(sa.text(statement))
    engine.dispose()


@pytest.fixture
def session(api: Api, incident: str, database_url: str) -> Iterator[Session]:
    engine = sa.create_engine(database_url)
    s = Session(engine)
    yield s
    s.close()
    engine.dispose()


def test_changes_without_an_author_are_refused(session: Session) -> None:
    incident = session.scalars(sa.select(Incident)).one()
    incident.title = "Renamed"

    with pytest.raises(AuditError, match="No Author"):
        session.flush()


def test_audited_records_are_never_hard_deleted(session: Session) -> None:
    author = session.scalars(sa.select(Principal).where(Principal.username == "j.okafor")).one()
    set_author(session, author.id)
    membership = session.scalars(sa.select(Membership)).first()
    session.delete(membership)

    with pytest.raises(AuditError, match="never hard-deleted"):
        session.flush()


def test_bulk_updates_that_would_skip_the_audit_are_refused(session: Session) -> None:
    with pytest.raises(AuditError, match="bypasses the audit log"):
        session.execute(sa.update(Incident).values(title="x"))


def test_first_sign_in_is_audited_as_the_principal_itself(session: Session) -> None:
    rows = session.execute(
        sa.text(
            "SELECT a.action, p.username FROM audit_log a JOIN principal p ON p.id = a.author_id "
            "WHERE a.entity_type = 'principal' AND a.entity_id = a.author_id ORDER BY a.id"
        )
    ).all()

    assert sorted(tuple(r) for r in rows) == [("create", "j.okafor"), ("create", "m.arden")]
