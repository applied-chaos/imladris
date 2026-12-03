from pathlib import Path
from typing import Any

import pytest
import sqlalchemy as sa
from evidence_support import LOG, LOG_SHA, make_incident, upload
from retention_support import (
    ADMIN,
    BASE,
    admin_get,
    close,
    expire,
    incident_id,
    populate,
    purge,
    rows_left,
)
from support import Api

from imladris.server.blobs import FileBlobStore


def blob_path(tmp_path: Path, sha: str) -> Path:
    return tmp_path / "blobs" / sha[:2] / sha[2:]


def test_closing_sets_the_system_default_and_a_lead_can_choose_another(
    api: Api, incident: str
) -> None:
    out = close(api, incident)
    assert out["retention"]["years"] == 2
    assert out["retention"]["set_by"] == "j.okafor"
    closed = out["retention"]["closed_at"][:4]
    assert out["retention"]["expires_at"][:4] == str(int(closed) + 2)

    api.as_("j.okafor").post(f"/api/incidents/{incident}/status/reopen", json={"note": "Again"})
    reopened = api.as_("j.okafor").get(f"/api/incidents/{incident}/status").json()
    assert reopened["retention"] is None
    assert close_from(api, incident, 5)["retention"]["years"] == 5


def close_from(api: Api, incident: str, years: int) -> dict[str, Any]:
    status = api.as_("j.okafor").get(f"/api/incidents/{incident}/status").json()["status"]
    phases = ["open", "contained", "eradicated", "recovered", "closed"]
    for phase in phases[phases.index(status) + 1 :]:
        body: dict[str, object] = {"to": phase, "note": "Moving on"}
        if phase == "closed":
            body["retention_years"] = years
        response = api.as_("j.okafor").post(f"/api/incidents/{incident}/status", json=body)
        assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def test_a_retention_period_is_only_for_closing(api: Api, incident: str) -> None:
    response = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/status",
        json={"to": "contained", "note": "x", "retention_years": 3},
    )
    assert response.status_code == 422
    assert "only when the Incident closes" in response.json()["detail"]
    bad = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/status",
        json={"to": "contained", "note": "x", "retention_years": 4},
    )
    assert bad.status_code == 422


def test_only_admins_see_retention_and_only_metadata(api: Api, incident: str) -> None:
    close(api, incident)
    assert api.as_("j.okafor").get(BASE).status_code == 403
    out = admin_get(api).json()
    assert out["default_years"] == 2
    [row] = out["closed"]
    assert set(row) == {
        "code",
        "title",
        "status",
        "closed_at",
        "set_by",
        "years",
        "expires_at",
        "purge",
    }
    assert (row["code"], row["status"], row["set_by"], row["years"], row["purge"]) == (
        incident,
        "closed",
        "j.okafor",
        2,
        "not_yet",
    )


def test_changing_the_default_applies_only_to_later_closures_and_is_audited(
    api: Api, incident: str, database_url: str
) -> None:
    close(api, incident)
    assert api.as_("j.okafor").put(f"{BASE}/default", json={"years": 5}).status_code == 403
    changed = api.as_(ADMIN, admin=True).put(f"{BASE}/default", json={"years": 5})
    assert changed.status_code == 200
    assert changed.json()["default_years"] == 5
    assert changed.json()["closed"][0]["years"] == 2
    assert api.as_(ADMIN, admin=True).put(f"{BASE}/default", json={"years": 4}).status_code == 422

    engine = sa.create_engine(database_url)
    with engine.connect() as conn:
        rows = conn.execute(
            sa.text(
                "SELECT a.action, a.incident_id, p.username, a.after->>'value' FROM audit_log a "
                "JOIN principal p ON p.id = a.author_id WHERE a.entity_type = 'system_setting'"
            )
        ).all()
    engine.dispose()
    assert rows == [("create", None, ADMIN, "5")]


def test_reopening_clears_the_period_and_closing_again_sets_a_new_one(
    api: Api, incident: str
) -> None:
    close(api, incident)
    api.as_("j.okafor").post(f"/api/incidents/{incident}/status/reopen", json={"note": "Again"})
    assert admin_get(api).json()["closed"] == []
    assert close_from(api, incident, 3)["retention"]["years"] == 3


def test_purge_needs_an_admin_a_closed_incident_an_expired_period_and_the_typed_code(
    api: Api, incident: str, database_url: str
) -> None:
    assert purge(api, incident).status_code == 404  # still open: no closed Incident

    close(api, incident)
    assert purge(api, incident, user="j.okafor").status_code == 403
    early = purge(api, incident)
    assert early.status_code == 409
    assert "not expired" in early.json()["detail"]

    expire(database_url, incident)
    assert admin_get(api).json()["closed"][0]["purge"] == "eligible"
    wrong = purge(api, incident, "INC-0099")
    assert wrong.status_code == 422
    assert api.as_("j.okafor").get(f"/api/incidents/{incident}").status_code == 200


def test_purge_removes_everything_and_leaves_only_a_tombstone(
    api: Api, incident: str, database_url: str, tmp_path: Path
) -> None:
    ev = populate(api, incident, LOG)
    other = make_incident(api)  # INC-0002 stays untouched
    assert other == "INC-0002"
    upload(api, other, content=b"unrelated bytes")
    iid = incident_id(database_url, incident)
    assert rows_left(database_url, iid)
    close(api, incident)
    expire(database_url, incident)

    preview = admin_get(api, f"/incidents/{incident}/purge").json()
    assert preview["eligible"] is True
    assert (preview["evidence_items"], preview["evidence_bytes"]) == (1, len(LOG))
    counts = {c["label"]: c["count"] for c in preview["case_data"]}
    assert counts["Observations"] == 2
    assert counts["Relationships"] == 1
    assert counts["Findings"] == 1
    assert blob_path(tmp_path, LOG_SHA).exists()

    out = purge(api, incident)
    assert out.status_code == 200, out.text
    tomb = out.json()
    assert tomb["code"] == incident
    assert tomb["title"] == "Finance file-server intrusion"
    assert tomb["purged_by"] == ADMIN
    assert tomb["retention_set_by"] == "j.okafor"
    assert tomb["bytes_removed"] is True
    assert tomb["manifest"] == [
        {"code": ev, "sha256": LOG_SHA, "size_bytes": len(LOG), "stored": True}
    ]
    assert tomb["manifest_sha256"] == preview["manifest_sha256"]

    assert rows_left(database_url, iid) == {}
    assert not blob_path(tmp_path, LOG_SHA).exists()
    assert api.as_("j.okafor").get(f"/api/incidents/{incident}").status_code == 404
    assert api.as_("m.arden").get(f"/api/incidents/{other}/evidence").status_code == 200
    assert len(api.as_("m.arden").get(f"/api/incidents/{other}/evidence").json()) == 1

    overview = admin_get(api).json()
    assert [(r["code"], r["purge"]) for r in overview["closed"]] == [(incident, "purged")]
    assert overview["tombstones"][0]["code"] == incident
    assert admin_get(api, f"/incidents/{incident}/purge").status_code == 404

    engine = sa.create_engine(database_url)
    with engine.connect() as conn:
        audit = conn.execute(
            sa.text(
                "SELECT a.action, a.incident_id, p.username, a.after->>'code' FROM audit_log a "
                "JOIN principal p ON p.id = a.author_id "
                "WHERE a.entity_type = 'incident_tombstone' ORDER BY a.id"
            )
        ).all()
    engine.dispose()
    assert audit == [("create", None, ADMIN, incident), ("update", None, ADMIN, incident)]

    fresh = api.as_("j.okafor").post("/api/incidents", json={"title": "Next"})
    assert fresh.json()["code"] == "INC-0003"


def test_shared_bytes_survive_until_the_last_incident_holding_them_is_purged(
    api: Api, incident: str, database_url: str, tmp_path: Path
) -> None:
    other = make_incident(api)
    upload(api, incident)
    upload(api, other)
    for code in (incident, other):
        close(api, code)
        expire(database_url, code)

    assert purge(api, incident).status_code == 200
    assert blob_path(tmp_path, LOG_SHA).exists()
    assert purge(api, other).status_code == 200
    assert not blob_path(tmp_path, LOG_SHA).exists()


def test_a_purge_interrupted_before_the_bytes_go_is_finished_by_repeating_it(
    api: Api, incident: str, database_url: str, tmp_path: Path, monkeypatch: pytest.MonkeyPatch
) -> None:
    upload(api, incident)
    close(api, incident)
    expire(database_url, incident)

    real = FileBlobStore.delete

    def crash(self: FileBlobStore, sha256: str) -> None:
        raise RuntimeError("storage unavailable")

    monkeypatch.setattr(FileBlobStore, "delete", crash)
    with pytest.raises(RuntimeError):
        purge(api, incident)
    assert admin_get(api).json()["tombstones"][0]["bytes_removed"] is False
    assert blob_path(tmp_path, LOG_SHA).exists()

    monkeypatch.setattr(FileBlobStore, "delete", real)
    again = purge(api, incident)
    assert again.status_code == 200
    assert again.json()["bytes_removed"] is True
    assert not blob_path(tmp_path, LOG_SHA).exists()
    assert purge(api, incident).json() == again.json()


def test_purge_is_the_only_hard_delete(api: Api, incident: str, database_url: str) -> None:
    upload(api, incident)
    other = make_incident(api)
    upload(api, other)
    iid = incident_id(database_url, incident)
    engine = sa.create_engine(database_url)

    def refused(sql: str, purging: str | None = None, **params: str) -> bool:
        with engine.connect() as conn:
            if purging:
                conn.execute(
                    sa.text("SELECT set_config('imladris.purging', :v, true)"), {"v": purging}
                )
            try:
                conn.execute(sa.text(sql), params)
            except sa.exc.DBAPIError:
                return True
            return False

    other_id = incident_id(database_url, other)
    for sql in (
        "DELETE FROM evidence",
        "DELETE FROM custody_entry",
        "DELETE FROM audit_log",
        "UPDATE evidence SET title = 'x'",
        "UPDATE audit_log SET action = 'update'",
        "TRUNCATE evidence CASCADE",
    ):
        assert refused(sql), sql
    # permission is per Incident: purging INC-0001 may not touch INC-0002's rows
    assert refused("DELETE FROM audit_log WHERE incident_id = :other", iid, other=other_id)
    assert refused("DELETE FROM evidence WHERE incident_id = :other", iid, other=other_id)
    assert refused("UPDATE evidence SET title = 'x'", iid)
    assert refused("UPDATE audit_log SET action = 'update'", iid)
    # the setting alone is not enough: the Incident needs a tombstone first
    assert refused("DELETE FROM audit_log WHERE incident_id = :id", iid, id=iid)
    assert refused("DELETE FROM evidence WHERE incident_id = :id", iid, id=iid)
    engine.dispose()


def test_a_tombstone_cannot_be_deleted_or_rewritten(
    api: Api, incident: str, database_url: str
) -> None:
    close(api, incident)
    expire(database_url, incident)
    assert purge(api, incident).status_code == 200
    engine = sa.create_engine(database_url)
    for sql in ("DELETE FROM incident_tombstone", "UPDATE incident_tombstone SET title = 'x'"):
        with engine.connect() as conn, pytest.raises(sa.exc.DBAPIError):
            conn.execute(sa.text(sql))
    engine.dispose()


def test_the_migration_backfills_incidents_closed_before_retention_existed(
    api: Api, incident: str, database_url: str
) -> None:
    close(api, incident)
    source = (
        Path(__file__).parents[2]
        / "src/imladris/server/features/retention/migrations/retention_0001_retention_purge.py"
    ).read_text()
    backfill = "INSERT INTO retention_period" + source.split("INSERT INTO retention_period")[1]
    backfill = backfill.split(";")[0]
    engine = sa.create_engine(database_url)
    with engine.begin() as conn:
        conn.execute(sa.text("DELETE FROM retention_period"))
        conn.execute(sa.text(backfill))
    engine.dispose()

    [row] = admin_get(api).json()["closed"]
    assert (row["code"], row["years"], row["set_by"], row["purge"]) == (
        incident,
        2,
        "j.okafor",
        "not_yet",
    )
