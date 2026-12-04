import { type FormEvent, useState } from "react";
import { Link, useNavigate, useParams } from "react-router";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { type EvidenceOut, useEvidence, useRedact } from "./api";
import { EVIDENCE_TYPES, typeLabel } from "./format";
import "./evidence.css";

function RedactForm(props: { code: string; original: EvidenceOut }) {
  const { code, original } = props;
  const base = `/incidents/${code}/evidence`;
  const navigate = useNavigate();
  const redact = useRedact(code, original.code);
  const [file, setFile] = useState<File | null>(null);
  const [title, setTitle] = useState(`${original.title}, redacted`);
  const [type, setType] = useState(original.type);
  const [description, setDescription] = useState("");
  const [problems, setProblems] = useState<string[]>([]);

  const submit = (event: FormEvent) => {
    event.preventDefault();
    const found: string[] = [];
    if (!file) found.push("Choose the redacted file.");
    if (!title.trim()) found.push("Enter a title.");
    setProblems(found);
    if (!file || found.length > 0) return;
    const body = new FormData();
    body.append("title", title.trim());
    body.append("type", type);
    body.append("description", description);
    body.append("collected_at", new Date().toISOString());
    body.append("source_system", original.source_system);
    body.append("collection_method", `Redaction of ${original.code}`);
    body.append("file", file);
    redact.mutate(body, { onSuccess: (created) => navigate(`${base}/${created.code}`) });
  };

  return (
    <Work
      status={
        <>
          <b>{original.code}</b>
          <span className="end">nothing saved yet</span>
        </>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>Create Redaction</h1>
        </div>
      </div>
      <div className="callout">
        <Icon name="i-eye-off" style={{ color: "var(--supports)" }} />
        <div>
          <strong>Produces a new Evidence item linked redacted-from {original.code}.</strong>{" "}
          <span className="muted">
            {original.code} is not changed. The copy is open to every member unless you restrict it
            afterwards.
          </span>
        </div>
      </div>
      <form className="form" aria-label="Create Redaction" onSubmit={submit} noValidate>
        <fieldset className="fieldset">
          <legend>Redacted copy</legend>
          <div className="grid2">
            <div className="field span2">
              <label htmlFor="redacted-file">Redacted file</label>
              <input
                className="input"
                id="redacted-file"
                type="file"
                onChange={(e) => setFile(e.target.files?.[0] ?? null)}
              />
            </div>
            <div className="field">
              <label htmlFor="type">Type</label>
              <select
                className="select"
                id="type"
                value={type}
                onChange={(e) => setType(e.target.value as EvidenceOut["type"])}
              >
                {EVIDENCE_TYPES.map((t) => (
                  <option key={t} value={t}>
                    {typeLabel(t)}
                  </option>
                ))}
              </select>
            </div>
            <div className="field">
              <label htmlFor="title">Title</label>
              <input
                className="input"
                id="title"
                value={title}
                onChange={(e) => setTitle(e.target.value)}
              />
            </div>
            <div className="field span2">
              <label htmlFor="desc">What was removed</label>
              <textarea
                className="textarea"
                id="desc"
                value={description}
                onChange={(e) => setDescription(e.target.value)}
              />
            </div>
          </div>
        </fieldset>
        {(problems.length > 0 || redact.error) && (
          <div className="inline-warn" role="alert">
            <Icon name="i-warn" />
            <span>
              {problems.map((p) => (
                <span key={p} style={{ display: "block" }}>
                  {p}
                </span>
              ))}
              {redact.error && <span style={{ display: "block" }}>{redact.error.message}</span>}
            </span>
          </div>
        )}
        <div className="actions">
          <button className="btn btn--primary" type="submit" disabled={redact.isPending}>
            Save redacted copy
          </button>
          <Link className="btn" to={`${base}/${original.code}`}>
            Cancel
          </Link>
        </div>
      </form>
    </Work>
  );
}

export function EvidenceRedactPage() {
  const incident = useCurrentIncident();
  const ev = useParams().evidenceCode ?? "";
  const { data: original, error } = useEvidence(incident.code, ev);

  if (incident.your_role === "viewer") {
    return (
      <Work status={<b>{incident.code}</b>}>
        <div className="empty">
          <h3>Viewers cannot create a Redaction</h3>
          <p>Ask a Lead to make you an Analyst, or ask an Analyst to do it.</p>
        </div>
      </Work>
    );
  }
  if (error || !original) {
    return (
      <Work status={<b>{ev}</b>}>
        {error ? (
          <div className="empty" role="alert">
            <h3>Could not load this Evidence</h3>
            <p>{error.message}</p>
          </div>
        ) : (
          <Loading what="Evidence" />
        )}
      </Work>
    );
  }
  if (original.view === "restricted") {
    return (
      <Work status={<b>{ev}</b>}>
        <div className="empty">
          <h3>You are not a named member</h3>
          <p>Only named members can redact Restricted Evidence. Ask a Lead for access.</p>
        </div>
      </Work>
    );
  }
  return <RedactForm code={incident.code} original={original} />;
}
