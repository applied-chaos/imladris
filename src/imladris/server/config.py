from pathlib import Path

from pydantic import Field
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Server settings, read from `IMLADRIS_*` environment variables."""

    model_config = SettingsConfigDict(env_prefix="IMLADRIS_", frozen=True)

    database_url: str = Field(description="SQLAlchemy URL, e.g. postgresql+psycopg://…")
    oidc_issuer: str = Field(description="OIDC issuer URL; tokens must carry this `iss`")
    oidc_audience: str = Field(description="Required `aud` of access tokens")
    oidc_client_id: str = Field(description="Public OIDC client id used by the web UI and CLI")
    oidc_jwks: str | None = Field(
        default=None,
        description="Static JWKS JSON; when unset, keys are fetched from the issuer's discovery",
    )
    oidc_username_claim: str = "preferred_username"
    oidc_groups_claim: str = "groups"
    oidc_admin_group: str = Field(
        default="imladris-admins", description="Group whose members are Admins"
    )
    blob_store_url: str = Field(
        default="file:var/evidence",
        description="Evidence content store: `file:<directory>` or `s3://<bucket>[/<prefix>]`",
    )
    blob_store_s3_endpoint: str | None = Field(
        default=None, description="Endpoint URL of an S3-compatible service such as MinIO"
    )
    web_dir: Path | None = Field(
        default=None,
        description="Built web UI (Vite `dist`); when set, the server serves it beside `/api`",
    )
