"""Generic CSV to an Import Bundle through a reusable YAML mapping file (ADR 0005).

The mapping names the record type (`event` or `observation`), the column behind each field, the
timestamp column with its format and timezone, and constants. Its SHA-256 goes into the bundle
`parser` header, so the Import says which mapping produced it. Rows are numbered as in a
spreadsheet: the header is row 1. Every row and column problem is collected before anything is
written.
"""

import csv
import hashlib
import io
from dataclasses import dataclass, field
from datetime import UTC, datetime, timedelta
from typing import Any
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

import yaml

from imladris.cli.parsers import parser_header

BUNDLE_VERSION = "2.0"
_SOURCE_MAX = 200
_EVENT_KINDS = {"authentication", "execution", "network", "file", "other"}
_PRECISIONS = {"second", "minute", "hour", "day"}
_EVENT_FIELDS = {"description", "kind", "precision"}
_TOP_KEYS = {
    "source",
    "record_type",
    "delimiter",
    "id_prefix",
    "timestamp",
    "fields",
    "defaults",
}
_TIMESTAMP_KEYS = {"column", "format", "timezone", "field"}


class CsvError(Exception):
    def __init__(self, problems: list[str]) -> None:
        super().__init__("\n".join(problems))
        self.problems = problems


@dataclass(frozen=True)
class Timestamp:
    column: str
    format: str
    zone: ZoneInfo
    zone_name: str
    field: str | None


@dataclass(frozen=True)
class Mapping:
    source: str
    record_type: str
    delimiter: str
    id_prefix: str
    timestamp: Timestamp | None
    fields: dict[str, str]
    defaults: dict[str, str]
    sha256: str = field(default="")


def _timestamp(raw: Any, record_type: str, problems: list[str]) -> Timestamp | None:
    if not isinstance(raw, dict):
        problems.append("mapping: timestamp must be a block with column, format and timezone")
        return None
    for key in raw.keys() - _TIMESTAMP_KEYS:
        problems.append(f"mapping: unknown key timestamp.{key}")
    column, fmt = raw.get("column"), raw.get("format")
    if not isinstance(column, str) or not column:
        problems.append("mapping: timestamp.column is required")
    if not isinstance(fmt, str) or not fmt:
        problems.append("mapping: timestamp.format is required (strptime, iso, epoch, epoch_ms)")
    zone_name = raw.get("timezone", "UTC")
    zone = ZoneInfo("UTC")
    try:
        zone = ZoneInfo(str(zone_name))
    except (ZoneInfoNotFoundError, ValueError):
        problems.append(f"mapping: timestamp.timezone {zone_name!r} is not an IANA timezone")
    target = raw.get("field")
    if record_type == "observation" and not (isinstance(target, str) and target):
        problems.append("mapping: timestamp.field names the attribute for an observation")
    if not (isinstance(column, str) and isinstance(fmt, str)):
        return None
    return Timestamp(column, fmt, zone, str(zone_name), target if isinstance(target, str) else None)


def _string_map(raw: Any, name: str, problems: list[str]) -> dict[str, str]:
    if raw is None:
        return {}
    if not isinstance(raw, dict) or not all(
        isinstance(k, str) and isinstance(v, str | int | float) for k, v in raw.items()
    ):
        problems.append(f"mapping: {name} must map field names to text")
        return {}
    return {k: str(v) for k, v in raw.items()}


def load_mapping(raw: bytes) -> Mapping:
    try:
        doc = yaml.safe_load(raw)
    except yaml.YAMLError as exc:
        raise CsvError([f"mapping: not valid YAML: {exc}"]) from exc
    if not isinstance(doc, dict):
        raise CsvError(["mapping: the file must be a YAML mapping of settings"])
    problems = [f"mapping: unknown key {key}" for key in sorted(doc.keys() - _TOP_KEYS, key=str)]
    record_type = doc.get("record_type")
    if record_type not in ("event", "observation"):
        problems.append("mapping: record_type must be event or observation")
    fields = _string_map(doc.get("fields"), "fields", problems)
    defaults = _string_map(doc.get("defaults"), "defaults", problems)
    timestamp = None
    if doc.get("timestamp") is not None:
        timestamp = _timestamp(doc["timestamp"], str(record_type), problems)
    if record_type == "event":
        if timestamp is None:
            problems.append("mapping: an event needs a timestamp block")
        if "description" not in fields and "description" not in defaults:
            problems.append("mapping: an event needs a description field")
        for name in (fields.keys() | defaults.keys()) - _EVENT_FIELDS:
            problems.append(f"mapping: {name} is not an event field (description, kind, precision)")
    elif record_type == "observation" and "kind" not in fields and "kind" not in defaults:
        problems.append("mapping: an observation needs a kind, usually under defaults")
    delimiter = doc.get("delimiter", ",")
    if not isinstance(delimiter, str) or len(delimiter) != 1:
        problems.append("mapping: delimiter must be one character")
    if problems:
        raise CsvError(problems)
    return Mapping(
        source=str(doc.get("source") or "CSV import"),
        record_type=str(record_type),
        delimiter=str(delimiter),
        id_prefix=str(doc.get("id_prefix") or "row"),
        timestamp=timestamp,
        fields=fields,
        defaults=defaults,
        sha256=hashlib.sha256(raw).hexdigest(),
    )


def _utc(text: str, ts: Timestamp) -> datetime:
    if ts.format in ("epoch", "epoch_ms"):
        seconds = float(text) / (1000 if ts.format == "epoch_ms" else 1)
        return datetime(1970, 1, 1, tzinfo=UTC) + timedelta(seconds=seconds)
    parsed = (
        datetime.fromisoformat(text) if ts.format == "iso" else datetime.strptime(text, ts.format)
    )
    if parsed.tzinfo is None:
        parsed = parsed.replace(tzinfo=ts.zone)
    return parsed.astimezone(UTC)


def _stamp(moment: datetime) -> str:
    return moment.isoformat().replace("+00:00", "Z")


def _cell(row: dict[str, str], column: str) -> str:
    return (row.get(column) or "").strip()


def _row_values(
    mapping: Mapping, row: dict[str, str], n: int, problems: list[str]
) -> dict[str, str]:
    values = dict(mapping.defaults)
    for name, column in mapping.fields.items():
        text = _cell(row, column)
        if text:
            values[name] = text
        elif mapping.record_type == "event" and name == "description":
            problems.append(f"row {n}, column '{column}': empty, an event needs a description")
    if mapping.record_type == "event":
        if len(values.get("description", "")) > 2000:
            problems.append(f"row {n}, column '{mapping.fields['description']}': over 2000 chars")
        for name, allowed in (("kind", _EVENT_KINDS), ("precision", _PRECISIONS)):
            if name in values and values[name] not in allowed:
                column = mapping.fields.get(name, f"defaults.{name}")
                problems.append(
                    f"row {n}, column '{column}': {values[name]!r} is not one of "
                    f"{', '.join(sorted(allowed))}"
                )
    return values


def convert(csv_bytes: bytes, mapping: Mapping) -> dict[str, Any]:
    """An Import Bundle for the CSV; raises CsvError listing every row and column problem."""
    try:
        text = csv_bytes.decode("utf-8-sig")
    except UnicodeDecodeError as exc:
        raise CsvError([f"Not UTF-8 text: {exc}"]) from exc
    reader = csv.DictReader(io.StringIO(text, newline=""), delimiter=mapping.delimiter)
    header = reader.fieldnames or []
    if len(set(header)) != len(header):
        raise CsvError(["row 1: duplicate column names in the header"])
    wanted = [*mapping.fields.values(), *([mapping.timestamp.column] if mapping.timestamp else [])]
    problems = [
        f"row 1, column '{column}': not in the header"
        for column in dict.fromkeys(wanted)
        if column not in header
    ]
    if problems:
        raise CsvError(problems)

    records: list[dict[str, Any]] = []
    for n, row in enumerate(reader, 2):
        if None in row or not any((v or "").strip() for v in row.values()):
            if None in row:
                problems.append(f"row {n}: more cells than the header has columns")
            continue
        values = _row_values(mapping, row, n, problems)
        moment: datetime | None = None
        raw_time = ""
        if mapping.timestamp:
            raw_time = _cell(row, mapping.timestamp.column)
            try:
                if not raw_time:
                    raise ValueError("empty")
                moment = _utc(raw_time, mapping.timestamp)
            except (ValueError, OverflowError) as exc:
                problems.append(
                    f"row {n}, column '{mapping.timestamp.column}': {raw_time!r} does not match "
                    f"{mapping.timestamp.format} ({exc})"
                )
                continue
        record_id = f"{mapping.id_prefix}-{n}"
        if mapping.record_type == "event" and moment and mapping.timestamp:
            records.append(
                {
                    "type": "event",
                    "id": record_id,
                    **values,
                    "time": _stamp(moment),
                    "original_timestamp": raw_time[:200],
                    "source_zone": mapping.timestamp.zone_name,
                }
            )
        elif mapping.record_type == "observation":
            data: dict[str, Any] = dict(values)
            if moment and mapping.timestamp and mapping.timestamp.field:
                data[mapping.timestamp.field] = _stamp(moment)
            records.append({"type": "observation", "id": record_id, "data": data})
    if problems:
        raise CsvError(problems)
    return {
        "bundle_version": BUNDLE_VERSION,
        "source": mapping.source[:_SOURCE_MAX],
        "parser": parser_header("csv", mapping_sha256=mapping.sha256),
        "records": records,
    }
