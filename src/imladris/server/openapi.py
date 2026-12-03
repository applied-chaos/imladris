import json
import sys

from imladris.server.app import create_app
from imladris.server.config import Settings


def spec() -> str:
    """The API's OpenAPI document, built without a database or identity provider."""
    settings = Settings(
        database_url="postgresql+psycopg://unused/unused",
        oidc_issuer="https://issuer.invalid",
        oidc_audience="imladris",
        oidc_client_id="imladris",
    )
    return json.dumps(create_app(settings).openapi(), indent=2, sort_keys=True) + "\n"


if __name__ == "__main__":
    sys.stdout.write(spec())
