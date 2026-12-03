import uuid
from typing import Any

import sqlalchemy as sa
from events_support import event
from evidence_support import upload
from findings_support import cite, finding
from observations_support import HOST, create
from support import Api

ADMIN = "k.mensah"
BASE = "/api/admin/retention"


def close(api: Api, incident: str, **fields: object) -> dict[str, Any]:
    for phase in ("contained", "eradicated", "recovered"):
        response = api.as_("j.okafor").post(
            f"/api/incidents/{incident}/status", json={"to": phase, "note": "Moving on"}
        )
        assert response.status_code == 200, response.text
    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/status",
        json={"to": "closed", "note": "Recovered and verified", **fields},
    )
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def admin_get(api: Api, path: str = "") -> Any:
    return api.as_(ADMIN, admin=True).get(f"{BASE}{path}")


def purge(api: Api, incident: str, confirm: str | None = None, user: str = ADMIN) -> Any:
    return api.as_(user, admin=user == ADMIN).post(
        f"{BASE}/incidents/{incident}/purge", json={"confirm": confirm or incident}
    )


def expire(database_url: str, incident: str) -> None:
    engine = sa.create_engine(database_url)
    with engine.begin() as conn:
        conn.execute(
            sa.text(
                "UPDATE retention_period SET expires_at = now() - interval '1 day' "
                "WHERE deleted_at IS NULL AND incident_id = "
                "(SELECT id FROM incident WHERE code = :c)"
            ),
            {"c": incident},
        )
    engine.dispose()


def populate(api: Api, incident: str, content: bytes) -> str:
    """Observations, a Relationship, Evidence, a Finding and Events; returns the Evidence code."""
    host = create(api, incident, HOST)
    ip = create(api, incident, {"kind": "ip_address", "address": "10.0.0.7"})
    ev = str(upload(api, incident, content=content)["code"])
    api.as_("m.arden").post(
        f"/api/incidents/{incident}/relationships",
        json={
            "type": "communicates-with",
            "source": host["code"],
            "target": ip["code"],
            "citations": [{"evidence": ev}],
        },
    )
    found = finding(api, incident)
    cite(api, incident, found["code"], ev)
    event(api, incident)
    return ev


def rows_left(database_url: str, incident_id: str) -> dict[str, int]:
    """Row counts per table that still mention the Incident (tombstone excluded)."""
    engine = sa.create_engine(database_url)
    out: dict[str, int] = {}
    with engine.connect() as conn:
        tables = (
            conn.execute(
                sa.text(
                    "SELECT table_name FROM information_schema.columns "
                    "WHERE table_schema = 'public' AND column_name = 'incident_id' "
                    "AND table_name <> 'incident_tombstone'"
                )
            )
            .scalars()
            .all()
        )
        for table in tables:
            n = conn.execute(
                sa.select(sa.func.count())
                .select_from(sa.table(table))
                .where(sa.column("incident_id") == uuid.UUID(incident_id))
            ).scalar_one()
            if n:
                out[table] = n
        n = conn.execute(
            sa.text("SELECT count(*) FROM incident WHERE id = :i"), {"i": incident_id}
        ).scalar_one()
        if n:
            out["incident"] = n
    engine.dispose()
    return out


def incident_id(database_url: str, code: str) -> str:
    engine = sa.create_engine(database_url)
    with engine.connect() as conn:
        value = conn.execute(
            sa.text("SELECT id FROM incident WHERE code = :c"), {"c": code}
        ).scalar_one()
    engine.dispose()
    return str(value)
