import { type FormEvent, useState } from "react";
import { Link } from "react-router";
import { Icon } from "../../app/icon";
import { useEvidenceList } from "../evidence/api";
import { useClearSkew, useClockSkews, useSetSkew } from "./api";
import { parseOffset } from "./format";
import "./events.css";

function SkewForm(props: { incident: string; host: string; onDone: () => void }) {
  const set = useSetSkew(props.incident, props.host);
  const { data: evidence = [] } = useEvidenceList(props.incident);
  const [offset, setOffset] = useState("");
  const [cited, setCited] = useState("");
  const [note, setNote] = useState("");
  const [problem, setProblem] = useState<string | null>(null);

  function submit(e: FormEvent) {
    e.preventDefault();
    const seconds = parseOffset(offset);
    if (seconds === null) {
      setProblem("Offset must look like +3m12s, -1h or 90s.");
      return;
    }
    if (!cited) {
      setProblem("Choose the Evidence that backs this Clock Skew.");
      return;
    }
    setProblem(null);
    set.mutate(
      {
        offset_seconds: seconds,
        note,
        citations: [{ evidence: cited, stance: "supports", locator: "", excerpt: "" }],
      },
      { onSuccess: props.onDone },
    );
  }

  return (
    <form className="form" aria-label="Record Clock Skew" onSubmit={submit}>
      <div className="field">
        <label htmlFor="sk-off">Offset</label>
        <input
          className="input mono"
          id="sk-off"
          placeholder="+3m12s"
          value={offset}
          onChange={(e) => setOffset(e.target.value)}
        />
        <span className="muted">Added to the times this Host recorded.</span>
      </div>
      <div className="field">
        <label htmlFor="sk-ev">Backing Evidence</label>
        <select
          className="select"
          id="sk-ev"
          value={cited}
          onChange={(e) => setCited(e.target.value)}
        >
          <option value="">Choose Evidence</option>
          {evidence.map((v) => (
            <option key={v.code} value={v.code}>
              {v.code}
              {v.view === "full" ? ` ${v.title}` : ""}
            </option>
          ))}
        </select>
      </div>
      <div className="field">
        <label htmlFor="sk-note">Note</label>
        <input
          className="input"
          id="sk-note"
          value={note}
          onChange={(e) => setNote(e.target.value)}
        />
      </div>
      {(problem || set.error) && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{problem ?? set.error?.message}</span>
        </div>
      )}
      <div className="actions">
        <button className="btn btn--primary" type="submit" disabled={set.isPending}>
          Save Clock Skew
        </button>
        <button className="btn" type="button" onClick={props.onDone}>
          Cancel
        </button>
      </div>
    </form>
  );
}

export function ClockSkewSection(props: { incident: string; host: string; canEdit: boolean }) {
  const { data: skews = [] } = useClockSkews(props.incident);
  const clear = useClearSkew(props.incident, props.host);
  const [editing, setEditing] = useState(false);
  const skew = skews.find((s) => s.host.code === props.host);
  const evidenceBase = `/incidents/${props.incident}/evidence`;

  return (
    <section className="section" aria-labelledby="cs-h">
      <div className="section-head">
        <h2 id="cs-h">Clock Skew</h2>
      </div>
      <div className="panel">
        <div className="panel-body section">
          {skew ? (
            <>
              <div>
                <span className="code">{skew.code}</span> <span className="skew">{skew.label}</span>
                {skew.review_state !== "accepted" && (
                  <>
                    {" "}
                    <span className={`review review--${skew.review_state}`}>
                      {skew.review_state}
                    </span>
                  </>
                )}
              </div>
              <p className="muted">Corrects times this Host recorded.</p>
              <p>
                Backed by{" "}
                {skew.evidence.map((code) => (
                  <Link key={code} className="code" to={`${evidenceBase}/${code}`}>
                    {code}
                  </Link>
                ))}
              </p>
              {skew.note && <p className="muted">{skew.note}</p>}
            </>
          ) : (
            <p className="muted">No Clock Skew recorded for this Host.</p>
          )}
          {props.canEdit && !editing && (
            <div className="actions">
              <button className="btn" type="button" onClick={() => setEditing(true)}>
                <Icon name="i-plus" />
                {skew ? "Replace Clock Skew" : "Record Clock Skew"}
              </button>
              {skew && (
                <button
                  className="btn btn--quiet"
                  type="button"
                  disabled={clear.isPending}
                  onClick={() => clear.mutate()}
                >
                  Remove Clock Skew
                </button>
              )}
            </div>
          )}
          {editing && (
            <SkewForm
              incident={props.incident}
              host={props.host}
              onDone={() => setEditing(false)}
            />
          )}
        </div>
      </div>
    </section>
  );
}
