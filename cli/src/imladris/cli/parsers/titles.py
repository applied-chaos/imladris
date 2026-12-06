"""Event titles: one plain-text line of at most 200 characters, as the Import Bundle requires."""

import re

TITLE_LIMIT = 200


def clip_title(text: str, limit: int = TITLE_LIMIT) -> str:
    """Collapse whitespace and cut on a word boundary, adding an ellipsis, when too long."""
    line = re.sub(r"\s+", " ", text).strip()
    if len(line) <= limit:
        return line
    room = limit - 1
    cut = line[:room].rsplit(" ", 1)[0] if " " in line[:room] else line[:room]
    return cut.rstrip(" ,;:") + "…"


def leaf(path: str) -> str:
    """The file name of a Windows or POSIX path."""
    return re.split(r"[\\/]", path.rstrip("\\/"))[-1] or path
