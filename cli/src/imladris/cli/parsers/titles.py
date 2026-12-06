import re

TITLE_LIMIT = 200


def clip_title(text: str, limit: int = TITLE_LIMIT) -> str:
    line = re.sub(r"\s+", " ", text).strip()
    if len(line) <= limit:
        return line
    room = limit - 1
    cut = line[:room].rsplit(" ", 1)[0] if " " in line[:room] else line[:room]
    return cut.rstrip(" ,;:") + "…"


def basename(path: str) -> str:
    return re.split(r"[\\/]", path.rstrip("\\/"))[-1] or path
