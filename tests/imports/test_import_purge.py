from evidence_support import upload
from imports_support import bundle, comms, event, host, importer, ip, send
from retention_support import close, expire, incident_id, purge, rows_left
from support import Api


def test_purge_removes_imports_and_their_record_memberships(
    api: Api, incident: str, database_url: str
) -> None:
    ev = str(upload(api, incident, content=b"a")["code"])
    send(
        importer(api, incident),
        incident,
        bundle(host(), ip(), {**comms(), "citations": [{"evidence": ev}]}, event()),
    )
    iid = incident_id(database_url, incident)
    assert {"import_batch", "import_record"} <= set(rows_left(database_url, iid))
    close(api, incident)
    expire(database_url, incident)

    preview = (
        api.as_("k.mensah", admin=True)
        .get(f"/api/admin/retention/incidents/{incident}/purge")
        .json()
    )

    assert {c["label"]: c["count"] for c in preview["case_data"]}["Imports"] == 1
    assert purge(api, incident).status_code == 200
    assert rows_left(database_url, iid) == {}
