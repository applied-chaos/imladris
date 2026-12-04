from importlib.metadata import PackageNotFoundError, version
from typing import Any


def _version() -> str:
    try:
        return version("imladris")
    except PackageNotFoundError:
        return "unknown"


def parser_header(
    name: str, *, options: dict[str, Any] | None = None, mapping_sha256: str | None = None
) -> dict[str, Any]:
    """The bundle header's `parser` block: which tool, version and settings produced a bundle."""
    header: dict[str, Any] = {"name": name, "version": _version()}
    if options:
        header["options"] = options
    if mapping_sha256:
        header["mapping_sha256"] = mapping_sha256
    return header
