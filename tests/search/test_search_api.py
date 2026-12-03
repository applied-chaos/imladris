from typing import Any

from evidence_support import LOG_SHA, upload
from observations_support import HOST, create
from restricted_support import restricted_evidence
from support import Api


def search(api: Api, incident: str, q: str, user: str = "r.lindqvist") -> list[dict[str, Any]]:
    response = api.as_(user).get(f"/api/incidents/{incident}/search", params={"q": q})
    assert response.status_code == 200, response.text
    hits: list[dict[str, Any]] = response.json()["hits"]
    return hits


def test_hits_across_record_types_jump_to_the_record_page(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    upload(api, incident, title="VPN authentication log")

    host = search(api, incident, "fs-fin")
    assert host == [
        {
            "kind": "observation",
            "code": "HO-001",
            "title": "fs-fin-01",
            "path": f"/incidents/{incident}/observations/HO-001",
        }
    ]
    ev = search(api, incident, "vpn auth")
    assert [(h["kind"], h["code"], h["title"]) for h in ev] == [
        ("evidence", "EV-001", "VPN authentication log")
    ]
    assert ev[0]["path"] == f"/incidents/{incident}/evidence/EV-001"


def test_codes_match_case_insensitively_and_wildcards_are_literal(api: Api, incident: str) -> None:
    create(api, incident, HOST)

    assert [h["code"] for h in search(api, incident, "ho-0")] == ["HO-001"]
    assert search(api, incident, "%") == []
    assert search(api, incident, "   ") == []


def test_an_unrestricted_evidence_hash_prefix_finds_the_evidence(api: Api, incident: str) -> None:
    upload(api, incident)

    hits = search(api, incident, LOG_SHA[:10])

    assert [h["code"] for h in hits] == ["EV-001"]


def test_restricted_evidence_title_and_hash_are_not_searchable_by_others(
    api: Api, incident: str
) -> None:
    code, sha = restricted_evidence(api, incident, ["j.okafor"])

    assert search(api, incident, "Memory capture") == []
    assert search(api, incident, sha[:10]) == []
    by_code = search(api, incident, code)
    assert by_code == [
        {
            "kind": "evidence",
            "code": code,
            "title": None,
            "path": f"/incidents/{incident}/evidence/{code}",
        }
    ]
    named = search(api, incident, "Memory capture", user="j.okafor")
    assert [(h["code"], h["title"]) for h in named] == [(code, "Memory capture of fs-fin-01")]


def test_non_members_get_404(api: Api, incident: str) -> None:
    response = api.as_("k.mensah", admin=True).get(
        f"/api/incidents/{incident}/search", params={"q": "x"}
    )
    assert response.status_code == 404
