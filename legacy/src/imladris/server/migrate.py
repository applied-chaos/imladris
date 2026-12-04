from pathlib import Path

from alembic import command
from alembic.config import Config

from imladris.server import features

_HERE = Path(__file__).parent


def alembic_config(database_url: str) -> Config:
    """Alembic config with one version location per feature, so each feature is its own branch."""
    cfg = Config()
    cfg.set_main_option("script_location", str(_HERE / "migrations"))
    locations = [str(_HERE / "migrations" / "versions"), *features.migration_dirs()]
    cfg.set_main_option("version_locations", " ".join(locations))
    cfg.set_main_option("path_separator", "space")
    cfg.attributes["database_url"] = database_url
    return cfg


def upgrade(database_url: str) -> None:
    command.upgrade(alembic_config(database_url), "heads")
