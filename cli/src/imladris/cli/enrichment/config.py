"""Enrichment Agent settings: keys, enabled sources and thresholds, held on this machine only."""

import os
from dataclasses import dataclass, field
from pathlib import Path
from typing import Any

import yaml

from imladris.cli.enrichment.sources import DEFAULT_THRESHOLDS, NVD, NVD_DEFAULTS, SOURCES


class ConfigError(Exception):
    pass


@dataclass(frozen=True)
class SourceSettings:
    enabled: bool
    key: str | None


@dataclass(frozen=True)
class Config:
    sources: dict[str, SourceSettings]
    thresholds: dict[str, dict[str, Any]] = field(default_factory=dict)


def config_path() -> Path:
    base = os.environ.get("XDG_CONFIG_HOME") or str(Path.home() / ".config")
    return Path(base) / "imladris" / "enrichment.yaml"


def parse(text: str) -> Config:
    raw = yaml.safe_load(text) if text.strip() else {}
    if not isinstance(raw, dict):
        raise ConfigError("The enrichment config must be a mapping")
    given = raw.get("sources") or {}
    thresholds = raw.get("thresholds") or {}
    for name in [*given, *thresholds]:
        if name not in SOURCES and name != NVD:
            raise ConfigError(f"Unknown source {name!r}; known: {', '.join([*SOURCES, NVD])}")
    sources = {}
    for name, source in SOURCES.items():
        entry = given.get(name) or {}
        key = entry.get("key")
        sources[name] = SourceSettings(
            bool(entry.get("enabled", source.default_enabled)), key and str(key)
        )
    nvd = given.get(NVD) or {}
    sources[NVD] = SourceSettings(
        bool(nvd.get("enabled", True)), nvd.get("key") and str(nvd["key"])
    )
    merged = {}
    for name, defaults in {**DEFAULT_THRESHOLDS, NVD: NVD_DEFAULTS}.items():
        override = thresholds.get(name) or {}
        unknown = set(override) - set(defaults)
        if unknown:
            raise ConfigError(f"Unknown threshold for {name}: {', '.join(sorted(unknown))}")
        merged[name] = {**defaults, **override}
    return Config(sources, merged)


def load(path: Path | None) -> Config:
    target = path or config_path()
    try:
        return parse(target.read_text())
    except FileNotFoundError:
        if path is not None:
            raise ConfigError(f"No config at {path}") from None
        return parse("")
