import json
from typing import Any

import sqlalchemy as sa
from support import Api

from imladris.server.config import Settings

BUNDLE: dict[str, Any] = {
    "type": "bundle",
    "id": "bundle--1",
    "objects": [
        {
            "type": "attack-pattern",
            "id": "attack-pattern--1",
            "name": "Password Spraying",
            "description": "Try one password against many accounts.",
            "external_references": [{"source_name": "mitre-attack", "external_id": "T1110.003"}],
            "kill_chain_phases": [
                {"kill_chain_name": "mitre-attack", "phase_name": "credential-access"}
            ],
            "x_mitre_platforms": ["Windows", "Linux"],
        },
        {
            "type": "attack-pattern",
            "id": "attack-pattern--2",
            "name": "Exfiltration to Cloud Storage",
            "external_references": [{"source_name": "mitre-attack", "external_id": "T1567.002"}],
        },
        {
            "type": "attack-pattern",
            "id": "attack-pattern--3",
            "name": "Old technique",
            "x_mitre_deprecated": True,
            "external_references": [{"source_name": "mitre-attack", "external_id": "T1000"}],
        },
        {
            "type": "intrusion-set",
            "id": "intrusion-set--1",
            "name": "Grey Heron",
            "aliases": ["Grey Heron", "HERON-7"],
            "primary_motivation": "Financial",
            "external_references": [{"source_name": "mitre-attack", "external_id": "G9001"}],
        },
        {
            "type": "vulnerability",
            "id": "vulnerability--1",
            "name": "CVE-2020-0796",
            "description": "SMBv3 compression remote code execution",
            "external_references": [{"source_name": "cve", "external_id": "CVE-2020-0796"}],
        },
        {
            "type": "relationship",
            "id": "relationship--1",
            "relationship_type": "uses",
            "source_ref": "intrusion-set--1",
            "target_ref": "attack-pattern--1",
        },
        {"type": "identity", "id": "identity--1", "name": "ignored"},
    ],
}


def load(api: Api, user: str = "j.okafor", bundle: dict[str, Any] | None = None) -> dict[str, Any]:
    response = api.as_(user).post(
        "/api/reference-data/import",
        files={"file": ("bundle.json", json.dumps(bundle or BUNDLE).encode())},
    )
    assert response.status_code == 200, response.text
    out: dict[str, Any] = response.json()
    return out


def make_agent(settings: Settings, username: str) -> None:
    """Turn a signed-in principal into an agent."""
    engine = sa.create_engine(settings.database_url)
    with engine.begin() as conn:
        conn.execute(
            sa.text("UPDATE principal SET kind = 'agent' WHERE username = :u"), {"u": username}
        )
    engine.dispose()
