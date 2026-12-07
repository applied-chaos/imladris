"""`imladris parse csv`: any CSV to an Import Bundle through a reusable mapping file (ADR 0005)."""

import hashlib
import json
from pathlib import Path
from typing import Any

import jsonschema
import pytest
from typer.testing import CliRunner

from imladris.cli.main import app

SCHEMA = json.loads(
    (Path(__file__).parents[2] / "resources/schemas/import-bundle.schema.json").read_text()
)
EVENT_MAPPING = """\
source: Firewall export
record_type: event
timestamp:
  column: Time
  format: "%d/%m/%Y %H:%M:%S"
  timezone: Europe/London
fields:
  description: Message
  kind: Category
"""
EVENT_CSV = """\
Time,Message,Category
01/07/2026 09:30:00,Blocked outbound 10.0.0.5,network
02/12/2026 23:59:59,Admin logon,authentication
"""
HOST_MAPPING = """\
record_type: observation
defaults:
  kind: host
fields:
  name: Hostname
  os: Operating System
"""


def run(tmp_path: Path, csv_text: str, mapping: str, *flags: str) -> Any:
    csv_file = tmp_path / "in.csv"
    csv_file.write_text(csv_text)
    mapping_file = tmp_path / "map.yaml"
    mapping_file.write_text(mapping)
    return CliRunner().invoke(
        app, ["parse", "csv", str(csv_file), "--mapping", str(mapping_file), *flags]
    )


def bundle_of(tmp_path: Path, csv_text: str, mapping: str) -> dict[str, Any]:
    result = run(tmp_path, csv_text, mapping, "-o", str(tmp_path / "b.json"))
    assert result.exit_code == 0, result.output
    bundle: dict[str, Any] = json.loads((tmp_path / "b.json").read_text())
    jsonschema.validate(bundle, SCHEMA)
    return bundle


def test_rows_become_events_with_timestamps_converted_from_the_mapped_zone(tmp_path: Path) -> None:
    bundle = bundle_of(tmp_path, EVENT_CSV, EVENT_MAPPING)

    first, second = bundle["records"]
    assert (first["type"], first["description"], first["kind"]) == (
        "event",
        "Blocked outbound 10.0.0.5",
        "network",
    )
    assert first["time"] == "2026-07-01T08:30:00Z"  # BST
    assert first["original_timestamp"] == "01/07/2026 09:30:00"
    assert first["source_zone"] == "Europe/London"
    assert second["time"] == "2026-12-02T23:59:59Z"  # GMT
    assert first["id"] != second["id"]


def test_mapping_hash_is_recorded_in_the_parser_header_not_the_source(tmp_path: Path) -> None:
    bundle = bundle_of(tmp_path, EVENT_CSV, EVENT_MAPPING)

    assert bundle["source"] == "Firewall export"
    assert bundle["parser"]["name"] == "csv"
    assert bundle["parser"]["version"]
    assert bundle["parser"]["mapping_sha256"] == hashlib.sha256(EVENT_MAPPING.encode()).hexdigest()


def test_long_source_is_shortened_to_the_schema_limit(tmp_path: Path) -> None:
    mapping = EVENT_MAPPING.replace("Firewall export", "x" * 300)

    bundle = bundle_of(tmp_path, EVENT_CSV, mapping)

    assert len(bundle["source"]) == 200
    assert bundle["parser"]["mapping_sha256"] == hashlib.sha256(mapping.encode()).hexdigest()


def test_rows_become_observations_and_empty_cells_are_left_out(tmp_path: Path) -> None:
    csv_text = "Hostname,Operating System,Ignored\nfs-01,Windows Server 2022,x\nfs-02,,y\n"

    bundle = bundle_of(tmp_path, csv_text, HOST_MAPPING)

    assert [r["data"] for r in bundle["records"]] == [
        {"kind": "host", "name": "fs-01", "os": "Windows Server 2022"},
        {"kind": "host", "name": "fs-02"},
    ]


def test_observation_timestamp_lands_in_the_named_attribute(tmp_path: Path) -> None:
    mapping = HOST_MAPPING + "timestamp:\n  column: Seen\n  format: epoch\n  field: first_seen\n"

    bundle = bundle_of(tmp_path, "Hostname,Operating System,Seen\nfs-01,x,1764300000\n", mapping)

    assert bundle["records"][0]["data"]["first_seen"] == "2025-11-28T03:20:00Z"


def test_ndjson_and_delimiter_are_supported(tmp_path: Path) -> None:
    mapping = HOST_MAPPING + "delimiter: ';'\n"

    result = run(tmp_path, "Hostname;Operating System\nfs-01;Linux\n", mapping, "--ndjson")

    assert result.exit_code == 0, result.output
    header, record = (json.loads(line) for line in result.stdout.splitlines())
    assert header["bundle_version"] == "2.1"
    assert record["data"]["name"] == "fs-01"


def test_rerun_gives_identical_bytes(tmp_path: Path) -> None:
    one = run(tmp_path, EVENT_CSV, EVENT_MAPPING).stdout
    two = run(tmp_path, EVENT_CSV, EVENT_MAPPING).stdout

    assert one == two


def test_errors_name_the_row_and_column_and_all_are_reported(tmp_path: Path) -> None:
    csv_text = (
        "Time,Message,Category\n"
        "01/07/2026 09:30:00,ok,network\n"
        "not a date,fine,network\n"
        "01/07/2026 09:31:00,,network\n"
        "01/07/2026 09:32:00,bad kind,telepathy\n"
    )

    result = run(tmp_path, csv_text, EVENT_MAPPING)

    assert result.exit_code == 1
    assert "row 3, column 'Time'" in result.output
    assert "row 4: an event needs a title or a description" in result.output
    assert "row 5, column 'Category'" in result.output
    assert "row 2" not in result.output


def test_row_numbers_count_the_header_as_row_one(tmp_path: Path) -> None:
    result = run(tmp_path, "Time,Message,Category\nbad,x,network\n", EVENT_MAPPING)

    assert "row 2, column 'Time'" in result.output


def test_nothing_is_written_when_validation_fails(tmp_path: Path) -> None:
    out = tmp_path / "b.json"

    result = run(tmp_path, "Time,Message,Category\nbad,x,network\n", EVENT_MAPPING, "-o", str(out))

    assert result.exit_code == 1
    assert not out.exists()


def test_missing_mapped_column_is_reported_against_the_header(tmp_path: Path) -> None:
    result = run(tmp_path, "Time,Message\n01/07/2026 09:30:00,x\n", EVENT_MAPPING)

    assert result.exit_code == 1
    assert "row 1, column 'Category': not in the header" in result.output


@pytest.mark.parametrize(
    ("mapping", "message"),
    [
        ("record_type: event\n", "timestamp"),
        (EVENT_MAPPING.replace("record_type: event", "record_type: finding"), "record_type"),
        (EVENT_MAPPING.replace("Europe/London", "Mars/Olympus"), "timezone"),
        (EVENT_MAPPING.replace("  description: Message\n", ""), "description"),
        (EVENT_MAPPING + "surprise: 1\n", "surprise"),
        (HOST_MAPPING.replace("  kind: host\n", "  precision: x\n"), "kind"),
        ("[not, a, mapping]", "mapping"),
        ("a: [", "YAML"),
    ],
)
def test_bad_mapping_files_are_refused(tmp_path: Path, mapping: str, message: str) -> None:
    result = run(tmp_path, EVENT_CSV, mapping)

    assert result.exit_code == 1
    assert message in result.output


FLOW_MAPPING = (
    Path(__file__).parents[2] / "skills/imladris/references/netflow-csv-mapping.yaml"
).read_text()
FLOW_CSV = """\
Start,End,SrcIP,DstIP,SrcPort,DstPort,Proto,Bytes,ReturnBytes,Packets
2026-11-28T01:00:00Z,2026-11-28T01:00:09Z,10.0.0.5,203.0.113.9,51514,443,ipv4;tcp,1200,98000,120
2026-11-28T01:05:00Z,,10.0.0.5,203.0.113.9,51600,53,ipv4;udp,80,,2
"""


def test_documented_flow_mapping_emits_typed_flows_and_one_record_per_address(
    tmp_path: Path,
) -> None:
    result = run(tmp_path, FLOW_CSV, FLOW_MAPPING)
    assert result.exit_code == 0, result.output
    bundle = json.loads(result.stdout)
    jsonschema.validate(bundle, SCHEMA)
    flows = [r for r in bundle["records"] if r["data"]["kind"] == "network_traffic"]
    addresses = {r["id"]: r["data"]["address"] for r in bundle["records"] if "address" in r["data"]}
    assert sorted(addresses.values()) == ["10.0.0.5", "203.0.113.9"]
    assert len(flows) == 2
    first = flows[0]["data"]
    assert addresses[first["src"]] == "10.0.0.5"
    assert addresses[first["dst"]] == "203.0.113.9"
    assert first["protocols"] == ["ipv4", "tcp"]
    assert first["dst_port"] == 443
    assert first["bytes_in"] == 98000
    assert first["start"] == "2026-11-28T01:00:00Z"
    assert first["end"] == "2026-11-28T01:00:09Z"
    assert "end" not in flows[1]["data"]
    assert "bytes_in" not in flows[1]["data"]


def test_a_non_numeric_integer_cell_is_reported_with_its_row_and_column(tmp_path: Path) -> None:
    result = run(tmp_path, FLOW_CSV.replace("51514", "high"), FLOW_MAPPING)
    assert result.exit_code != 0
    assert "row 2, column 'SrcPort': 'high' is not a whole number" in result.output


def test_lists_integers_and_references_are_refused_for_events(tmp_path: Path) -> None:
    mapping = EVENT_MAPPING + "lists:\n  protocols: Category\n"
    result = run(tmp_path, EVENT_CSV, mapping)
    assert result.exit_code != 0
    assert "for observations only" in result.output


def test_a_title_column_or_default_fills_the_event_title(tmp_path: Path) -> None:
    mapping = EVENT_MAPPING.replace("  description: Message\n", "  title: Message\n")

    bundle = bundle_of(tmp_path, EVENT_CSV, mapping)

    titles = [r["title"] for r in bundle["records"]]
    assert titles == ["Blocked outbound 10.0.0.5", "Admin logon"]
    assert all("description" not in r for r in bundle["records"])


def test_an_event_mapping_needs_a_title_or_a_description(tmp_path: Path) -> None:
    mapping = EVENT_MAPPING.replace("  description: Message\n", "")

    result = run(tmp_path, EVENT_CSV, mapping)

    assert result.exit_code == 1
    assert "needs a title or a description" in result.output


def test_a_title_must_be_one_short_line(tmp_path: Path) -> None:
    mapping = EVENT_MAPPING.replace("  description: Message\n", "  title: Message\n")
    csv_text = "Time,Message,Category\n01/07/2026 09:30:00," + "x" * 201 + ",network\n"

    result = run(tmp_path, csv_text, mapping)

    assert result.exit_code == 1
    assert "row 2: the title must be one line" in result.output


ACTOR_MAPPING = (
    EVENT_MAPPING
    + """\
  actor_side: Actor
  confidence: Conf
defaults:
  basis: measured
"""
)


def test_event_actor_basis_and_confidence_make_a_2_2_bundle(tmp_path: Path) -> None:
    csv_text = "Time,Message,Category,Actor,Conf\n01/07/2026 09:30:00,Login,network,attacker,80\n"
    bundle = bundle_of(tmp_path, csv_text, ACTOR_MAPPING)
    assert bundle["bundle_version"] == "2.2"
    event = bundle["records"][0]
    assert (event["actor_side"], event["basis"], event["confidence"]) == (
        "attacker",
        "measured",
        80,
    )


def test_events_without_the_new_fields_stay_on_2_1(tmp_path: Path) -> None:
    assert bundle_of(tmp_path, EVENT_CSV, EVENT_MAPPING)["bundle_version"] == "2.1"


def test_bad_actor_basis_and_confidence_are_listed(tmp_path: Path) -> None:
    mapping = ACTOR_MAPPING.replace("basis: measured", "basis: guessed")
    csv_text = "Time,Message,Category,Actor,Conf\n01/07/2026 09:30:00,Login,network,villain,101\n"
    result = run(tmp_path, csv_text, mapping)
    assert result.exit_code != 0
    assert "row 2, column 'Actor': 'villain' is not one of" in result.output
    assert "row 2, column 'defaults.basis': 'guessed' is not one of" in result.output
    assert "row 2, column 'Conf': '101' is not a whole number from 0 to 100" in result.output
