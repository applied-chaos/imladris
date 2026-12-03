"""Feature packages, discovered at start-up; each may hold models, api.router, migrations/."""

import importlib
import pkgutil
from collections.abc import Iterator
from pathlib import Path
from types import ModuleType

from fastapi import APIRouter


def feature_names() -> list[str]:
    return sorted(m.name for m in pkgutil.iter_modules(__path__) if m.ispkg)


def optional_module(module: str) -> ModuleType | None:
    try:
        return importlib.import_module(module)
    except ModuleNotFoundError as exc:
        if exc.name != module:
            raise
        return None


def load_models() -> None:
    for name in feature_names():
        optional_module(f"{__name__}.{name}.models")


def feature_modules(name: str) -> Iterator[ModuleType]:
    """The `<feature>.<name>` module of every feature that has one."""
    for feature in feature_names():
        module = optional_module(f"{__name__}.{feature}.{name}")
        if module is not None:
            yield module


def install_hooks() -> None:
    """Call `install()` in each feature's optional `hooks` module; safe to repeat."""
    for name in feature_names():
        hooks = optional_module(f"{__name__}.{name}.hooks")
        if hooks is not None:
            hooks.install()


def routers() -> Iterator[APIRouter]:
    for name in feature_names():
        api = optional_module(f"{__name__}.{name}.api")
        if api is not None:
            yield api.router


def migration_dirs() -> list[str]:
    root = Path(__file__).parent
    return [str(d) for name in feature_names() if (d := root / name / "migrations").is_dir()]
