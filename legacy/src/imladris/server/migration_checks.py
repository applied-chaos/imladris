from collections.abc import Sequence

from alembic import op


def set_in_check(table: str, column: str, values: Sequence[str]) -> None:
    """Replace `<table>_<column>_check` with `column IN (values)`. Pass the revision's own
    literal list: a migration must not follow the enum as it changes later."""
    name = f"{table}_{column}_check"
    listed = ", ".join(f"'{v}'" for v in values)
    op.execute(f"""
        ALTER TABLE {table} DROP CONSTRAINT {name};
        ALTER TABLE {table} ADD CONSTRAINT {name} CHECK ({column} IN ({listed}));
    """)
