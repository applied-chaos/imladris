import typer

from imladris.cli.output import emit, state

app = typer.Typer(name="auth", help="Who you are signed in as", no_args_is_help=True)


@app.command()
def whoami(ctx: typer.Context) -> None:
    """Show who you are signed in as."""
    st = state(ctx)
    me = st.api.get("/me")
    emit(
        st,
        me,
        lambda m: (
            f"{m['username']} ({m['display_name']})"
            + (" Agent" if m.get("kind") == "agent" else "")
            + (" Admin" if m["is_admin"] else "")
        ),
    )
