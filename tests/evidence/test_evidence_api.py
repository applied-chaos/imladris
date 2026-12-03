import hashlib
from pathlib import Path

import pytest
import sqlalchemy as sa
from support import Api

from imladris.server.config import Settings

LOG = b"2026-11-28T02:13:07Z ACCEPT user=svc_backup src=185.220.101.47\n" * 3
LOG_SHA = hashlib.sha256(LOG).hexdigest()


@pytest.fixture
def incident(api: Api) -> str:
    """INC-0001: j.okafor Lead, m.arden Analyst, r.lindqvist Viewer."""
    api.sign_in("m.arden", "r.lindqvist", "k.mensah")
    response = api.as_("j.okafor").post(
        "/api/incidents",
        json={
            "title": "Finance file-server intrusion",
            "members": [
                {"username": "m.arden", "role": "analyst"},
                {"username": "r.lindqvist", "role": "viewer"},
            ],
        },
    )
    code: str = response.json()["code"]
    return code


def upload(
    api: Api,
    incident: str,
    *,
    user: str = "m.arden",
    content: bytes = LOG,
    filename: str = "vpn-auth.log",
    **fields: str,
) -> dict[str, object]:
    data = {
        "title": "VPN authentication log",
        "type": "log_extract",
        "source_system": "fw-edge-02 syslog export",
        "collection_method": "Exported from the appliance console",
        "collected_at": "2026-11-29T01:12:00Z",
        **fields,
    }
    response = api.as_(user).post(
        f"/api/incidents/{incident}/evidence", data=data, files={"file": (filename, content)}
    )
    assert response.status_code == 201, response.text
    body: dict[str, object] = response.json()
    return body


def test_upload_stores_the_bytes_under_their_sha256_and_returns_them_intact(
    api: Api, incident: str
) -> None:
    ev = upload(api, incident)

    assert ev["code"] == "EV-001"
    assert ev["sha256"] == LOG_SHA
    assert ev["size_bytes"] == len(LOG)
    assert ev["filename"] == "vpn-auth.log"
    assert ev["storage"] == "stored"
    assert ev["collected_by"] == "m.arden"
    assert ev["saved_by"] == "m.arden"

    content = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/evidence/EV-001/content")
    assert content.status_code == 200
    assert content.content == LOG
    assert content.headers["content-disposition"].startswith("attachment")
    assert content.headers["x-content-type-options"] == "nosniff"


def blob_files(settings: Settings) -> list[Path]:
    root = Path(settings.blob_store_url.removeprefix("file:"))
    return [p for p in root.rglob("*") if p.is_file()]


def custody(api: Api, incident: str, code: str = "EV-001", user: str = "m.arden") -> list[dict]:  # type: ignore[type-arg]
    response = api.as_(user).get(f"/api/incidents/{incident}/evidence/{code}/custody")
    assert response.status_code == 200
    entries: list[dict] = response.json()  # type: ignore[type-arg]
    return entries


def test_identical_content_is_stored_once_but_each_upload_is_its_own_evidence(
    api: Api, incident: str, settings: Settings
) -> None:
    first = upload(api, incident)
    second = upload(api, incident, title="Second copy")

    assert (first["code"], second["code"]) == ("EV-001", "EV-002")
    assert first["sha256"] == second["sha256"]
    assert len(blob_files(settings)) == 1


def test_a_client_hash_that_matches_is_recorded_as_verified_on_collection(
    api: Api, incident: str
) -> None:
    upload(api, incident, sha256=LOG_SHA)

    (entry,) = custody(api, incident)
    assert (entry["number"], entry["action"], entry["by"]) == (1, "collected", "m.arden")
    assert entry["hash_verified"] is True


def test_a_client_hash_that_does_not_match_saves_nothing(
    api: Api, incident: str, settings: Settings
) -> None:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-29T01:12:00Z",
            "sha256": "0" * 64,
        },
        files={"file": ("a.log", LOG)},
    )

    assert response.status_code == 422
    assert api.as_("m.arden").get(f"/api/incidents/{incident}/evidence").json() == []
    assert blob_files(settings) == []


def test_upload_without_a_client_hash_is_collected_but_not_marked_verified(
    api: Api, incident: str
) -> None:
    upload(api, incident)

    assert custody(api, incident)[0]["hash_verified"] is False


def test_provenance_is_recorded_and_the_collector_may_be_someone_else(
    api: Api, incident: str
) -> None:
    ev = upload(api, incident, collected_by="j.okafor", description="Pulled after containment")

    assert ev["collected_by"] == "j.okafor"
    assert ev["saved_by"] == "m.arden"
    assert ev["source_system"] == "fw-edge-02 syslog export"
    assert ev["collection_method"] == "Exported from the appliance console"
    assert str(ev["collected_at"]).startswith("2026-11-29T01:12:00")
    assert custody(api, incident)[0]["by"] == "j.okafor"


def test_the_collector_must_be_a_member_of_the_incident(api: Api, incident: str) -> None:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-29T01:12:00Z",
            "collected_by": "k.mensah",
        },
        files={"file": ("a.log", LOG)},
    )

    assert response.status_code == 422


def test_collected_at_needs_a_timezone(api: Api, incident: str) -> None:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={"title": "x", "type": "file", "collected_at": "2026-11-29T01:12:00"},
        files={"file": ("a.log", LOG)},
    )

    assert response.status_code == 422


def test_a_large_item_is_registered_by_hash_and_location_without_content(
    api: Api, incident: str, settings: Settings
) -> None:
    sha = "ab" * 32
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence/register",
        json={
            "title": "fs-fin-01 memory image",
            "type": "file",
            "collected_at": "2026-11-29T04:50:00Z",
            "collected_by": "j.okafor",
            "sha256": sha,
            "size_bytes": 16 * 1024**3,
            "external_location": "sealed drive 7",
            "filename": "fs-fin-01.mem",
        },
    )

    assert response.status_code == 201, response.text
    ev = response.json()
    assert (ev["storage"], ev["external_location"], ev["sha256"]) == (
        "external",
        "sealed drive 7",
        sha,
    )
    assert blob_files(settings) == []
    content = api.as_("m.arden").get(f"/api/incidents/{incident}/evidence/EV-001/content")
    assert content.status_code == 409
    assert "sealed drive 7" in content.json()["detail"]
    entry = custody(api, incident)[0]
    assert entry["hash_verified"] is False
    assert "sealed drive 7" in entry["detail"]


@pytest.mark.parametrize("sha", ["xyz", "AB" * 31, "0" * 63])
def test_registering_needs_a_real_sha256(api: Api, incident: str, sha: str) -> None:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence/register",
        json={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-29T04:50:00Z",
            "sha256": sha,
            "size_bytes": 1,
            "external_location": "drive",
        },
    )

    assert response.status_code == 422


def test_evidence_has_no_way_to_be_edited_or_removed(api: Api, incident: str) -> None:
    upload(api, incident)
    analyst = api.as_("m.arden")
    url = f"/api/incidents/{incident}/evidence/EV-001"

    assert analyst.patch(url, json={"title": "new"}).status_code == 405
    assert analyst.put(url, json={"title": "new"}).status_code == 405
    assert analyst.delete(url).status_code == 405
    assert analyst.get(url).json()["title"] == "VPN authentication log"


def test_the_database_refuses_to_change_or_delete_evidence_and_custody(
    api: Api, incident: str, settings: Settings
) -> None:
    upload(api, incident)
    engine = sa.create_engine(settings.database_url)
    statements = [
        "UPDATE evidence SET title = 'tampered'",
        "DELETE FROM evidence",
        "TRUNCATE evidence CASCADE",
        "UPDATE custody_entry SET detail = 'tampered'",
        "DELETE FROM custody_entry",
        "TRUNCATE custody_entry",
    ]
    for statement in statements:
        with engine.begin() as conn, pytest.raises(sa.exc.DBAPIError, match="immutable"):
            conn.execute(sa.text(statement))
    engine.dispose()


def test_a_new_item_supersedes_an_older_one_which_stays_on_record(api: Api, incident: str) -> None:
    upload(api, incident, title="Partial extract", content=b"partial\n")
    new = upload(api, incident, title="Full export", supersedes="EV-001")

    assert new["supersedes"] == "EV-001"
    old = api.as_("m.arden").get(f"/api/incidents/{incident}/evidence/EV-001").json()
    assert old["superseded_by"] == ["EV-002"]
    assert old["title"] == "Partial extract"
    assert old["supersedes"] is None


def test_supersession_must_name_evidence_in_the_same_incident(api: Api, incident: str) -> None:
    other = api.as_("j.okafor").post("/api/incidents", json={"title": "Other"}).json()["code"]
    upload(api, other, user="j.okafor")

    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-29T01:12:00Z",
            "supersedes": "EV-001",
        },
        files={"file": ("a.log", LOG)},
    )

    assert response.status_code == 422


def test_downloading_appends_an_access_entry_by_the_reader(api: Api, incident: str) -> None:
    upload(api, incident)
    api.as_("r.lindqvist").get(f"/api/incidents/{incident}/evidence/EV-001/content")

    entries = custody(api, incident)
    assert [(e["number"], e["action"], e["by"]) for e in entries] == [
        (1, "collected", "m.arden"),
        (2, "accessed", "r.lindqvist"),
    ]


def test_transfers_and_exports_are_appended_with_a_reason(api: Api, incident: str) -> None:
    upload(api, incident)
    url = f"/api/incidents/{incident}/evidence/EV-001/custody"

    transferred = api.as_("m.arden").post(
        url, json={"action": "transferred", "detail": "Handed to Legal", "sha256": LOG_SHA}
    )
    api.as_("j.okafor").post(url, json={"action": "exported", "detail": "Regulator pack"})

    assert transferred.status_code == 201
    entries = custody(api, incident)
    assert [(e["action"], e["by"], e["hash_verified"]) for e in entries[1:]] == [
        ("transferred", "m.arden", True),
        ("exported", "j.okafor", False),
    ]
    assert entries[1]["detail"] == "Handed to Legal"


def test_a_transfer_with_the_wrong_hash_is_refused_and_not_recorded(
    api: Api, incident: str
) -> None:
    upload(api, incident)
    url = f"/api/incidents/{incident}/evidence/EV-001/custody"

    response = api.as_("m.arden").post(
        url, json={"action": "transferred", "detail": "x", "sha256": "1" * 64}
    )

    assert response.status_code == 422
    assert len(custody(api, incident)) == 1


@pytest.mark.parametrize("action", ["collected", "accessed", "verified"])
def test_only_transfers_and_exports_can_be_recorded_by_hand(
    api: Api, incident: str, action: str
) -> None:
    upload(api, incident)

    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence/EV-001/custody",
        json={"action": action, "detail": "x"},
    )

    assert response.status_code == 422


def test_roles_gate_evidence_and_non_members_cannot_tell_it_exists(api: Api, incident: str) -> None:
    upload(api, incident)
    base = f"/api/incidents/{incident}/evidence"

    viewer = api.as_("r.lindqvist")
    assert viewer.get(base).status_code == 200
    assert viewer.get(f"{base}/EV-001").status_code == 200
    assert (
        viewer.post(
            base,
            data={"title": "x", "type": "file", "collected_at": "2026-11-29T01:12:00Z"},
            files={"file": ("a", b"a")},
        ).status_code
        == 403
    )
    assert (
        viewer.post(
            f"{base}/EV-001/custody", json={"action": "exported", "detail": "x"}
        ).status_code
        == 403
    )

    outsider = api.as_("k.mensah", admin=True)
    for path in (base, f"{base}/EV-001", f"{base}/EV-001/content", f"{base}/EV-001/custody"):
        assert outsider.get(path).status_code == 404


def test_the_list_filters_by_type_and_collector_newest_first(api: Api, incident: str) -> None:
    upload(api, incident, title="a", type="log_extract")
    upload(api, incident, title="b", type="screenshot", collected_by="j.okafor")
    upload(api, incident, title="c", type="log_extract", collected_by="j.okafor")
    listing = api.as_("m.arden").get

    def codes(query: str) -> list[str]:
        return [e["code"] for e in listing(f"/api/incidents/{incident}/evidence{query}").json()]

    assert codes("") == ["EV-003", "EV-002", "EV-001"]
    assert codes("?type=log_extract") == ["EV-003", "EV-001"]
    assert codes("?collected_by=j.okafor") == ["EV-003", "EV-002"]
    assert codes("?type=log_extract&collected_by=j.okafor") == ["EV-003"]


def test_verify_rehashes_the_stored_bytes_and_notices_tampering(
    api: Api, incident: str, settings: Settings
) -> None:
    upload(api, incident)
    url = f"/api/incidents/{incident}/evidence/EV-001/verify"

    ok = api.as_("m.arden").post(url).json()
    assert (ok["matches"], ok["sha256"]) == (True, LOG_SHA)

    (blob,) = blob_files(settings)
    blob.chmod(0o640)
    blob.write_bytes(b"tampered")
    bad = api.as_("m.arden").post(url).json()
    assert bad["matches"] is False

    assert [(e["action"], e["hash_verified"]) for e in custody(api, incident)[1:]] == [
        ("verified", True),
        ("verified", False),
    ]


def test_preview_returns_a_window_of_text_lines_and_is_logged_as_access(
    api: Api, incident: str
) -> None:
    body = "".join(f"line {n}\n" for n in range(1, 11)).encode()
    upload(api, incident, content=body)

    preview = api.as_("m.arden").get(
        f"/api/incidents/{incident}/evidence/EV-001/preview", params={"start": 4, "count": 3}
    )

    assert preview.json() == {
        "filename": "vpn-auth.log",
        "start": 4,
        "lines": ["line 4", "line 5", "line 6"],
        "total_lines": 10,
    }
    assert custody(api, incident)[-1]["detail"] == "Opened content preview."


def test_binary_content_has_no_text_preview(api: Api, incident: str) -> None:
    upload(api, incident, content=b"MZ\x90\x00\x03\x00", filename="rclone.exe")

    response = api.as_("m.arden").get(f"/api/incidents/{incident}/evidence/EV-001/preview")

    assert response.status_code == 415
    assert len(custody(api, incident)) == 1


def test_the_uploaded_filename_is_reduced_to_its_base_name(api: Api, incident: str) -> None:
    ev = upload(api, incident, filename="..\\..\\evil/../vpn.log")

    assert ev["filename"] == "vpn.log"
