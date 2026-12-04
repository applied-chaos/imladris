from typing import Any

from support import Api


def merge(
    api: Api,
    incident: str,
    absorbed: str,
    into: str,
    *,
    resolutions: dict[str, str] | None = None,
    citations: list[dict[str, Any]] | None = None,
    user: str = "m.arden",
) -> Any:
    return api.as_(user).post(
        f"/api/incidents/{incident}/observations/{absorbed}/merge",
        json={
            "into": into,
            "resolutions": resolutions or {},
            "citations": citations if citations is not None else [{"evidence": "EV-001"}],
        },
    )
