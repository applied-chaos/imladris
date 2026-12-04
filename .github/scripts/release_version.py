"""Validate a release version against the tag rules: semver, stable from main, RC from develop or main."""

import argparse
import re
import subprocess
import sys

SEMVER = re.compile(
    r"^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)"
    r"(?:-((?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*)(?:\.(?:0|[1-9]\d*|\d*[a-zA-Z-][0-9a-zA-Z-]*))*))?"
    r"(?:\+[0-9a-zA-Z-]+(?:\.[0-9a-zA-Z-]+)*)?$"
)
RC = re.compile(r"^rc\.(0|[1-9]\d*)$")


class Invalid(Exception):
    pass


def parse(version: str) -> tuple[tuple[int, int, int], tuple[str, ...]]:
    match = SEMVER.match(version)
    if not match:
        raise Invalid(f"{version} is not a semantic version (X.Y.Z or X.Y.Z-rc.N)")
    core = (int(match[1]), int(match[2]), int(match[3]))
    pre = tuple(match[4].split(".")) if match[4] else ()
    return core, pre


def key(version: str) -> tuple[tuple[int, int, int], int, tuple[tuple[int, int | str], ...]]:
    core, pre = parse(version)
    # Semver precedence: a pre-release sorts before its release; numeric identifiers sort before text.
    ids = tuple((0, int(p)) if p.isdigit() else (1, p) for p in pre)
    return core, 0 if pre else 1, ids


def pep440(version: str) -> str:
    """The Python package version for a release: X.Y.Z-rc.N becomes X.Y.ZrcN."""
    (major, minor, patch), pre = parse(version)
    suffix = f"rc{pre[1]}" if pre else ""
    return f"{major}.{minor}.{patch}{suffix}"


def check(version: str, branches: set[str], existing: list[str]) -> bool:
    """Return whether the version is a pre-release; raise Invalid when a rule is broken."""
    _, pre = parse(version)
    prerelease = bool(pre)
    if prerelease and not RC.match(".".join(pre)):
        raise Invalid(f"{version}: pre-releases are release candidates, X.Y.Z-rc.N")
    if not prerelease and "main" not in branches:
        raise Invalid(f"{version}: a release must be a commit on main")
    if prerelease and not branches & {"main", "develop"}:
        raise Invalid(f"{version}: a release candidate must be a commit on develop or main")
    others = [v for v in existing if v != version and SEMVER.match(v)]
    if others and key(version) <= key(max(others, key=key)):
        raise Invalid(f"{version} is not newer than {max(others, key=key)}")
    return prerelease


def branches_containing(sha: str) -> set[str]:
    out = subprocess.run(
        ["git", "branch", "-r", "--contains", sha, "--format=%(refname:lstrip=3)"],
        check=True, capture_output=True, text=True,
    ).stdout
    return {line.strip() for line in out.splitlines() if line.strip()}


def tags() -> list[str]:
    out = subprocess.run(["git", "tag", "--list", "v*"], check=True, capture_output=True, text=True).stdout
    return [t.removeprefix("v") for t in out.split()]


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("version")
    parser.add_argument("sha")
    parser.add_argument("--new", action="store_true", help="the tag must not exist yet")
    args = parser.parse_args()
    version = args.version.removeprefix("v")
    existing = tags()
    try:
        if args.new and version in existing:
            raise Invalid(f"v{version} already exists")
        prerelease = check(version, branches_containing(args.sha), existing)
    except Invalid as error:
        print(f"::error::{error}")
        return 1
    print(f"version={version}")
    print(f"python_version={pep440(version)}")
    print(f"prerelease={'true' if prerelease else 'false'}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
