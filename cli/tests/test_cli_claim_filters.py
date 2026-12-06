"""`--filter` on the Verdict and Relationship lists is sent verbatim beside the older options."""

import pytest
from cli_server import Server

INC = "/api/incidents/INC-0001"


@pytest.mark.parametrize(
    ("group", "flt"),
    [
        ("verdicts", 'verdict:malicious -state:rejected observation:IP-001 tag:"big one"'),
        ("relationships", "type:resolves-to observation:HO-001 -author:agent highlighted:yes"),
    ],
)
def test_list_sends_the_filter_string_untouched(group: str, flt: str) -> None:
    server = Server((200, []))
    server.ok(group, "list", "INC-0001", "--filter", flt)
    assert server.requests[0].url.path == f"{INC}/{group}"
    assert server.params() == {"filter": flt}


def test_filter_travels_beside_the_existing_options() -> None:
    server = Server((200, []), (200, []))
    server.ok("verdicts", "list", "INC-0001", "--verdict", "benign", "--filter", "tag:x")
    server.ok("relationships", "list", "INC-0001", "--observation", "HO-001", "--filter", "tag:x")
    assert server.params(0) == {"verdict": "benign", "filter": "tag:x"}
    assert server.params(1) == {"observation": "HO-001", "filter": "tag:x"}


@pytest.mark.parametrize("group", ["verdicts", "relationships"])
def test_filter_422_names_the_field_and_fails(group: str) -> None:
    body = {"message": "Invalid.", "errors": {"filter": ['Unknown field "colour" in filter.']}}
    code, out = Server((422, body)).run(group, "list", "INC-0001", "--filter", "colour:red")
    assert code != 0
    assert 'Unknown field "colour"' in out
