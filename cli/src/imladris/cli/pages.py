from typing import Any

from imladris.cli.client import Api


def all_rows(api: Api, path: str, params: dict[str, str] | None = None) -> list[dict[str, Any]]:
    """Every row of a cursor-paged list endpoint (`{data, next_cursor}`), following the cursor."""
    rows: list[dict[str, Any]] = []
    params = dict(params or {})
    while True:
        page = api.get(path, params=params)
        rows.extend(page["data"])
        if page["next_cursor"] is None:
            return rows
        params["cursor"] = page["next_cursor"]
