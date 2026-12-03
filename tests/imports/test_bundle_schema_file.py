from pathlib import Path

from imladris.server.features.imports.bundle import schema_text

PUBLISHED = Path(__file__).parents[2] / "import-bundle.schema.json"


def test_published_bundle_schema_matches_the_server() -> None:
    assert PUBLISHED.read_text() == schema_text(), "Run `make openapi` and commit the result"
