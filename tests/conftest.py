import json
import uuid
from collections.abc import Iterator
from pathlib import Path

import pytest
import sqlalchemy as sa
from cli_support import Cli
from evidence_support import make_incident
from fastapi.testclient import TestClient
from reference_data_support import BUNDLE
from support import ADMIN_GROUP, AUDIENCE, ISSUER, Api, Idp
from testcontainers.community.postgres import PostgresContainer

from imladris.server.app import create_app
from imladris.server.config import Settings
from imladris.server.migrate import upgrade

TEMPLATE_DB = "imladris_template"


@pytest.fixture(scope="session")
def postgres_url() -> Iterator[str]:
    with PostgresContainer("postgres:17-alpine", driver="psycopg") as pg:
        admin_url = pg.get_connection_url()
        admin = sa.create_engine(admin_url, isolation_level="AUTOCOMMIT")
        with admin.connect() as conn:
            conn.execute(sa.text(f"CREATE DATABASE {TEMPLATE_DB}"))
        template_url = sa.make_url(admin_url).set(database=TEMPLATE_DB)
        upgrade(template_url.render_as_string(hide_password=False))
        admin.dispose()
        yield admin_url


@pytest.fixture
def database_url(postgres_url: str) -> Iterator[str]:
    """A fresh, fully migrated database per test, cloned from the template."""
    name = f"t_{uuid.uuid4().hex}"
    admin = sa.create_engine(postgres_url, isolation_level="AUTOCOMMIT")
    with admin.connect() as conn:
        conn.execute(sa.text(f"CREATE DATABASE {name} TEMPLATE {TEMPLATE_DB}"))
    yield sa.make_url(postgres_url).set(database=name).render_as_string(hide_password=False)
    with admin.connect() as conn:
        conn.execute(sa.text(f"DROP DATABASE {name} WITH (FORCE)"))
    admin.dispose()


@pytest.fixture(scope="session")
def idp() -> Idp:
    return Idp()


@pytest.fixture
def settings(database_url: str, idp: Idp, tmp_path: Path) -> Settings:
    return Settings(
        blob_store_url=f"file:{tmp_path / 'blobs'}",
        database_url=database_url,
        oidc_issuer=ISSUER,
        oidc_audience=AUDIENCE,
        oidc_client_id="imladris-web",
        oidc_jwks=idp.jwks,
        oidc_admin_group=ADMIN_GROUP,
    )


@pytest.fixture
def api(settings: Settings, idp: Idp) -> Iterator[Api]:
    with TestClient(create_app(settings)) as client:
        yield Api(client, idp)


@pytest.fixture
def incident(api: Api) -> str:
    """INC-0001 with j.okafor Lead, m.arden Analyst, r.lindqvist Viewer."""
    return make_incident(api)


@pytest.fixture
def incident_cli(api: Api, tmp_path: Path) -> Cli:
    """INC-0001 with analyst m.arden, EV-001 and imported Reference Data, driven through the CLI."""
    api.sign_in("m.arden")
    api.sign_in("r.lindqvist")
    runner = Cli(api)
    runner("j.okafor", "incidents", "create", "Finance intrusion", "--member", "m.arden:analyst")
    bundle = tmp_path / "bundle.json"
    bundle.write_text(json.dumps(BUNDLE))
    runner("j.okafor", "reference-data", "import", str(bundle))
    log = tmp_path / "a.log"
    log.write_text("line1\nline2\n")
    runner(
        "m.arden",
        "evidence",
        "add",
        "INC-0001",
        str(log),
        "--title",
        "Log",
        "--source",
        "fw-edge-02",
        "--method",
        "Exported from the console",
    )
    return runner
