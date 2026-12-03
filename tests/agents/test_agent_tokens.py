import sqlalchemy as sa
from agents_support import as_agent, in_days, issue_token
from support import Api

from imladris.server.config import Settings


def test_lead_issues_token_tied_to_agent_issuer_and_incident(api: Api, incident: str) -> None:
    t = issue_token(api, incident)

    assert t["token"].startswith("imt_")
    assert (t["agent"], t["issued_by"], t["incidents"]) == (
        "agent:triage-bot",
        "j.okafor",
        [incident],
    )
    assert t["scopes"] == ["read", "propose"]
    [listed] = api.as_("r.lindqvist").get(f"/api/incidents/{incident}/agent-tokens").json()
    assert listed["id"] == t["id"]
    assert "token" not in listed
    assert listed["last_used_at"] is None


def test_agent_acts_as_its_own_author_within_permitted_incidents(api: Api, incident: str) -> None:
    t = issue_token(api, incident)

    agent = as_agent(api, t["token"])
    me = agent.get("/api/me").json()
    assert (me["username"], me["kind"]) == ("agent:triage-bot", "agent")
    created = agent.post(f"/api/incidents/{incident}/findings", json={"statement": "Spray"})
    assert created.status_code == 201
    audit = api.as_("j.okafor").get(f"/api/incidents/{incident}/audit").json()
    assert any(e["author"] == "agent:triage-bot" for e in audit)
    [listed] = api.as_("j.okafor").get(f"/api/incidents/{incident}/agent-tokens").json()
    assert listed["last_used_at"] is not None


def test_agent_cannot_reach_other_incidents_or_lead_actions(api: Api, incident: str) -> None:
    other = api.as_("j.okafor").post("/api/incidents", json={"title": "Other"}).json()["code"]
    t = issue_token(api, incident)
    agent = as_agent(api, t["token"])

    assert agent.get(f"/api/incidents/{other}/findings").status_code == 404
    assert agent.post("/api/incidents", json={"title": "x"}).status_code == 403
    assert agent.get(f"/api/incidents/{incident}/agent-tokens").status_code == 200
    denied = agent.post(
        f"/api/incidents/{incident}/agent-tokens",
        json={"agent": "agent:other", "expires_at": in_days(5)},
    )
    assert denied.status_code == 403


def test_token_can_span_several_incidents_the_issuer_leads(api: Api, incident: str) -> None:
    other = api.as_("j.okafor").post("/api/incidents", json={"title": "Other"}).json()["code"]
    t = issue_token(api, incident, incidents=[other])

    assert sorted(t["incidents"]) == sorted([incident, other])
    assert as_agent(api, t["token"]).get(f"/api/incidents/{other}/findings").status_code == 200
    stranger = api.as_("m.arden").post("/api/incidents", json={"title": "Not led"}).json()["code"]
    denied = api.as_("j.okafor").post(
        f"/api/incidents/{incident}/agent-tokens",
        json={"agent": "agent:x", "expires_at": in_days(5), "incidents": [stranger]},
    )
    assert denied.status_code == 404


def test_read_scope_alone_cannot_write(api: Api, incident: str) -> None:
    t = issue_token(api, incident, scopes=["read"])
    agent = as_agent(api, t["token"])

    assert agent.get(f"/api/incidents/{incident}/findings").status_code == 200
    assert (
        agent.post(f"/api/incidents/{incident}/findings", json={"statement": "x"}).status_code
        == 403
    )


def test_analysts_issue_tokens_viewers_cannot_and_expiry_is_bounded(
    api: Api, incident: str
) -> None:
    body = {"agent": "agent:triage-bot", "expires_at": in_days(30)}
    url = f"/api/incidents/{incident}/agent-tokens"

    assert api.as_("r.lindqvist").post(url, json=body).status_code == 403
    assert api.as_("m.arden").post(url, json=body).status_code == 201
    too_long = api.as_("j.okafor").post(url, json={**body, "expires_at": in_days(91)})
    assert too_long.status_code == 422
    past = api.as_("j.okafor").post(url, json={**body, "expires_at": in_days(-1)})
    assert past.status_code == 422
    bad_name = api.as_("j.okafor").post(url, json={**body, "agent": "triage bot"})
    assert bad_name.status_code == 422


def test_an_agent_cannot_issue_tokens(api: Api, incident: str) -> None:
    t = issue_token(api, incident)
    agent = as_agent(api, t["token"])

    denied = agent.post(
        f"/api/incidents/{incident}/agent-tokens",
        json={"agent": "agent:other", "expires_at": in_days(5)},
    )

    assert denied.status_code == 403


def test_an_analyst_spans_only_incidents_where_they_are_at_least_analyst(
    api: Api, incident: str
) -> None:
    def second_incident(title: str, role: str) -> dict[str, str]:
        made = api.as_("j.okafor").post(
            "/api/incidents",
            json={"title": title, "members": [{"username": "m.arden", "role": role}]},
        )
        out: dict[str, str] = made.json()
        return out

    analyst_in = second_incident("Second", "analyst")
    viewer_in = second_incident("Third", "viewer")
    url = f"/api/incidents/{incident}/agent-tokens"
    body = {"agent": "agent:triage-bot", "expires_at": in_days(30)}

    ok = api.as_("m.arden").post(url, json={**body, "incidents": [analyst_in["code"]]})
    refused = api.as_("m.arden").post(url, json={**body, "incidents": [viewer_in["code"]]})

    assert ok.status_code == 201, ok.text
    assert refused.status_code == 403


def test_an_analyst_revokes_their_own_tokens_but_not_a_leads(api: Api, incident: str) -> None:
    mine = issue_token(api, incident, user="m.arden", agent="agent:mine")
    leads = issue_token(api, incident, agent="agent:leads")
    base = f"/api/incidents/{incident}/agent-tokens"

    assert api.as_("m.arden").delete(f"{base}/{leads['id']}").status_code == 403
    assert api.as_("m.arden").delete(f"{base}/{mine['id']}").status_code == 204
    assert api.as_("j.okafor").delete(f"{base}/{leads['id']}").status_code == 204


def test_revoked_and_expired_tokens_stop_working(
    api: Api, incident: str, settings: Settings
) -> None:
    revoked = issue_token(api, incident)
    expiring = issue_token(api, incident, agent="agent:edr-import")

    gone = api.as_("j.okafor").delete(f"/api/incidents/{incident}/agent-tokens/{revoked['id']}")
    assert gone.status_code == 204
    assert as_agent(api, revoked["token"]).get("/api/me").status_code == 401

    engine = sa.create_engine(settings.database_url)
    with engine.begin() as conn:
        conn.execute(
            sa.text(
                "UPDATE agent_token SET expires_at = now() - interval '1 minute' WHERE id = :i"
            ),
            {"i": expiring["id"]},
        )
    engine.dispose()
    assert as_agent(api, expiring["token"]).get("/api/me").status_code == 401
    assert as_agent(api, "imt_nonsense").get("/api/me").status_code == 401
    remaining = api.as_("j.okafor").get(f"/api/incidents/{incident}/agent-tokens").json()
    assert [r["id"] for r in remaining] == [expiring["id"]]
    assert remaining[0]["expired"] is True
