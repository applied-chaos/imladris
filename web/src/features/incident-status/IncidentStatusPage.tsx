import { type FormEvent, useId, useState } from "react";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { parseRetentionYears, RETENTION_YEARS, type RetentionYears } from "../../app/retention";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident, useIsLead } from "../incidents/IncidentLayout";
import {
  type IncidentStatusOut,
  type Phase,
  type StatusChange,
  useChangeStatus,
  useIncidentStatus,
  useReopen,
} from "./api";
import "./incident-status.css";

const capitalise = (s: string) => s.charAt(0).toUpperCase() + s.slice(1);

function Steps(props: { phases: Phase[] }) {
  return (
    <nav aria-label="Incident Status phases">
      <ol className="phase-steps">
        {props.phases.map((p) => (
          <li
            key={p.status}
            data-state={p.state}
            aria-current={p.state === "current" ? "step" : undefined}
          >
            <span className="step-name">
              {p.state === "done" ? (
                <Icon name="i-check" />
              ) : p.state === "current" ? (
                <span className="dot" aria-hidden="true" />
              ) : (
                <span className="ring" aria-hidden="true" />
              )}
              {p.status} <span className="sr">({p.state})</span>
            </span>
            <span className="when">{p.reached_at ? utcMinutes(p.reached_at) : "not yet"}</span>
          </li>
        ))}
      </ol>
    </nav>
  );
}

function Chip(props: { status: string }) {
  return <span className={`status status--${props.status}`}>{props.status}</span>;
}

function Events(props: { changes: StatusChange[] }) {
  return (
    <section className="section" aria-labelledby="hist-h">
      <div className="section-head">
        <h2 id="hist-h">Status changes as Events</h2>
        <span className="muted">Each change is recorded as an Event on the Timeline</span>
      </div>
      {props.changes.length === 0 ? (
        <p className="muted">No status changes yet.</p>
      ) : (
        <ol className="status-evt">
          {props.changes.map((c) => (
            <li key={c.event}>
              <span className="code">{c.event}</span>
              <span className="mono">{utcMinutes(c.at)}</span>
              <div>
                {c.from_status && (
                  <>
                    <Chip status={c.from_status} /> →{" "}
                  </>
                )}
                <Chip status={c.to_status} />
                <div className="note">{c.note}</div>
                <div className="by">{c.by}, Lead</div>
              </div>
            </li>
          ))}
        </ol>
      )}
    </section>
  );
}

function Audit(props: { status: IncidentStatusOut }) {
  const { status } = props;
  return (
    <section className="section" aria-labelledby="aud-h">
      <div className="section-head">
        <h2 id="aud-h">Audit</h2>
        <span className="muted">Append-only</span>
      </div>
      <table className="table">
        <thead>
          <tr>
            <th scope="col">Change</th>
            <th scope="col">From</th>
            <th scope="col">To</th>
            <th scope="col">Author</th>
            <th scope="col">Note</th>
            <th scope="col" className="num">
              When
            </th>
          </tr>
        </thead>
        <tbody>
          {status.changes.map((c) => (
            <tr key={c.event}>
              <td>{c.kind === "reopen" ? "Incident reopened" : "Incident Status"}</td>
              <td>
                {c.from_status ? (
                  <Chip status={c.from_status} />
                ) : (
                  <span className="muted">none</span>
                )}
              </td>
              <td>
                <Chip status={c.to_status} />
              </td>
              <td>{c.by}</td>
              <td>{c.note}</td>
              <td className="num">{utcMinutes(c.at)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}

function ChangeForm(props: { code: string; status: IncidentStatusOut }) {
  const { status } = props;
  const uid = useId();
  const change = useChangeStatus(props.code);
  const [note, setNote] = useState("");
  const [years, setYears] = useState<RetentionYears>(status.default_retention_years);
  const next = status.next;
  const closing = next === "closed";

  const submit = (to: NonNullable<typeof next>) => {
    change.mutate(to === "closed" ? { to, note, retention_years: years } : { to, note }, {
      onSuccess: () => setNote(""),
    });
  };

  return (
    <>
      <form
        className="section"
        aria-labelledby="act-h"
        onSubmit={(e: FormEvent) => {
          e.preventDefault();
          if (next && !closing) submit(next);
        }}
      >
        <div className="field">
          <label htmlFor={`${uid}-note`}>Note for the Event</label>
          <textarea
            className="textarea"
            id={`${uid}-note`}
            aria-describedby={`${uid}-hint`}
            value={note}
            maxLength={1500}
            required
            onChange={(e) => setNote(e.target.value)}
          />
          <span className="hint" id={`${uid}-hint`}>
            Required. Recorded on the Timeline and in the audit.
          </span>
        </div>
        {next && !closing && (
          <div style={{ display: "flex", gap: "calc(var(--u)*2)" }}>
            <button className="btn btn--primary" type="submit" disabled={change.isPending}>
              Move to {next}
            </button>
          </div>
        )}
      </form>
      <div className="section">
        {closing && (
          <div className="field">
            <label htmlFor={`${uid}-years`}>Retention Period</label>
            <select
              className="select"
              id={`${uid}-years`}
              aria-describedby={`${uid}-years-hint`}
              value={years}
              onChange={(e) => {
                const next = parseRetentionYears(e.target.value);
                if (next) setYears(next);
              }}
            >
              {RETENTION_YEARS.map((n) => (
                <option key={n} value={n}>
                  {plural(n, "year")}
                </option>
              ))}
            </select>
            <span className="hint" id={`${uid}-years-hint`}>
              How long the Incident is kept after closing. An Admin can then approve a Purge.
            </span>
          </div>
        )}
        <div>
          <button
            className={closing ? "btn btn--primary" : "btn"}
            type="button"
            disabled={!closing || change.isPending || note.trim() === ""}
            aria-describedby={`${uid}-close-why`}
            onClick={() => submit("closed")}
          >
            {!closing && <Icon name="i-lock" />}
            Close Incident
          </button>
          <span className="close-why" id={`${uid}-close-why`}>
            {status.close_blocked
              ? `Not available: ${status.close_blocked.charAt(0).toLowerCase()}${status.close_blocked.slice(1)}`
              : "Closing makes the Incident read-only until a Lead reopens it."}
          </span>
        </div>
        {change.error && (
          <p className="error" role="alert">
            {change.error.message}
          </p>
        )}
      </div>
    </>
  );
}

function ReopenForm(props: { code: string }) {
  const uid = useId();
  const reopen = useReopen(props.code);
  const [note, setNote] = useState("");
  return (
    <form
      className="section"
      aria-labelledby="act-h"
      onSubmit={(e: FormEvent) => {
        e.preventDefault();
        reopen.mutate({ note }, { onSuccess: () => setNote("") });
      }}
    >
      <div className="field">
        <label htmlFor={`${uid}-note`}>Why reopen</label>
        <textarea
          className="textarea"
          id={`${uid}-note`}
          aria-describedby={`${uid}-hint`}
          value={note}
          maxLength={1500}
          required
          onChange={(e) => setNote(e.target.value)}
        />
        <span className="hint" id={`${uid}-hint`}>
          Required. Recorded on the Timeline and in the audit.
        </span>
      </div>
      {reopen.error && (
        <p className="error" role="alert">
          {reopen.error.message}
        </p>
      )}
      <div>
        <button className="btn btn--primary" type="submit" disabled={reopen.isPending}>
          Reopen Incident
        </button>
      </div>
    </form>
  );
}

export function IncidentStatusPage() {
  const incident = useCurrentIncident();
  const { data: status } = useIncidentStatus(incident.code);
  const isLead = useIsLead();
  const closed = status?.read_only ?? false;

  const aside = status && (
    <aside className="aside" aria-labelledby="act-h">
      <div className="section-head">
        <h2 id="act-h">{closed ? "Reopen Incident" : "Change Incident Status"}</h2>
      </div>
      {isLead ? (
        closed ? (
          <ReopenForm code={incident.code} />
        ) : (
          <ChangeForm code={incident.code} status={status} />
        )
      ) : (
        <p className="muted">Only a Lead can change Incident Status.</p>
      )}
      <div className="section">
        <ul className="status-rules">
          <li>Only a Lead can change Incident Status.</li>
          <li>Closing makes the Incident read-only until a Lead reopens it.</li>
          <li>A Retention Period is set when the Incident closes.</li>
        </ul>
        {status.retention && (
          <p className="muted">
            Retention Period: {plural(status.retention.years, "year")}, set by{" "}
            {status.retention.set_by}, expires{" "}
            {utcMinutes(status.retention.expires_at).slice(0, 10)}.
          </p>
        )}
      </div>
    </aside>
  );

  const footer = status ? (
    <>
      <b>{incident.code}</b>
      <span>{status.status}</span>
      {status.next && <span>next: {status.next}</span>}
      <span className="end">
        {status.changes.length} status changes · {closed ? "read-only" : "read-write"}
      </span>
    </>
  ) : (
    <b>{incident.code}</b>
  );

  return (
    <Work aside={aside} status={footer}>
      {status ? (
        <>
          <div className="head">
            <div className="head-text">
              <h1>
                {capitalise(status.status)} since {utcMinutes(status.since)}
              </h1>
            </div>
          </div>
          <Steps phases={status.phases} />
          <Events changes={status.changes} />
          <Audit status={status} />
        </>
      ) : (
        <Loading what="Incident Status" />
      )}
    </Work>
  );
}
