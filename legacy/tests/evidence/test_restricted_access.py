import json
from pathlib import Path

from evidence_support import LOG, PROVENANCE, custody, upload
from restricted_support import restricted_evidence
from review_support import proposed_relationship
from support import Api

from imladris.server.config import Settings


def ev(incident: str, tail: str = "") -> str:
    return f"/api/incidents/{incident}/evidence/EV-001{tail}"


def members(incident: str, tail: str = "") -> str:
    return f"/api/incidents/{incident}/members{tail}"


def blob_count(settings: Settings) -> int:
    root = Path(settings.blob_store_url.removeprefix("file:"))
    return sum(1 for p in root.rglob("*") if p.is_file())


def test_a_removed_member_does_not_get_access_back_when_added_again(
    api: Api, incident: str
) -> None:
    restricted_evidence(api, incident, named=["r.lindqvist"])
    assert api.as_("r.lindqvist").get(ev(incident)).json()["view"] == "full"

    lead = api.as_("j.okafor")
    assert lead.delete(members(incident, "/r.lindqvist")).status_code == 204
    again = lead.post(members(incident), json={"username": "r.lindqvist", "role": "viewer"})
    assert again.status_code == 201

    assert api.as_("r.lindqvist").get(ev(incident)).json()["view"] == "restricted"
    assert api.as_("r.lindqvist").get(ev(incident, "/content")).status_code == 403


def test_removing_the_only_named_member_is_refused_until_someone_else_is_named(
    api: Api, incident: str
) -> None:
    restricted_evidence(api, incident, named=["m.arden"])
    lead = api.as_("j.okafor")

    refused = lead.delete(members(incident, "/m.arden"))

    assert refused.status_code == 409
    assert "EV-001" in refused.json()["detail"]
    assert api.as_("m.arden").get(ev(incident)).json()["view"] == "full"

    granted = api.as_("j.okafor").put(
        ev(incident, "/restriction"), json={"named_members": ["m.arden", "r.lindqvist"]}
    )
    assert granted.status_code == 200
    assert api.as_("j.okafor").delete(members(incident, "/m.arden")).status_code == 204
    assert api.as_("r.lindqvist").get(ev(incident, "/content")).content == b"restricted bytes"


def test_an_unnamed_lead_may_name_themselves_and_every_member_can_see_that_it_happened(
    api: Api, incident: str
) -> None:
    restricted_evidence(api, incident, named=["m.arden"])
    lead = api.as_("j.okafor")
    assert lead.get(ev(incident, "/content")).status_code == 403

    named = lead.put(ev(incident, "/restriction"), json={"named_members": ["m.arden", "j.okafor"]})
    again = lead.put(ev(incident, "/restriction"), json={"named_members": ["m.arden", "j.okafor"]})

    assert named.status_code == again.status_code == 200
    assert lead.get(ev(incident, "/content")).status_code == 200
    seen = custody(api, incident, user="r.lindqvist")
    assert [(e["action"], e["by"], e["detail"]) for e in seen] == [
        ("collected", "m.arden", "Collected from fw-edge-02 syslog export."),
        ("restriction_changed", "j.okafor", "A Lead who was not named added themselves."),
    ]
    assert "m.arden" not in json.dumps(seen[1])


def test_lifting_a_restriction_is_recorded_in_the_chain_of_custody_for_everyone(
    api: Api, incident: str
) -> None:
    restricted_evidence(api, incident, named=["m.arden"])
    lead = api.as_("j.okafor")

    assert lead.delete(ev(incident, "/restriction")).status_code == 200
    assert lead.delete(ev(incident, "/restriction")).status_code == 200

    (_, lifted) = custody(api, incident, user="r.lindqvist")
    assert lifted["action"] == "restriction_changed"
    assert lifted["detail"] == "Restriction lifted by a Lead who was not named."


def test_provenance_is_required_and_cannot_be_blank(api: Api, incident: str) -> None:
    base = {"title": "x", "type": "file", "collected_at": "2026-11-29T01:12:00Z"}
    post = api.as_("m.arden").post

    for fields in (base, {**base, "source_system": "fw", "collection_method": "  "}):
        response = post(
            f"/api/incidents/{incident}/evidence", data=fields, files={"file": ("a", LOG)}
        )
        assert response.status_code == 422
    registered = post(
        f"/api/incidents/{incident}/evidence/register",
        json={**base, "sha256": "a" * 64, "size_bytes": 1, "external_location": "vault"},
    )
    assert registered.status_code == 422
    assert api.as_("m.arden").get(f"/api/incidents/{incident}/evidence").json() == []
    ok = post(
        f"/api/incidents/{incident}/evidence",
        data={**base, **PROVENANCE},
        files={"file": ("a", LOG)},
    )
    assert ok.status_code == 201


def test_the_collected_entry_names_the_uploader_and_says_who_collected(
    api: Api, incident: str
) -> None:
    upload(api, incident, collected_by="j.okafor")

    (entry,) = custody(api, incident)
    assert entry["by"] == "m.arden"
    assert entry["detail"] == "Collected by j.okafor from fw-edge-02 syslog export."


def test_a_refused_upload_leaves_no_stored_bytes(
    api: Api, incident: str, settings: Settings
) -> None:
    response = api.as_("m.arden").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-29T01:12:00Z",
            "collected_by": "k.mensah",
            **PROVENANCE,
        },
        files={"file": ("a", LOG)},
    )

    assert response.status_code == 422
    assert blob_count(settings) == 0


def test_superseding_restricted_evidence_needs_access_to_it(api: Api, incident: str) -> None:
    restricted_evidence(api, incident, named=["m.arden"])

    response = api.as_("r.lindqvist").post(
        f"/api/incidents/{incident}/evidence",
        data={
            "title": "x",
            "type": "file",
            "collected_at": "2026-11-29T01:12:00Z",
            "supersedes": "EV-001",
            **PROVENANCE,
        },
        files={"file": ("a", b"other")},
    )

    assert response.status_code == 403
    assert len(api.as_("m.arden").get(f"/api/incidents/{incident}/evidence").json()) == 1


def test_a_claim_under_review_hides_restricted_evidence_from_a_lead_who_is_not_named(
    api: Api, incident: str
) -> None:
    code, _ = restricted_evidence(api, incident, named=["m.arden"])
    rl = proposed_relationship(api, incident, cites=code)

    named = api.as_("m.arden").get(f"/api/incidents/{incident}/review/{rl}")
    unnamed = api.as_("j.okafor").get(f"/api/incidents/{incident}/review/{rl}")

    assert "Memory capture of fs-fin-01" in named.text
    assert code in unnamed.text
    assert "Memory capture of fs-fin-01" not in unnamed.text
