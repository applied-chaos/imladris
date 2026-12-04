import { type FormEvent, useState } from "react";
import type { Schemas } from "../../app/http";
import { Icon } from "../../app/icon";
import { useEvidenceList } from "../evidence/api";
import { useObservations } from "../observations/api";
import { useCreateEvent } from "./api";
import { EVENT_KINDS, type EventKind, parseUtc } from "./filters";

const PRECISIONS: Schemas["Precision"][] = ["second", "minute", "hour", "day"];

const codes = (text: string) =>
  text
    .split(",")
    .map((c) => c.trim())
    .filter(Boolean);

export function AddEventForm(props: { incident: string; onDone: () => void }) {
  const create = useCreateEvent(props.incident);
  const { data: observations = [] } = useObservations(props.incident);
  const { data: evidence = [] } = useEvidenceList(props.incident);
  const [description, setDescription] = useState("");
  const [kind, setKind] = useState<EventKind>("other");
  const [time, setTime] = useState("");
  const [end, setEnd] = useState("");
  const [precision, setPrecision] = useState<Schemas["Precision"]>("second");
  const [original, setOriginal] = useState("");
  const [zone, setZone] = useState("UTC");
  const [linked, setLinked] = useState<string[]>([]);
  const [actors, setActors] = useState("");
  const [patterns, setPatterns] = useState("");
  const [cited, setCited] = useState("");
  const [locator, setLocator] = useState("");
  const [excerpt, setExcerpt] = useState("");
  const [problem, setProblem] = useState<string | null>(null);

  function submit(e: FormEvent) {
    e.preventDefault();
    const at = parseUtc(time);
    const until = end ? parseUtc(end) : null;
    if (!at || (end && !until)) {
      setProblem("Enter times in UTC as 2026-11-28 03:36 or 2026-11-28 03:36:12.");
      return;
    }
    setProblem(null);
    create.mutate(
      {
        description,
        kind,
        time: at,
        end_time: until,
        precision,
        original_timestamp: original,
        source_zone: zone,
        observations: linked,
        threat_actors: codes(actors),
        attack_patterns: codes(patterns),
        citations: cited ? [{ evidence: cited, stance: "supports", locator, excerpt }] : [],
      },
      { onSuccess: props.onDone },
    );
  }

  return (
    <form className="form" aria-label="Add Event" onSubmit={submit}>
      <fieldset className="fieldset">
        <legend>Add Event</legend>
        <div className="field">
          <label htmlFor="ev-desc">Description</label>
          <input
            className="input"
            id="ev-desc"
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            required
          />
        </div>
        <div className="field">
          <label htmlFor="ev-kind">Event kind</label>
          <select
            className="select"
            id="ev-kind"
            value={kind}
            onChange={(e) => setKind(e.target.value as EventKind)}
          >
            {EVENT_KINDS.map((k) => (
              <option key={k.value} value={k.value}>
                {k.label}
              </option>
            ))}
          </select>
        </div>
        <div className="field">
          <label htmlFor="ev-time">Time (UTC)</label>
          <input
            className="input mono"
            id="ev-time"
            placeholder="2026-11-28 03:36"
            value={time}
            onChange={(e) => setTime(e.target.value)}
            required
          />
        </div>
        <div className="field">
          <label htmlFor="ev-end">End time (UTC), for a span</label>
          <input
            className="input mono"
            id="ev-end"
            value={end}
            onChange={(e) => setEnd(e.target.value)}
          />
        </div>
        <div className="field">
          <label htmlFor="ev-prec">Precision</label>
          <select
            className="select"
            id="ev-prec"
            value={precision}
            onChange={(e) => setPrecision(e.target.value as Schemas["Precision"])}
          >
            {PRECISIONS.map((p) => (
              <option key={p} value={p}>
                {p}
              </option>
            ))}
          </select>
        </div>
        <div className="field">
          <label htmlFor="ev-orig">Original timestamp</label>
          <input
            className="input mono"
            id="ev-orig"
            placeholder="As written in the source"
            value={original}
            onChange={(e) => setOriginal(e.target.value)}
            required
          />
        </div>
        <div className="field">
          <label htmlFor="ev-zone">Source zone</label>
          <input
            className="input mono"
            id="ev-zone"
            value={zone}
            onChange={(e) => setZone(e.target.value)}
            required
          />
        </div>
        <div className="field">
          <label htmlFor="ev-obs">Observations</label>
          <select
            className="select"
            id="ev-obs"
            multiple
            value={linked}
            onChange={(e) => setLinked([...e.target.selectedOptions].map((o) => o.value))}
          >
            {observations.map((o) => (
              <option key={o.code} value={o.code}>
                {o.code} {o.name}
              </option>
            ))}
          </select>
        </div>
        <div className="field">
          <label htmlFor="ev-ta">Threat Actors</label>
          <input
            className="input mono"
            id="ev-ta"
            placeholder="TA-001, comma separated"
            value={actors}
            onChange={(e) => setActors(e.target.value)}
          />
        </div>
        <div className="field">
          <label htmlFor="ev-ap">Attack Patterns</label>
          <input
            className="input mono"
            id="ev-ap"
            placeholder="T1021.001, comma separated"
            value={patterns}
            onChange={(e) => setPatterns(e.target.value)}
          />
        </div>
        <div className="field">
          <label htmlFor="ev-cite">Cite Evidence</label>
          <select
            className="select"
            id="ev-cite"
            value={cited}
            onChange={(e) => setCited(e.target.value)}
          >
            <option value="">None: the Event will be flagged as without Evidence</option>
            {evidence.map((v) => (
              <option key={v.code} value={v.code}>
                {v.code}
                {v.view === "full" ? ` ${v.title}` : ""}
              </option>
            ))}
          </select>
        </div>
        {cited && (
          <>
            <div className="field">
              <label htmlFor="ev-loc">Locator</label>
              <input
                className="input mono"
                id="ev-loc"
                value={locator}
                onChange={(e) => setLocator(e.target.value)}
              />
            </div>
            <div className="field">
              <label htmlFor="ev-exc">Excerpt</label>
              <input
                className="input"
                id="ev-exc"
                value={excerpt}
                onChange={(e) => setExcerpt(e.target.value)}
              />
            </div>
          </>
        )}
      </fieldset>
      {(problem || create.error) && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{problem ?? create.error?.message}</span>
        </div>
      )}
      <div className="actions">
        <button className="btn btn--primary" type="submit" disabled={create.isPending}>
          Save Event
        </button>
        <button className="btn" type="button" onClick={props.onDone}>
          Cancel
        </button>
      </div>
    </form>
  );
}
