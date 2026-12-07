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

BUNDLE_VERSION = "2.1"
_ADR_0040_VERSION = "2.2"
_SOURCE_MAX = 200
_EVENT_KINDS = {"authentication", "execution", "network", "file", "other"}
_PRECISIONS = {"second", "minute", "hour", "day"}
_EVENT_FIELDS = {"title", "description", "kind", "precision", "actor_side", "basis", "confidence"}
_ADR_0040_FIELDS = {"actor_side", "basis", "confidence"}
_ACTOR_SIDES = {"attacker", "responder", "other", "unknown"}
_BASES = {"measured", "inferred", "assumed", "owner-stated", "unresolved"}
_TITLE_MAX = 200
_DESCRIPTION_MAX = 20000
_TOP_KEYS = {
    "source",
    "record_type",
    "delimiter",
    "id_prefix",
    "timestamp",
    "fields",
    "defaults",
    "lists",
    "list_separator",
    "integers",
    "references",
}
_TIMESTAMP_KEYS = {"column", "format", "timezone", "field", "end_column", "end_field"}
_REFERENCE_KEYS = {"column", "kind", "attribute"}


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
    end_column: str | None = None
    end_field: str | None = None


@dataclass(frozen=True)
class Reference:
    """A cell naming another Observation, emitted once per distinct value."""

    column: str
    kind: str
    attribute: str


@dataclass(frozen=True)
class Mapping:
    source: str
    record_type: str
    delimiter: str
    id_prefix: str
    timestamp: Timestamp | None
    fields: dict[str, str]
    defaults: dict[str, str]
    lists: dict[str, str] = field(default_factory=dict)
    list_separator: str = ";"
    integers: tuple[str, ...] = ()
    references: dict[str, Reference] = field(default_factory=dict)
    list_defaults: dict[str, list[str]] = field(default_factory=dict)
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
    end_column, end_field = raw.get("end_column"), raw.get("end_field")
    if (end_column is None) != (end_field is None):
        problems.append("mapping: timestamp.end_column and timestamp.end_field go together")
    if end_column is not None and not (
        isinstance(end_column, str) and isinstance(end_field, str) and record_type == "observation"
    ):
        problems.append("mapping: timestamp.end_column and end_field name text, observation only")
    if not (isinstance(column, str) and isinstance(fmt, str)):
        return None
    return Timestamp(
        column,
        fmt,
        zone,
        str(zone_name),
        target if isinstance(target, str) else None,
        end_column if isinstance(end_column, str) else None,
        end_field if isinstance(end_field, str) else None,
    )


def _references(raw: Any, problems: list[str]) -> dict[str, Reference]:
    if raw is None:
        return {}
    if not isinstance(raw, dict):
        problems.append("mapping: references must map a field to column, kind and attribute")
        return {}
    found: dict[str, Reference] = {}
    for name, spec in raw.items():
        if not isinstance(spec, dict) or not (
            spec.keys() == _REFERENCE_KEYS and all(isinstance(v, str) and v for v in spec.values())
        ):
            problems.append(f"mapping: references.{name} needs column, kind and attribute (text)")
            continue
        found[str(name)] = Reference(spec["column"], spec["kind"], spec["attribute"])
    return found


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
    raw_defaults = doc.get("defaults")
    list_defaults: dict[str, list[str]] = {}
    if isinstance(raw_defaults, dict):
        list_defaults = {
            str(k): [str(i) for i in v]
            for k, v in raw_defaults.items()
            if isinstance(v, list) and all(isinstance(i, str | int) for i in v)
        }
        raw_defaults = {k: v for k, v in raw_defaults.items() if k not in list_defaults}
    defaults = _string_map(raw_defaults, "defaults", problems)
    lists = _string_map(doc.get("lists"), "lists", problems)
    integers_raw = doc.get("integers", [])
    if not (isinstance(integers_raw, list) and all(isinstance(i, str) for i in integers_raw)):
        problems.append("mapping: integers must list attribute names")
        integers_raw = []
    references = _references(doc.get("references"), problems)
    separator = doc.get("list_separator", ";")
    if not isinstance(separator, str) or not separator:
        problems.append("mapping: list_separator must be text")
        separator = ";"
    if record_type == "event" and (lists or integers_raw or references or list_defaults):
        problems.append("mapping: lists, integers and references are for observations only")
    timestamp = None
    if doc.get("timestamp") is not None:
        timestamp = _timestamp(doc["timestamp"], str(record_type), problems)
    if record_type == "event":
        if timestamp is None:
            problems.append("mapping: an event needs a timestamp block")
        if not {"title", "description"} & (fields.keys() | defaults.keys()):
            problems.append("mapping: an event needs a title or a description field")
        for name in (fields.keys() | defaults.keys()) - _EVENT_FIELDS:
            problems.append(
                f"mapping: {name} is not an event field (title, description, kind, precision, "
                "actor_side, basis, confidence)"
            )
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
        lists=lists,
        list_separator=separator,
        integers=tuple(integers_raw),
        references=references,
        list_defaults=list_defaults,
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
    if mapping.record_type == "event":
        if not (values.get("title") or values.get("description")):
            problems.append(f"row {n}: an event needs a title or a description, both are empty")
        if len(values.get("title", "")) > _TITLE_MAX or "\n" in values.get("title", ""):
            problems.append(f"row {n}: the title must be one line of at most {_TITLE_MAX} chars")
        if len(values.get("description", "")) > _DESCRIPTION_MAX:
            problems.append(f"row {n}: the description is over {_DESCRIPTION_MAX} chars")
        if "confidence" in values and not (
            values["confidence"].isdigit() and int(values["confidence"]) <= 100
        ):
            column = mapping.fields.get("confidence", "defaults.confidence")
            problems.append(
                f"row {n}, column '{column}': {values['confidence']!r} is not a whole number "
                "from 0 to 100"
            )
        for name, allowed in (
            ("kind", _EVENT_KINDS),
            ("precision", _PRECISIONS),
            ("actor_side", _ACTOR_SIDES),
            ("basis", _BASES),
        ):
            if name in values and values[name] not in allowed:
                column = mapping.fields.get(name, f"defaults.{name}")
                problems.append(
                    f"row {n}, column '{column}': {values[name]!r} is not one of "
                    f"{', '.join(sorted(allowed))}"
                )
    return values


def _reference_id(mapping: Mapping, reference: Reference, value: str) -> str:
    digest = hashlib.sha256(f"{reference.kind}|{value}".encode()).hexdigest()[:12]
    return f"{mapping.id_prefix}-{reference.kind}-{digest}"


def _observation_extras(
    mapping: Mapping, row: dict[str, str], n: int, data: dict[str, Any], problems: list[str]
) -> None:
    for name, column in mapping.lists.items():
        text = _cell(row, column)
        if text:
            data[name] = [i.strip() for i in text.split(mapping.list_separator) if i.strip()]
    for name in mapping.integers:
        if isinstance(data.get(name), str):
            try:
                data[name] = int(data[name])
            except ValueError:
                column = mapping.fields.get(name, f"defaults.{name}")
                problems.append(f"row {n}, column '{column}': {data[name]!r} is not a whole number")


def _end_time(
    mapping: Mapping, row: dict[str, str], n: int, data: dict[str, Any], problems: list[str]
) -> None:
    ts = mapping.timestamp
    if ts is None or ts.end_column is None or ts.end_field is None:
        return
    raw = _cell(row, ts.end_column)
    if not raw:
        return
    try:
        data[ts.end_field] = _stamp(_utc(raw, ts))
    except (ValueError, OverflowError) as exc:
        problems.append(
            f"row {n}, column '{ts.end_column}': {raw!r} does not match {ts.format} ({exc})"
        )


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
    wanted = [
        *mapping.fields.values(),
        *mapping.lists.values(),
        *(r.column for r in mapping.references.values()),
        *([mapping.timestamp.column] if mapping.timestamp else []),
        *(
            [mapping.timestamp.end_column]
            if mapping.timestamp and mapping.timestamp.end_column
            else []
        ),
    ]
    problems = [
        f"row 1, column '{column}': not in the header"
        for column in dict.fromkeys(wanted)
        if column not in header
    ]
    if problems:
        raise CsvError(problems)

    records: list[dict[str, Any]] = []
    seen_references: set[str] = set()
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
            if "confidence" in values and values["confidence"].isdigit():
                event_values: dict[str, Any] = {**values, "confidence": int(values["confidence"])}
            else:
                event_values = dict(values)
            records.append(
                {
                    "type": "event",
                    "id": record_id,
                    **event_values,
                    "time": _stamp(moment),
                    "original_timestamp": raw_time[:200],
                    "source_zone": mapping.timestamp.zone_name,
                }
            )
        elif mapping.record_type == "observation":
            data: dict[str, Any] = dict(values)
            data.update({k: list(v) for k, v in mapping.list_defaults.items()})
            _observation_extras(mapping, row, n, data, problems)
            if moment and mapping.timestamp and mapping.timestamp.field:
                data[mapping.timestamp.field] = _stamp(moment)
            _end_time(mapping, row, n, data, problems)
            for name, reference in mapping.references.items():
                value = _cell(row, reference.column)
                if value:
                    ref_id = _reference_id(mapping, reference, value)
                    data[name] = ref_id
                    if ref_id not in seen_references:
                        seen_references.add(ref_id)
                        records.append(
                            {
                                "type": "observation",
                                "id": ref_id,
                                "data": {"kind": reference.kind, reference.attribute: value},
                            }
                        )
            records.append({"type": "observation", "id": record_id, "data": data})
    if problems:
        raise CsvError(problems)
    uses_2_2 = any(_ADR_0040_FIELDS & r.keys() for r in records if r["type"] == "event")
    return {
        "bundle_version": _ADR_0040_VERSION if uses_2_2 else BUNDLE_VERSION,
        "source": mapping.source[:_SOURCE_MAX],
        "parser": parser_header("csv", mapping_sha256=mapping.sha256),
        "records": records,
    }
