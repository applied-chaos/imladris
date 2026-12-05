"""Enrichment Agent settings: keys, enabled sources and thresholds, held on this machine only."""

import os
from dataclasses import dataclass, field, fields
from pathlib import Path
from typing import Any

import yaml

from imladris.cli.enrichment.sources import DEFAULT_THRESHOLDS, NVD, SOURCES, NvdThresholds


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
    nvd: NvdThresholds = field(default_factory=NvdThresholds)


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
    default_enabled = {name: source.default_enabled for name, source in SOURCES.items()}
    default_enabled[NVD] = True
    sources = {}
    for name, enabled in default_enabled.items():
        entry = given.get(name) or {}
        key = entry.get("key")
        sources[name] = SourceSettings(bool(entry.get("enabled", enabled)), key and str(key))
    merged = {}
    for name, defaults in DEFAULT_THRESHOLDS.items():
        override = thresholds.get(name) or {}
        _refuse_unknown(name, override, defaults)
        merged[name] = {**defaults, **override}
    override = thresholds.get(NVD) or {}
    _refuse_unknown(NVD, override, [f.name for f in fields(NvdThresholds)])
    return Config(sources, merged, NvdThresholds(**override))


def _refuse_unknown(name: str, override: Any, known: Any) -> None:
    unknown = set(override) - set(known)
    if unknown:
        raise ConfigError(f"Unknown threshold for {name}: {', '.join(sorted(unknown))}")


def load(path: Path | None) -> Config:
    target = path or config_path()
    try:
        return parse(target.read_text())
    except FileNotFoundError:
        if path is not None:
            raise ConfigError(f"No config at {path}") from None
        return parse("")
