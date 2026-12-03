from typing import Any

import sqlalchemy as sa
from merge_support import merge
from observations_support import HOST, create, evidence, link
from support import Api

from imladris.server.config import Settings
from imladris.server.features.observations.merge_registry import participants


def _pair(api: Api, incident: str) -> None:
    create(api, incident, HOST)
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.11"})
    create(api, incident, {"kind": "ip_address", "address": "10.20.4.12"})
    create(api, incident, {"kind": "network", "cidr": "10.20.4.0/24"})
    evidence(api, incident)


def _detail(api: Api, incident: str, code: str) -> Any:
    return api.as_("m.arden").get(f"/api/incidents/{incident}/observations/{code}").json()


def _edges(api: Api, incident: str, code: str) -> list[Any]:
    detail = _detail(api, incident, code)
    return [r for r in detail["outgoing"] + detail["incoming"] if r["type"] != "duplicate-of"]


def _reverse(api: Api, incident: str, code: str) -> None:
    [entry] = api.as_("m.arden").get(f"/api/incidents/{incident}/observations/{code}/merges").json()
    done = api.as_("m.arden").post(f"/api/incidents/{incident}/merges/{entry['id']}/reverse")
    assert done.status_code == 200, done.text


def test_participants_come_back_in_a_fixed_order_without_anyone_importing_them(api: Api) -> None:
    assert [p.name for p in participants()] == [
        "relationships",
        "references",
        "exposures",
        "verdicts",
        "reference_links",
        "citations",
        "events",
    ]


def test_observation_citations_move_to_the_survivor_and_back(api: Api, incident: str) -> None:
    _pair(api, incident)
    cited = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations/IP-002/citations",
        json={"evidence": "EV-001", "locator": "line 2"},
    )
    assert cited.status_code == 201, cited.text
    preview = (
        api.as_("m.arden")
        .get(f"/api/incidents/{incident}/observations/IP-002/merge-preview?into=IP-001")
        .json()
    )
    assert {m["name"]: m["count"] for m in preview["moves"]}["citations"] == 1

    done = merge(api, incident, "IP-002", "IP-001", resolutions={"address": "survivor"})
    assert done.status_code == 201, done.text
    survivor = _detail(api, incident, "IP-001")
    assert [c["locator"] for c in survivor["citations"]] == ["line 2"]

    _reverse(api, incident, "IP-001")
    assert _detail(api, incident, "IP-001")["citations"] == []
    assert len(_detail(api, incident, "IP-002")["citations"]) == 1


def test_a_merged_away_natural_key_stays_reserved_so_the_merge_stays_reversible(
    api: Api, incident: str
) -> None:
    _pair(api, incident)
    assert merge(api, incident, "IP-002", "IP-001", resolutions={"address": "survivor"}).is_success
    again = api.as_("m.arden").post(
        f"/api/incidents/{incident}/observations",
        json={"kind": "ip_address", "address": "10.20.4.12"},
    )
    assert again.status_code == 409
    _reverse(api, incident, "IP-001")


def test_a_relationship_the_survivor_already_has_is_dropped_not_duplicated(
    api: Api, incident: str
) -> None:
    _pair(api, incident)
    for source in ("IP-001", "IP-002"):
        status, body = link(
            api, incident, {"type": "belongs-to", "source": source, "target": "NW-001"}
        )
        assert status == 201, body
    assert merge(api, incident, "IP-002", "IP-001", resolutions={"address": "survivor"}).is_success
    assert len(_edges(api, incident, "IP-001")) == 1
    _reverse(api, incident, "IP-001")
    assert len(_edges(api, incident, "IP-002")) == 1
    assert len(_edges(api, incident, "IP-001")) == 1


def test_reversing_a_merge_made_before_a_participant_existed_does_not_crash(
    api: Api, incident: str, settings: Settings
) -> None:
    _pair(api, incident)
    assert merge(api, incident, "IP-002", "IP-001", resolutions={"address": "survivor"}).is_success
    engine = sa.create_engine(settings.database_url)
    with engine.begin() as conn:
        conn.execute(sa.text("UPDATE observation_merge SET moved = moved - 'events'"))
    engine.dispose()
    _reverse(api, incident, "IP-001")
