"""Feature modules. Each subpackage may provide `models`, `api` (with `router`) and `migrations/`.

They are discovered at start-up; adding a feature never requires editing a shared registry.
"""

import importlib
import pkgutil
from collections.abc import Iterator
from pathlib import Path
from types import ModuleType

from fastapi import APIRouter


def feature_names() -> list[str]:
    return sorted(m.name for m in pkgutil.iter_modules(__path__) if m.ispkg)


def _optional(module: str) -> ModuleType | None:
    try:
        return importlib.import_module(module)
    except ModuleNotFoundError as exc:
        if exc.name != module:
            raise
        return None


def load_models() -> None:
    for name in feature_names():
        _optional(f"{__name__}.{name}.models")


def routers() -> Iterator[APIRouter]:
    for name in feature_names():
        api = _optional(f"{__name__}.{name}.api")
        if api is not None:
            yield api.router


def migration_dirs() -> list[str]:
    root = Path(__file__).parent
    return [str(d) for name in feature_names() if (d := root / name / "migrations").is_dir()]
