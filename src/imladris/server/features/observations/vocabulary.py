from dataclasses import dataclass

from imladris.server.features.observations.models import Kind

Pair = tuple[Kind, Kind]


@dataclass(frozen=True)
class RelationshipType:
    """A Relationship type and the (source, target) kinds it may join; `None` means any pair."""

    name: str
    description: str
    pairs: frozenset[Pair] | None

    def allows(self, source: Kind, target: Kind) -> bool:
        return self.pairs is None or (source, target) in self.pairs


def _same_kind() -> frozenset[Pair]:
    return frozenset((k, k) for k in Kind)


_TYPES = [
    RelationshipType(
        "resolves-to",
        "A Domain Name resolves to an IP Address (STIX)",
        frozenset({(Kind.DOMAIN_NAME, Kind.IP_ADDRESS)}),
    ),
    RelationshipType(
        "belongs-to",
        "An IP Address is a member of a Network (STIX)",
        frozenset({(Kind.IP_ADDRESS, Kind.NETWORK)}),
    ),
    RelationshipType(
        "communicates-with",
        "Network traffic between two parties (STIX)",
        frozenset(
            {
                (Kind.HOST, Kind.HOST),
                (Kind.HOST, Kind.IP_ADDRESS),
                (Kind.HOST, Kind.DOMAIN_NAME),
                (Kind.IP_ADDRESS, Kind.IP_ADDRESS),
            }
        ),
    ),
    RelationshipType(
        "assigned-to",
        "An IP Address is held by a Host during the validity window",
        frozenset({(Kind.IP_ADDRESS, Kind.HOST)}),
    ),
    RelationshipType("found-on", "A File was found on a Host", frozenset({(Kind.FILE, Kind.HOST)})),
    RelationshipType(
        "derived-from", "One record was derived from another of the same kind (STIX)", _same_kind()
    ),
    RelationshipType(
        "duplicate-of",
        "Both records describe the same thing (STIX); recorded by Merge",
        _same_kind(),
    ),
    RelationshipType("related-to", "Any record is related to any other (STIX)", None),
]

RELATIONSHIP_TYPES: dict[str, RelationshipType] = {t.name: t for t in _TYPES}
