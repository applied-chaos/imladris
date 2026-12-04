import ast
from pathlib import Path

import imladris.cli


def test_cli_is_a_pure_api_client() -> None:
    root = Path(imladris.cli.__file__).parent
    imported: set[str] = set()
    for path in root.rglob("*.py"):
        for node in ast.walk(ast.parse(path.read_text())):
            if isinstance(node, ast.ImportFrom) and node.module:
                imported.add(node.module)
            elif isinstance(node, ast.Import):
                imported.update(a.name for a in node.names)

    assert not {m for m in imported if m.startswith("imladris.server")}
