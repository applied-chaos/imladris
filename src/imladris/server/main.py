import json
import uuid
from pathlib import Path
from typing import Annotated

import sqlalchemy as sa
import typer
import uvicorn
from sqlalchemy.orm import sessionmaker

from imladris.server.audit import set_author
from imladris.server.auth import Principal, PrincipalKind
from imladris.server.config import Settings
from imladris.server.features.reference_data.importer import BundleError, load_bundle
from imladris.server.migrate import upgrade

SYSTEM_USER = "system:reference-loader"

cli = typer.Typer(help="imladris API server", no_args_is_help=True)


@cli.command()
def migrate() -> None:
    """Apply all pending database migrations."""
    upgrade(Settings().database_url)


@cli.command("load-reference")
def load_reference(
    file: Annotated[Path, typer.Argument(exists=True, dir_okay=False, help="STIX 2.1 bundle")],
) -> None:
    """Load an offline STIX bundle (MITRE ATT&CK, CVEs) into Reference Data. Idempotent."""
    settings = Settings()
    engine = sa.create_engine(settings.database_url)
    factory = sessionmaker(engine, expire_on_commit=False)
    try:
        bundle = json.loads(file.read_text(encoding="utf-8"))
        with factory() as session:
            system = session.scalar(sa.select(Principal).where(Principal.username == SYSTEM_USER))
            if system is None:
                system = Principal(
                    id=uuid.uuid4(),
                    kind=PrincipalKind.HUMAN,
                    username=SYSTEM_USER,
                    display_name="Reference Data loader",
                )
                set_author(session, system.id)
                session.add(system)
                session.flush()
            set_author(session, system.id)
            counts, skipped = load_bundle(session, bundle, file.name)
            session.commit()
    except (json.JSONDecodeError, BundleError) as exc:
        typer.echo(f"Not a usable bundle: {exc}", err=True)
        raise typer.Exit(1) from exc
    finally:
        engine.dispose()
    changed = ", ".join(f"{n} {k}" for k, n in counts.items() if n) or "nothing new"
    typer.echo(f"Loaded {file.name}: {changed} ({skipped} skipped)")


@cli.command()
def serve(
    host: Annotated[str, typer.Option()] = "127.0.0.1",
    port: Annotated[int, typer.Option()] = 8000,
    reload: Annotated[bool, typer.Option()] = False,
) -> None:
    """Run the API server."""
    uvicorn.run("imladris.server.app:create_app", factory=True, host=host, port=port, reload=reload)


def main() -> None:
    cli()
