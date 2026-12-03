import uuid
from collections.abc import Callable
from typing import Any

import pytest
import sqlalchemy as sa
from agents_support import as_agent, issue_token
from sqlalchemy.orm import Session
from support import Api, Idp

from imladris.server.audit import set_author
from imladris.server.auth import Principal, PrincipalKind, ensure_principal


def test_requests_without_a_token_are_refused(api: Api) -> None:
    response = api.client.get("/api/me")

    assert response.status_code == 401
    assert response.headers["www-authenticate"] == "Bearer"


@pytest.mark.parametrize(
    "mint",
    [
        lambda idp: idp.token("j.okafor", issuer="https://elsewhere.test"),
        lambda idp: idp.token("j.okafor", audience="another-app"),
        lambda idp: idp.token("j.okafor", expires_in=-60),
    ],
    ids=["wrong issuer", "wrong audience", "expired"],
)
def test_tokens_not_issued_for_imladris_are_refused(api: Api, mint: Callable[[Idp], str]) -> None:
    token = mint(api.idp)

    response = api.client.get("/api/me", headers={"Authorization": f"Bearer {token}"})

    assert response.status_code == 401


def test_signed_in_human_is_known_by_their_oidc_username(api: Api) -> None:
    me = api.as_("j.okafor").get("/api/me").json()

    assert me == {
        "username": "j.okafor",
        "display_name": "j.okafor",
        "kind": "human",
        "is_admin": False,
    }


def test_admin_group_membership_makes_an_admin(api: Api) -> None:
    me = api.as_("k.mensah", admin=True).get("/api/me").json()

    assert me["is_admin"] is True


def test_principals_who_have_signed_in_can_be_found_by_name(api: Api) -> None:
    api.sign_in("m.arden", "s.patel", "m.okoro")

    found = api.as_("j.okafor").get("/api/principals", params={"q": "m."}).json()

    assert [p["username"] for p in found] == ["m.arden", "m.okoro"]


def test_a_renamed_oidc_user_keeps_their_account_under_the_new_username(api: Api) -> None:
    assert api.as_("old.name", subject="sub-1").get("/api/me").status_code == 200

    me = api.as_("new.name", subject="sub-1").get("/api/me")

    assert me.json()["username"] == "new.name"


def test_an_oidc_username_taken_by_someone_else_is_a_clear_refusal(api: Api) -> None:
    api.sign_in("taken")
    assert api.as_("old.name", subject="sub-1").get("/api/me").status_code == 200

    response = api.as_("taken", subject="sub-1").get("/api/me")

    assert response.status_code == 409
    assert "taken" in response.json()["detail"]


def test_agent_tokens_cannot_search_people(api: Api, incident: str) -> None:
    api.sign_in("m.arden")
    token = issue_token(api, incident)["token"]

    response = as_agent(api, token).get("/api/principals", params={"q": "m."})

    assert response.status_code == 403


def test_people_search_does_not_reveal_admin_status(api: Api) -> None:
    api.as_("k.mensah", admin=True).get("/api/me")

    found = api.as_("j.okafor").get("/api/principals", params={"q": "k."}).json()

    assert found == [{"username": "k.mensah", "display_name": "k.mensah", "kind": "human"}]


def test_client_config_publishes_the_oidc_issuer_without_sign_in(api: Api) -> None:
    config = api.client.get("/api/config").json()

    assert config == {
        "oidc_issuer": "https://idp.test",
        "oidc_client_id": "imladris-web",
        "oidc_audience": "imladris",
    }


def test_openapi_spec_is_published(api: Api) -> None:
    spec = api.client.get("/api/openapi.json").json()

    assert "/api/incidents" in spec["paths"]
    assert "/api/incidents/{incident_code}/members" in spec["paths"]


def test_ensure_principal_returns_the_row_a_concurrent_request_just_created(
    database_url: str, monkeypatch: pytest.MonkeyPatch
) -> None:
    engine = sa.create_engine(database_url)
    with Session(engine) as session:
        winner = Principal(
            id=uuid.uuid4(), kind=PrincipalKind.AGENT, username="agent:bot", display_name="bot"
        )
        set_author(session, winner.id)
        session.add(winner)
        session.commit()
        real = session.scalar
        lookups: list[object] = []

        def stale_first(statement: Any) -> Any:
            lookups.append(statement)
            return None if len(lookups) == 1 else real(statement)

        monkeypatch.setattr(session, "scalar", stale_first)
        loser = Principal(
            id=uuid.uuid4(), kind=PrincipalKind.AGENT, username="agent:bot", display_name="bot"
        )
        set_author(session, loser.id)

        assert ensure_principal(session, loser).id == winner.id
    engine.dispose()
