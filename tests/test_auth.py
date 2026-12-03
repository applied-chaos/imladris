import pytest
from support import Api


def test_requests_without_a_token_are_refused(api: Api) -> None:
    response = api.client.get("/api/me")

    assert response.status_code == 401
    assert response.headers["www-authenticate"] == "Bearer"


@pytest.mark.parametrize(
    "token_args",
    [
        {"issuer": "https://elsewhere.test"},
        {"audience": "another-app"},
        {"expires_in": -60},
    ],
    ids=["wrong issuer", "wrong audience", "expired"],
)
def test_tokens_not_issued_for_imladris_are_refused(
    api: Api, token_args: dict[str, object]
) -> None:
    token = api.idp.token("j.okafor", **token_args)  # type: ignore[arg-type]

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
