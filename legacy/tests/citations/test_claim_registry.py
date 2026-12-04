import re
from typing import get_args

import sqlalchemy as sa

from imladris.server.features.citations.claims import CLAIM_KINDS
from imladris.server.features.citations.models import ClaimType
from imladris.server.features.findings.schemas import Kind
from imladris.server.features.review.kinds import REVIEWABLE
from imladris.server.features.review.models import ReviewKind


def check_values(database_url: str, constraint: str) -> set[str]:
    engine = sa.create_engine(database_url)
    with engine.connect() as conn:
        definition = conn.scalar(
            sa.text("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = :n"),
            {"n": constraint},
        )
    engine.dispose()
    return set(re.findall(r"'([a-z_]+)'", str(definition)))


def test_registry_has_one_descriptor_per_claim_type() -> None:
    assert sorted(k.claim_type for k in CLAIM_KINDS) == sorted(ClaimType)


def test_every_review_kind_is_a_registered_claim_type() -> None:
    assert set(REVIEWABLE) == set(ReviewKind)


def test_node_kinds_are_the_review_kinds_and_evidence() -> None:
    assert set(get_args(Kind)) == {*ReviewKind, "evidence"}


def test_database_checks_follow_the_enums(database_url: str) -> None:
    assert check_values(database_url, "citation_claim_type_check") == set(ClaimType)
    assert check_values(database_url, "claim_review_claim_kind_check") == set(ReviewKind)
