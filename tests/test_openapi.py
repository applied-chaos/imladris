from pathlib import Path

from imladris.server.openapi import spec

PUBLISHED = Path(__file__).parents[1] / "openapi.json"


def test_published_openapi_spec_matches_the_api() -> None:
    assert PUBLISHED.read_text() == spec(), "Run `make openapi` and commit the result"
