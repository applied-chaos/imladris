import { type FormEvent, useEffect, useState } from "react";
import { useNavigate } from "react-router";
import { Icon } from "../../app/icon";
import { ROLE_LABEL, type Role } from "../../app/roles";
import { useSession } from "../../app/session";
import { useCreateIncident } from "./api";
import { MemberPicker } from "./MemberPicker";

type Row = { key: number; username: string; role: Role };

const INITIAL_ROLE_OPTIONS: readonly Role[] = ["analyst", "lead", "viewer"];
const emptyRow = (key: number): Row => ({ key, username: "", role: "analyst" });

function ErrorText(props: { id: string; children: string }) {
  return (
    <span className="error" id={props.id}>
      <Icon name="i-warn" style={{ width: 12, height: 12, verticalAlign: -1, marginRight: 4 }} />
      {props.children}
    </span>
  );
}

export function NewIncidentForm(props: { onErrors: (count: number) => void }) {
  const { me } = useSession();
  const navigate = useNavigate();
  const create = useCreateIncident();
  const [title, setTitle] = useState("");
  const [summary, setSummary] = useState("");
  const [rows, setRows] = useState<Row[]>([emptyRow(1)]);
  const [nextKey, setNextKey] = useState(2);
  const [titleMissing, setTitleMissing] = useState(false);

  const apiError = create.error?.message;
  const { onErrors } = props;
  useEffect(
    () => onErrors(Number(titleMissing) + Number(Boolean(apiError))),
    [onErrors, titleMissing, apiError],
  );

  const clear = () => {
    setTitle("");
    setSummary("");
    setRows([emptyRow(nextKey)]);
    setNextKey((k) => k + 1);
    setTitleMissing(false);
    create.reset();
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (!title.trim()) {
      setTitleMissing(true);
      return;
    }
    const members = rows
      .filter((r) => r.username.trim())
      .map((r) => ({ username: r.username.trim(), role: r.role }));
    create.mutate(
      { title: title.trim(), summary, members },
      { onSuccess: (incident) => navigate(`/incidents/${incident.code}/members`) },
    );
  };

  const update = (key: number, change: Partial<Row>) =>
    setRows((rs) => rs.map((r) => (r.key === key ? { ...r, ...change } : r)));

  return (
    <aside className="aside" aria-labelledby="new-h">
      <div className="section-head">
        <h2 id="new-h">New Incident</h2>
      </div>
      <form className="section" noValidate onSubmit={submit} onReset={clear}>
        <div className="field">
          <label htmlFor="f-title">Title</label>
          <input
            className="input"
            id="f-title"
            type="text"
            placeholder="Short name for the investigation"
            aria-invalid={titleMissing || undefined}
            aria-describedby={titleMissing ? "f-title-err" : undefined}
            value={title}
            onChange={(e) => {
              setTitle(e.target.value);
              if (e.target.value.trim()) setTitleMissing(false);
            }}
          />
          {titleMissing && <ErrorText id="f-title-err">Title is required</ErrorText>}
        </div>
        <div className="field">
          <label htmlFor="f-sum">Summary</label>
          <textarea
            className="textarea"
            id="f-sum"
            placeholder="What was reported, and by whom"
            value={summary}
            onChange={(e) => setSummary(e.target.value)}
          />
        </div>
        <fieldset
          className="section"
          style={{ border: 0, padding: 0, margin: 0, minWidth: 0 }}
          aria-describedby={apiError ? "f-members-err" : undefined}
        >
          <legend className="label" style={{ padding: 0, marginBottom: "var(--u)" }}>
            Initial members
          </legend>
          <div className="member-row">
            <input
              className="input"
              type="text"
              value={me.username}
              aria-label="Member 1"
              readOnly
            />
            <select className="select" aria-label="Role of member 1" disabled value="lead">
              <option value="lead">Lead</option>
            </select>
            <span />
          </div>
          {rows.map((row, index) => {
            const n = index + 2;
            return (
              <div className="member-row" key={row.key}>
                <MemberPicker
                  label={`Member ${n}`}
                  placeholder="Member"
                  value={row.username}
                  onChange={(username) => update(row.key, { username })}
                />
                <select
                  className="select"
                  aria-label={`Role of member ${n}`}
                  value={row.role}
                  onChange={(e) => update(row.key, { role: e.target.value as Role })}
                >
                  {INITIAL_ROLE_OPTIONS.map((r) => (
                    <option key={r} value={r}>
                      {ROLE_LABEL[r]}
                    </option>
                  ))}
                </select>
                <button
                  className="btn"
                  type="button"
                  aria-label={`Remove member ${n}`}
                  onClick={() => setRows((rs) => rs.filter((r) => r.key !== row.key))}
                >
                  <Icon name="i-x" />
                </button>
              </div>
            );
          })}
          <div>
            <button
              className="btn btn--quiet btn--sm"
              type="button"
              onClick={() => {
                setRows((rs) => [...rs, emptyRow(nextKey)]);
                setNextKey((k) => k + 1);
              }}
            >
              <Icon name="i-plus" />
              Add member
            </button>
          </div>
          {apiError && <ErrorText id="f-members-err">{apiError}</ErrorText>}
          <span className="muted" style={{ fontSize: "var(--t-xs)" }}>
            You are added as Lead. Agents get tokens after creation.
          </span>
        </fieldset>
        <div className="field">
          <label htmlFor="f-ret">Retention Period</label>
          <select className="select" id="f-ret" disabled aria-describedby="f-ret-hint">
            <option>Not set</option>
          </select>
          <span className="hint" id="f-ret-hint">
            Set by a Lead after close.
          </span>
        </div>
        <div style={{ display: "flex", gap: "calc(var(--u) * 2)" }}>
          <button className="btn btn--primary" type="submit" disabled={create.isPending}>
            Create Incident
          </button>
          <button className="btn" type="reset">
            Clear
          </button>
        </div>
      </form>
      <p className="muted" style={{ fontSize: "var(--t-xs)" }}>
        New Incidents start with Incident Status{" "}
        <span className="status status--open" style={{ verticalAlign: "middle" }}>
          open
        </span>
        . Admins see no Incident unless added as a member.
      </p>
    </aside>
  );
}
