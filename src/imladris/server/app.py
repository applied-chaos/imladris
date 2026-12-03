from collections.abc import AsyncIterator
from contextlib import asynccontextmanager
from pathlib import Path

import sqlalchemy as sa
from fastapi import APIRouter, FastAPI, HTTPException, status
from fastapi.responses import FileResponse, JSONResponse
from fastapi.staticfiles import StaticFiles
from pydantic import BaseModel

from imladris.server import features
from imladris.server.auth import OidcVerifier
from imladris.server.blobs import make_blob_store
from imladris.server.config import Settings
from imladris.server.db import make_sessionmaker


class ClientConfig(BaseModel):
    oidc_issuer: str
    oidc_client_id: str
    oidc_audience: str


def create_app(settings: Settings | None = None) -> FastAPI:
    settings = settings or Settings()
    sessions = make_sessionmaker(settings.database_url)

    @asynccontextmanager
    async def lifespan(_app: FastAPI) -> AsyncIterator[None]:
        yield
        sessions.kw["bind"].dispose()

    app = FastAPI(
        lifespan=lifespan,
        title="imladris",
        summary="Incident Case Record API",
        version="1",
        openapi_url="/api/openapi.json",
        docs_url="/api/docs",
        redoc_url=None,
    )
    app.state.settings = settings
    app.state.sessionmaker = sessions
    app.state.verifier = OidcVerifier(settings)
    app.state.blobs = make_blob_store(settings)

    @app.get("/healthz", include_in_schema=False)
    def healthz() -> JSONResponse:
        try:
            with sessions() as session:
                session.execute(sa.text("SELECT 1"))
        except sa.exc.OperationalError:
            return JSONResponse({"status": "unavailable"}, status.HTTP_503_SERVICE_UNAVAILABLE)
        return JSONResponse({"status": "ok"})

    api = APIRouter(prefix="/api")

    @api.get("/config", tags=["session"])
    def client_config() -> ClientConfig:
        """Public OIDC settings the web UI and CLI need to sign in."""
        return ClientConfig(
            oidc_issuer=settings.oidc_issuer,
            oidc_client_id=settings.oidc_client_id,
            oidc_audience=settings.oidc_audience,
        )

    features.load_models()
    features.install_hooks()
    for router in features.routers():
        api.include_router(router)
    app.include_router(api)
    if settings.web_dir is not None:
        _serve_web(app, settings.web_dir)
    return app


def _serve_web(app: FastAPI, web_dir: Path) -> None:
    for name in ("static", "assets"):
        app.mount(f"/{name}", StaticFiles(directory=web_dir / name), name=name)

    @app.get("/{path:path}", include_in_schema=False)
    def spa(path: str) -> FileResponse:
        if path == "api" or path.startswith("api/"):
            raise HTTPException(status.HTTP_404_NOT_FOUND)
        return FileResponse(web_dir / "index.html")
