import time
from collections.abc import Callable
from dataclasses import dataclass
from datetime import UTC, datetime, timedelta
from typing import Any

import httpx

CLI_CLIENT_ID = "0198a4e0-0000-7000-8000-00000000c11e"
DEVICE_GRANT = "urn:ietf:params:oauth:grant-type:device_code"


class OAuthError(Exception):
    """The server refused a device or refresh grant."""


@dataclass(frozen=True)
class DeviceCode:
    device_code: str
    user_code: str
    verification_uri: str
    interval: float


@dataclass(frozen=True)
class Tokens:
    access_token: str
    refresh_token: str | None
    expires_at: datetime


def _tokens(body: dict[str, Any]) -> Tokens:
    return Tokens(
        access_token=body["access_token"],
        refresh_token=body.get("refresh_token"),
        expires_at=datetime.now(UTC) + timedelta(seconds=int(body["expires_in"])),
    )


def request_device_code(http: httpx.Client) -> DeviceCode:
    response = http.post("/oauth/device/code", data={"client_id": CLI_CLIENT_ID, "scope": ""})
    if response.is_error:
        raise OAuthError(f"The server refused the sign-in request ({response.status_code}).")
    body = response.json()
    return DeviceCode(
        device_code=body["device_code"],
        user_code=body["user_code"],
        verification_uri=body.get("verification_uri_complete") or body["verification_uri"],
        interval=float(body.get("interval", 5)),
    )


def await_tokens(
    http: httpx.Client, device: DeviceCode, sleep: Callable[[float], None] = time.sleep
) -> Tokens:
    interval = device.interval
    while True:
        sleep(interval)
        response = http.post(
            "/oauth/token",
            data={
                "grant_type": DEVICE_GRANT,
                "device_code": device.device_code,
                "client_id": CLI_CLIENT_ID,
            },
        )
        body: dict[str, Any] = response.json()
        if response.is_success:
            return _tokens(body)
        match body.get("error"):
            case "authorization_pending":
                continue
            case "slow_down":
                interval += 5
            case error:
                raise OAuthError(f"Sign-in failed: {error}")


def refresh_tokens(http: httpx.Client, refresh_token: str) -> Tokens | None:
    """New tokens, or None when the server no longer accepts the refresh token."""
    response = http.post(
        "/oauth/token",
        data={
            "grant_type": "refresh_token",
            "refresh_token": refresh_token,
            "client_id": CLI_CLIENT_ID,
        },
    )
    return _tokens(response.json()) if response.is_success else None
