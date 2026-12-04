# Existing rows stay accepted: a claim with no claim_review row is accepted.


from imladris.server.migration_checks import set_in_check

revision = "review_0004"
down_revision = "review_0003"
branch_labels = None
depends_on = "events_0004"


def upgrade() -> None:
    set_in_check(
        "claim_review",
        "claim_kind",
        [
            "finding",
            "relationship",
            "event",
            "verdict",
            "reference_link",
            "observation",
            "clock_skew",
        ],
    )
