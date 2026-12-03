import json

import pytest
import sqlalchemy as sa
from evidence_support import LOG, LOG_SHA, upload
from support import Api

from imladris.server.config import Settings


def restricted_upload(api: Api, incident: str, named: list[str]) -> dict[str, object]:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "Memory capture of fs-fin-01",
            "type": "file",
            "collected_at": "2026-11-30T14:30:00Z",
            "restricted_to": named,
        },
        files={"file": ("mem.raw", LOG)},
    )
    assert response.status_code == 201, response.text
    body: dict[str, object] = response.json()
    return body


def test_a_member_who_is_not_named_sees_the_code_and_hash_but_not_the_content(
    api: Api, incident: str
) -> None:
    restricted_upload(api, incident, ["j.okafor"])

    seen = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/evidence/EV-001")

    assert seen.status_code == 200
    body = seen.json()
    assert body["view"] == "restricted"
    assert body["code"] == "EV-001"
    assert body["sha256"] == LOG_SHA
    assert body["size_bytes"] == len(LOG)
    assert "title" not in body
    assert "filename" not in body
    assert "description" not in body

    for path in ("content", "preview"):
        denied = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/evidence/EV-001/{path}")
        assert denied.status_code == 403


def ev(incident: str, tail: str = "") -> str:
    return f"/api/incidents/{incident}/evidence/EV-001{tail}"


def test_named_members_and_the_uploader_see_everything(api: Api, incident: str) -> None:
    restricted_upload(api, incident, ["j.okafor"])

    for who in ("m.arden", "j.okafor"):
        body = api.as_(who).get(ev(incident)).json()
        assert body["view"] == "full"
        assert body["restricted"] is True
        assert body["title"] == "Memory capture of fs-fin-01"
        assert body["named_members"] == ["j.okafor", "m.arden"]
    assert api.as_("j.okafor").get(ev(incident, "/content")).content == LOG


def test_restricting_to_someone_outside_the_incident_is_refused(api: Api, incident: str) -> None:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-30T14:30:00Z",
            "restricted_to": ["k.mensah"],
        },
        files={"file": ("a", LOG)},
    )

    assert response.status_code == 422
    assert api.as_("m.arden").get(f"/api/incidents/{incident}/evidence").json() == []


def test_the_list_mixes_full_and_restricted_views(api: Api, incident: str) -> None:
    upload(api, incident)
    restricted_upload(api, incident, ["m.arden"])

    views = {
        e["code"]: e["view"]
        for e in api.as_("r.lindqvist").get(f"/api/incidents/{incident}/evidence").json()
    }

    assert views == {"EV-001": "full", "EV-002": "restricted"}


def test_members_who_are_not_named_see_only_collection_in_the_chain_of_custody(
    api: Api, incident: str
) -> None:
    restricted_upload(api, incident, ["m.arden"])
    api.as_("m.arden").get(ev(incident, "/content"))
    api.as_("m.arden").post(ev(incident, "/verify"))

    outsider = api.as_("r.lindqvist").get(ev(incident, "/custody")).json()
    insider = api.as_("m.arden").get(ev(incident, "/custody")).json()

    assert [(e["number"], e["action"]) for e in outsider] == [(1, "collected")]
    assert [e["action"] for e in insider] == ["collected", "accessed", "verified"]


def test_a_non_named_member_cannot_verify_or_record_custody(api: Api, incident: str) -> None:
    restricted_upload(api, incident, ["m.arden"])

    assert api.as_("r.lindqvist").post(ev(incident, "/verify")).status_code == 403
    analyst_only = api.as_("j.okafor")
    assert analyst_only.post(ev(incident, "/verify")).status_code == 403
    assert (
        analyst_only.post(
            ev(incident, "/custody"), json={"action": "exported", "detail": "to counsel"}
        ).status_code
        == 403
    )


def put(api: Api, incident: str, user: str, named: list[str]):  # type: ignore[no-untyped-def]
    return api.as_(user).put(ev(incident, "/restriction"), json={"named_members": named})


def test_a_lead_restricts_existing_evidence_and_lifts_it_again(api: Api, incident: str) -> None:
    upload(api, incident)
    assert api.as_("r.lindqvist").get(ev(incident)).json()["view"] == "full"

    restricted = put(api, incident, "j.okafor", ["m.arden"])
    assert restricted.status_code == 200, restricted.text
    assert api.as_("r.lindqvist").get(ev(incident)).json()["view"] == "restricted"
    assert api.as_("j.okafor").get(ev(incident)).json()["named_members"] == ["m.arden"]

    lifted = api.as_("j.okafor").delete(ev(incident, "/restriction"))
    assert lifted.status_code == 200
    assert api.as_("r.lindqvist").get(ev(incident)).json()["view"] == "full"


def test_a_lead_who_is_not_named_manages_access_without_seeing_the_content(
    api: Api, incident: str
) -> None:
    restricted_upload(api, incident, ["m.arden"])

    seen = api.as_("j.okafor").get(ev(incident)).json()

    assert seen["view"] == "restricted"
    assert seen["named_members"] == ["m.arden"]
    assert seen["leads"] == ["j.okafor"]
    assert api.as_("j.okafor").get(ev(incident, "/content")).status_code == 403
    granted = put(api, incident, "j.okafor", ["m.arden", "r.lindqvist"])
    assert granted.json()["view"] == "restricted"
    assert api.as_("r.lindqvist").get(ev(incident, "/content")).content == LOG


def test_only_a_lead_changes_who_is_named(api: Api, incident: str) -> None:
    restricted_upload(api, incident, ["m.arden"])

    assert put(api, incident, "m.arden", ["m.arden"]).status_code == 403
    assert api.as_("m.arden").delete(ev(incident, "/restriction")).status_code == 403


@pytest.mark.parametrize("named", [[], ["k.mensah"], ["nobody"]])
def test_the_named_set_must_be_non_empty_incident_members(
    api: Api, incident: str, named: list[str]
) -> None:
    upload(api, incident)

    assert put(api, incident, "j.okafor", named).status_code == 422


def test_restricting_is_idempotent_and_never_alters_the_evidence_row(
    api: Api, incident: str, settings: Settings
) -> None:
    upload(api, incident)
    first = put(api, incident, "j.okafor", ["m.arden"])
    again = put(api, incident, "j.okafor", ["m.arden"])
    assert first.json() == again.json()
    assert api.as_("j.okafor").delete(ev(incident, "/restriction")).status_code == 200
    assert api.as_("j.okafor").delete(ev(incident, "/restriction")).status_code == 200

    engine = sa.create_engine(settings.database_url)
    with engine.connect() as conn:
        active = conn.execute(
            sa.text("SELECT count(*) FROM evidence_named_member WHERE deleted_at IS NULL")
        ).scalar()
    engine.dispose()
    assert active == 0


REDACTED = b"2026-11-28T02:13:07Z ACCEPT user=[removed] src=[removed]\n"


def redact(api: Api, incident: str, user: str, content: bytes = REDACTED):  # type: ignore[no-untyped-def]
    return api.as_(user).post(
        ev(incident, "/redactions"),
        data={
            "title": "Memory capture, redacted",
            "type": "file",
            "collected_at": "2026-11-30T15:48:00Z",
        },
        files={"file": ("mem-redacted.raw", content)},
    )


def test_redaction_makes_a_new_item_linked_to_the_original_and_leaves_it_unchanged(
    api: Api, incident: str
) -> None:
    restricted_upload(api, incident, ["j.okafor"])
    before = api.as_("m.arden").get(ev(incident)).json()

    made = redact(api, incident, "m.arden")

    assert made.status_code == 201, made.text
    copy = made.json()
    assert copy["code"] == "EV-002"
    assert copy["redacted_from"] == "EV-001"
    assert copy["restricted"] is False
    assert copy["sha256"] != before["sha256"]

    after = api.as_("m.arden").get(ev(incident)).json()
    assert after == {**before, "redacted_copies": ["EV-002"], "custody_entries": 2}
    assert api.as_("m.arden").get(ev(incident, "/content")).content == LOG

    outsider = api.as_("r.lindqvist")
    assert outsider.get(ev(incident)).json()["redacted_copies"] == ["EV-002"]
    opened = outsider.get(f"/api/incidents/{incident}/evidence/EV-002/content")
    assert opened.content == REDACTED


def test_redaction_is_recorded_in_the_originals_chain_of_custody(api: Api, incident: str) -> None:
    restricted_upload(api, incident, ["m.arden"])
    redact(api, incident, "m.arden")

    for who in ("m.arden", "r.lindqvist"):
        entries = api.as_(who).get(ev(incident, "/custody")).json()
        last = entries[-1]
        assert (last["action"], last["by"], last["detail"]) == (
            "redaction_created",
            "m.arden",
            "Produced EV-002.",
        )


def test_only_a_named_analyst_can_redact_and_the_bytes_must_differ(api: Api, incident: str) -> None:
    restricted_upload(api, incident, ["m.arden"])

    assert redact(api, incident, "j.okafor").status_code == 403
    assert redact(api, incident, "r.lindqvist").status_code == 403
    assert redact(api, incident, "m.arden", content=LOG).status_code == 422
    assert len(api.as_("m.arden").get(f"/api/incidents/{incident}/evidence").json()) == 1


def audit(api: Api, incident: str, user: str) -> list[dict]:  # type: ignore[type-arg]
    response = api.as_(user).get(f"/api/incidents/{incident}/audit")
    assert response.status_code == 200
    entries: list[dict] = response.json()  # type: ignore[type-arg]
    return entries


def test_the_audit_log_does_not_leak_restricted_content_to_members_who_are_not_named(
    api: Api, incident: str
) -> None:
    upload(api, incident, title="Public log")
    restricted_upload(api, incident, ["m.arden"])
    put(api, incident, "j.okafor", ["m.arden"])  # EV-001 restricted after the fact

    outsider = json.dumps(audit(api, incident, "r.lindqvist"))
    named = json.dumps(audit(api, incident, "m.arden"))

    for secret in ("Public log", "Memory capture of fs-fin-01", "mem.raw", "vpn-auth.log"):
        assert secret not in outsider
        assert secret in named
    assert LOG_SHA in outsider
    assert "EV-001" in outsider


def test_the_member_list_tells_a_lead_which_restricted_evidence_names_each_member(
    api: Api, incident: str
) -> None:
    restricted_upload(api, incident, ["j.okafor"])

    members = api.as_("j.okafor").get(f"/api/incidents/{incident}/members").json()

    named = {m["username"]: m["restricted_evidence"] for m in members}
    assert named["j.okafor"] == ["EV-001"]
    assert named["m.arden"] == ["EV-001"]
    assert named["r.lindqvist"] == []


def test_the_member_list_shows_a_non_lead_only_their_own_restricted_access(
    api: Api, incident: str
) -> None:
    restricted_upload(api, incident, ["j.okafor"])

    members = api.as_("m.arden").get(f"/api/incidents/{incident}/members").json()

    named = {m["username"]: m["restricted_evidence"] for m in members}
    assert named["m.arden"] == ["EV-001"]
    assert named["j.okafor"] == []
