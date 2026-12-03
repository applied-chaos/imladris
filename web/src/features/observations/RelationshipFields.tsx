import { useId, useState } from "react";
import { Icon } from "../../app/icon";
import type { EvidenceView } from "../evidence/api";
import type { ObservationOut, RelationshipIn, RelationshipTypeOut } from "./api";
import {
  CONFIDENCE_LABELS,
  CONFIDENCE_VALUE,
  type ConfidenceLabel,
  type Kind,
  orientation,
} from "./format";

export interface CitationDraft {
  evidence: string;
  stance: "supports" | "refutes";
  locator: string;
  excerpt: string;
}

export interface RelationshipDraft {
  type: string;
  other: ObservationOut;
  direction: "outgoing" | "incoming";
  start: string;
  stop: string;
  confidence: ConfidenceLabel | null;
  citations: CitationDraft[];
}

const utc = (local: string) => (local ? `${local}:00Z` : null);

export function toRelationshipIn(record: string, d: RelationshipDraft): RelationshipIn {
  const [source, target] =
    d.direction === "outgoing" ? [record, d.other.code] : [d.other.code, record];
  return {
    type: d.type,
    source,
    target,
    start_time: utc(d.start),
    stop_time: utc(d.stop),
    description: "",
    confidence: d.confidence ? CONFIDENCE_VALUE[d.confidence] : null,
    citations: d.citations.map((c) => ({
      evidence: c.evidence,
      stance: c.stance,
      locator: c.locator,
      excerpt: c.excerpt,
    })),
  };
}

function resolve(candidates: ObservationOut[], text: string): ObservationOut | undefined {
  const t = text.trim().toLowerCase();
  if (!t) return undefined;
  const code = t.split(/\s+/)[0] ?? "";
  return candidates.find((c) => c.code.toLowerCase() === code || c.name.toLowerCase() === t);
}

export function RelationshipFields(props: {
  recordKind: Kind;
  candidates: ObservationOut[];
  types: RelationshipTypeOut[];
  evidence: EvidenceView[];
  submitLabel?: string;
  onAdd: (draft: RelationshipDraft) => void;
}) {
  const uid = useId();
  const [type, setType] = useState("");
  const [otherText, setOtherText] = useState("");
  const [start, setStart] = useState("");
  const [stop, setStop] = useState("");
  const [confidence, setConfidence] = useState<ConfidenceLabel | null>(null);
  const [citations, setCitations] = useState<CitationDraft[]>([]);
  const [error, setError] = useState<string | null>(null);

  const other = resolve(props.candidates, otherText);
  const offered = other
    ? props.types.filter((t) => orientation(t, props.recordKind, other.kind) !== null)
    : props.types;

  function add() {
    const chosen = props.types.find((t) => t.name === type);
    if (!chosen) return setError("Choose a Relationship type.");
    if (!other) return setError("Enter the code or name of another record in this Incident.");
    const direction = orientation(chosen, props.recordKind, other.kind);
    if (!direction) return setError(`${chosen.name} cannot join these two kinds of record.`);
    if (start && stop && stop < start)
      return setError("The end of the time range is before its start.");
    if (citations.some((c) => !c.evidence))
      return setError("Choose the Evidence each Citation points to.");
    props.onAdd({ type, other, direction, start, stop, confidence, citations });
    setType("");
    setOtherText("");
    setStart("");
    setStop("");
    setConfidence(null);
    setCitations([]);
    setError(null);
  }

  const patch = (i: number, change: Partial<CitationDraft>) =>
    setCitations(citations.map((c, n) => (n === i ? { ...c, ...change } : c)));

  return (
    <>
      <div className="rel">
        <div className="field">
          <label htmlFor={`${uid}-rt`}>Type</label>
          <select
            className="select mono"
            id={`${uid}-rt`}
            value={type}
            onChange={(e) => setType(e.target.value)}
          >
            <option value="">Choose a type</option>
            {offered.map((t) => (
              <option key={t.name} value={t.name}>
                {t.name}
              </option>
            ))}
          </select>
        </div>
        <div className="field">
          <label htmlFor={`${uid}-ro`}>Other record</label>
          <input
            className="input"
            id={`${uid}-ro`}
            type="search"
            list={`${uid}-others`}
            placeholder="Code or name, for example HO-003"
            value={otherText}
            onChange={(e) => setOtherText(e.target.value)}
          />
          <datalist id={`${uid}-others`}>
            {props.candidates.map((c) => (
              <option key={c.code} value={`${c.code} ${c.name}`} />
            ))}
          </datalist>
        </div>
        <button className="btn" type="button" onClick={add}>
          <Icon name="i-plus" />
          {props.submitLabel ?? "Add Relationship"}
        </button>
      </div>

      <div className="grid2">
        <div className="field">
          <label htmlFor={`${uid}-from`}>Valid from (UTC)</label>
          <input
            className="input mono"
            id={`${uid}-from`}
            type="datetime-local"
            value={start}
            onChange={(e) => setStart(e.target.value)}
          />
        </div>
        <div className="field">
          <label htmlFor={`${uid}-to`}>Valid to (UTC)</label>
          <input
            className="input mono"
            id={`${uid}-to`}
            type="datetime-local"
            value={stop}
            onChange={(e) => setStop(e.target.value)}
          />
        </div>
        <div className="field span2">
          <span className="label" id={`${uid}-cf`}>
            Confidence
          </span>
          <div className="seg" role="radiogroup" aria-labelledby={`${uid}-cf`}>
            {CONFIDENCE_LABELS.map((l) => (
              <label key={l}>
                <input
                  type="radio"
                  name={`${uid}-conf`}
                  checked={confidence === l}
                  onChange={() => setConfidence(l)}
                />
                <span>{l}</span>
              </label>
            ))}
          </div>
        </div>
      </div>

      {citations.map((c, i) => (
        // biome-ignore lint/suspicious/noArrayIndexKey: rows have no identity until saved
        <div className="cite" key={i}>
          <div className="field">
            <label htmlFor={`${uid}-ev${i}`}>Evidence</label>
            <select
              className="select"
              id={`${uid}-ev${i}`}
              value={c.evidence}
              onChange={(e) => patch(i, { evidence: e.target.value })}
            >
              <option value="">Choose Evidence</option>
              {props.evidence.map((e) => (
                <option key={e.code} value={e.code}>
                  {e.view === "full" ? `${e.code} ${e.title}` : e.code}
                </option>
              ))}
            </select>
          </div>
          <div className="field">
            <span className="label" id={`${uid}-st${i}`}>
              Stance
            </span>
            <div className="seg" role="radiogroup" aria-labelledby={`${uid}-st${i}`}>
              {(["supports", "refutes"] as const).map((s) => (
                <label key={s}>
                  <input
                    type="radio"
                    name={`${uid}-stance${i}`}
                    checked={c.stance === s}
                    onChange={() => patch(i, { stance: s })}
                  />
                  <span>
                    <Icon name={s} />
                    {s}
                  </span>
                </label>
              ))}
            </div>
          </div>
          <div className="field">
            <label htmlFor={`${uid}-lo${i}`}>Locator</label>
            <input
              className="input mono"
              id={`${uid}-lo${i}`}
              value={c.locator}
              onChange={(e) => patch(i, { locator: e.target.value })}
            />
          </div>
          <div className="field">
            <label htmlFor={`${uid}-ex${i}`}>Excerpt</label>
            <input
              className="input"
              id={`${uid}-ex${i}`}
              value={c.excerpt}
              onChange={(e) => patch(i, { excerpt: e.target.value })}
            />
          </div>
        </div>
      ))}
      <div>
        <button
          className="btn btn--sm"
          type="button"
          onClick={() =>
            setCitations([
              ...citations,
              { evidence: "", stance: "supports", locator: "", excerpt: "" },
            ])
          }
        >
          <Icon name="i-plus" />
          Add Citation
        </button>
      </div>
      {error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{error}</span>
        </div>
      )}
    </>
  );
}
