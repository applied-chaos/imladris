import { type FormEvent, useId, useState } from "react";
import { Link } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { parseRetentionYears, type RetentionYears } from "../../app/retention";
import { useSession } from "../../app/session";
import { Frame, Loading, Work } from "../../app/shell";
import { formatSize } from "../evidence/format";
import {
  type ClosedIncident,
  type Overview,
  type Tombstone,
  useOverview,
  usePreview,
  usePurge,
  useSetDefault,
} from "./api";
import "./retention.css";

const day = (iso: string) => utcMinutes(iso).slice(0, 10);
const abbreviate = (sha: string) => `${sha.slice(0, 8)}…${sha.slice(-8)}`;

function PurgeMark(props: { state: ClosedIncident["purge"] }) {
  if (props.state === "eligible") {
    return (
      <span className="mark mark--refutes">
        <Icon name="i-warn" />
        eligible
      </span>
    );
  }
  if (props.state === "purged") {
    return (
      <span className="mark">
        <Icon name="i-lock" />
        purged
      </span>
    );
  }
  return (
    <span className="mark mark--unsupported">
      <Icon name="i-clock" />
      not yet
    </span>
  );
}

function ClosedTable(props: {
  rows: ClosedIncident[];
  selected: string | undefined;
  onSelect: (code: string) => void;
}) {
  return (
    <section className="section" aria-labelledby="cl-h">
      <div className="section-head">
        <h2 id="cl-h">Closed Incidents</h2>
        <span className="muted">{props.rows.length} closed</span>
      </div>
      <table className="table ret">
        <thead>
          <tr>
            <th scope="col">Code</th>
            <th scope="col">Title</th>
            <th scope="col">Incident Status</th>
            <th scope="col" className="num">
              Closed
            </th>
            <th scope="col">Set by</th>
            <th scope="col">Retention Period</th>
            <th scope="col" className="num">
              Expires
            </th>
            <th scope="col">Purge</th>
          </tr>
        </thead>
        <tbody>
          {props.rows.map((r) => (
            <tr
              key={r.code}
              className={r.purge === "purged" ? "is-tomb" : undefined}
              aria-selected={r.code === props.selected ? true : undefined}
            >
              <td className="code">
                {r.purge === "purged" ? (
                  r.code
                ) : (
                  <button className="ret-pick" type="button" onClick={() => props.onSelect(r.code)}>
                    {r.code}
                  </button>
                )}
              </td>
              <td className="title" title={r.title}>
                {r.title}
              </td>
              <td>
                <span className={`status status--${r.status}`}>{r.status}</span>
              </td>
              <td className="num mono">{day(r.closed_at)}</td>
              <td>{r.set_by}</td>
              <td>{plural(r.years, "year")}</td>
              <td className="num mono">{day(r.expires_at)}</td>
              <td>
                <PurgeMark state={r.purge} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}

function Tombstones(props: { items: Tombstone[] }) {
  return (
    <section className="section" aria-labelledby="tb-h">
      <div className="section-head">
        <h2 id="tb-h">Tombstones</h2>
        <span className="muted">What remains after a Purge</span>
      </div>
      {props.items.length === 0 && <p className="muted">Nothing has been purged.</p>}
      {props.items.map((t) => (
        <details className="ret-tomb panel" key={t.code} open>
          <summary className="panel-head">
            <span className="code">{t.code}</span>
            <strong>{t.title}</strong>
            <span className="muted" style={{ marginLeft: "auto" }}>
              purged {utcMinutes(t.purged_at)}
            </span>
          </summary>
          <div className="panel-body">
            <dl className="ret-kv">
              <dt>Id</dt>
              <dd className="code">{t.code}</dd>
              <dt>Title</dt>
              <dd>{t.title}</dd>
              <dt>Opened</dt>
              <dd className="mono">{utcMinutes(t.opened_at)}</dd>
              <dt>Closed</dt>
              <dd className="mono">{utcMinutes(t.closed_at)}</dd>
              <dt>Purged</dt>
              <dd className="mono">{utcMinutes(t.purged_at)}</dd>
              <dt>Purging Author</dt>
              <dd>{t.purged_by}, Admin</dd>
              <dt>Hash manifest</dt>
              <dd>
                {plural(t.manifest.length, "Evidence hash", "Evidence hashes")} ·{" "}
                <span className="hash">sha256 {abbreviate(t.manifest_sha256)}</span>
              </dd>
              {!t.bytes_removed && (
                <>
                  <dt>Bytes</dt>
                  <dd>Some stored bytes are still to be removed. Repeat the Purge to finish.</dd>
                </>
              )}
            </dl>
          </div>
        </details>
      ))}
    </section>
  );
}

function DefaultPeriod(props: { overview: Overview }) {
  const uid = useId();
  const save = useSetDefault();
  const [years, setYears] = useState<RetentionYears>(props.overview.default_years);
  return (
    <section className="section" aria-labelledby="def-h">
      <div className="section-head">
        <h2 id="def-h">Default Retention Period</h2>
        <span className="muted">System setting</span>
      </div>
      <form
        className="ret-set"
        onSubmit={(e: FormEvent) => {
          e.preventDefault();
          save.mutate(years);
        }}
      >
        <div className="field">
          <label htmlFor={`${uid}-def`}>Default for new Incidents</label>
          <select
            className="select"
            id={`${uid}-def`}
            value={years}
            onChange={(e) => {
              const next = parseRetentionYears(e.target.value);
              if (next) setYears(next);
            }}
          >
            {props.overview.allowed_years.map((n) => (
              <option key={n} value={n}>
                {plural(n, "year")}
              </option>
            ))}
          </select>
        </div>
        <button className="btn" type="submit" disabled={save.isPending}>
          Save default
        </button>
      </form>
      {save.error && (
        <p className="error" role="alert">
          {save.error.message}
        </p>
      )}
      <p className="muted" style={{ margin: 0, fontSize: "var(--t-sm)" }}>
        Leads set each Incident's Retention Period on Incident Status. A change here applies only to
        Incidents closed afterwards, and is recorded in the system audit history.
      </p>
    </section>
  );
}

function PurgePanel(props: { code: string }) {
  const uid = useId();
  const { data: preview } = usePreview(props.code);
  const purge = usePurge(props.code);
  const [typed, setTyped] = useState("");
  const matches = typed === props.code;

  return (
    <aside className="aside" aria-labelledby="pg-h">
      <div className="section-head">
        <h2 id="pg-h">
          Purge <span className="code">{props.code}</span>
        </h2>
      </div>
      {!preview ? (
        <Loading what="Purge preview" />
      ) : (
        <>
          <p className="ret-grp">
            {preview.title}{" "}
            <span className="muted">
              · closed {day(preview.closed_at)} · {preview.eligible ? "expired" : "expires"}{" "}
              {day(preview.expires_at)}
            </span>
          </p>

          <div className="section">
            <h3 className="ret-grp">Removed for good</h3>
            <ul className="ret-rm">
              <li>
                <Icon name="i-x" style={{ color: "var(--refutes)" }} />
                <span>
                  <strong>Evidence bytes:</strong> {plural(preview.evidence_items, "item")},{" "}
                  {formatSize(preview.evidence_bytes)}
                </span>
              </li>
              <li>
                <Icon name="i-x" style={{ color: "var(--refutes)" }} />
                <span>
                  <strong>Incident data:</strong>{" "}
                  {preview.case_data.map((c) => `${c.count} ${c.label}`).join(", ")}
                  {preview.case_data.length > 0 && ", "}Chain of Custody and audit entries
                </span>
              </li>
            </ul>
          </div>

          <div className="section">
            <h3 className="ret-grp">Kept as a tombstone</h3>
            <ul className="ret-rm">
              <li>
                <Icon name="i-check" style={{ color: "var(--supports)" }} />
                <span>Id, title and dates (opened, closed, purged)</span>
              </li>
              <li>
                <Icon name="i-check" style={{ color: "var(--supports)" }} />
                <span>Purging Author: you</span>
              </li>
              <li>
                <Icon name="i-check" style={{ color: "var(--supports)" }} />
                <span>
                  Hash manifest:{" "}
                  {plural(preview.manifest_hashes, "Evidence hash", "Evidence hashes")}, manifest{" "}
                  <span className="hash">sha256 {abbreviate(preview.manifest_sha256)}</span>
                </span>
              </li>
            </ul>
          </div>

          <form
            className="section"
            onSubmit={(e: FormEvent) => {
              e.preventDefault();
              if (matches && preview.eligible) purge.mutate(props.code);
            }}
          >
            <div className="field">
              <label htmlFor={`${uid}-conf`}>Type {props.code} to confirm</label>
              <input
                className="input mono"
                id={`${uid}-conf`}
                autoComplete="off"
                aria-describedby={`${uid}-conf-h`}
                value={typed}
                onChange={(e) => setTyped(e.target.value)}
              />
              <span className="hint" id={`${uid}-conf-h`}>
                {matches ? `Matches ${props.code}.` : `Does not match ${props.code} yet.`}
              </span>
            </div>
            {purge.error && (
              <p className="error" role="alert">
                {purge.error.message}
              </p>
            )}
            <div>
              <button
                className="btn btn--purge"
                type="submit"
                disabled={!matches || !preview.eligible || purge.isPending}
                aria-describedby={`${uid}-why`}
              >
                <Icon name="i-x" />
                Purge {props.code}
              </button>
              <span className="ret-why" id={`${uid}-why`}>
                {preview.eligible
                  ? "Stays disabled until the typed code matches exactly."
                  : "Not available: the Retention Period has not expired."}
              </span>
            </div>
          </form>

          <div className="callout callout--refutes">
            <Icon name="cocked" style={{ color: "var(--refutes)" }} />
            <div>
              <strong>Purge is the only hard delete in the system.</strong>{" "}
              <span className="muted">
                It cannot be undone and is recorded in the system audit history.
              </span>
            </div>
          </div>
        </>
      )}
    </aside>
  );
}

export function RetentionPage() {
  const { me } = useSession();
  const { data: overview } = useOverview(me.is_admin);
  const [query, setQuery] = useState("");
  const [picked, setPicked] = useState<string>();

  const rows = (overview?.closed ?? []).filter((r) =>
    r.code.toLowerCase().includes(query.trim().toLowerCase()),
  );
  const selected =
    rows.find((r) => r.code === picked && r.purge !== "purged")?.code ??
    rows.find((r) => r.purge === "eligible")?.code;
  const { data: preview } = usePreview(selected);
  const count = (state: ClosedIncident["purge"]) =>
    (overview?.closed ?? []).filter((r) => r.purge === state).length;

  return (
    <Frame
      railLabel="Administration navigation"
      rail={
        <nav className="nav" aria-label="Administration">
          <Link to="/admin/retention" aria-current="page">
            Retention and Purge
          </Link>
        </nav>
      }
      crumbs={
        <>
          <span>Administration</span>
          <span aria-hidden="true">/</span>
          <span aria-current="page">Retention and Purge</span>
        </>
      }
      search={
        <div className="search">
          <input
            className="input"
            type="search"
            placeholder="Search Incident codes"
            aria-label="Search closed Incidents"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
          />
        </div>
      }
    >
      <Work
        aside={me.is_admin && selected ? <PurgePanel key={selected} code={selected} /> : undefined}
        status={
          overview ? (
            <>
              {selected && <b>{selected}</b>}
              {preview && (
                <>
                  <span>{preview.eligible ? "eligible for Purge" : "not yet eligible"}</span>
                  <span>
                    {preview.evidence_items} Evidence, {formatSize(preview.evidence_bytes)}
                  </span>
                </>
              )}
              <span className="end">
                {count("eligible")} eligible · {count("not_yet")} not yet · {count("purged")} purged
              </span>
            </>
          ) : (
            <b>Retention and Purge</b>
          )
        }
      >
        <div className="head">
          <div className="head-text">
            <h1>Retention and Purge</h1>
          </div>
        </div>
        {!me.is_admin ? (
          <p className="muted">Only an Admin can manage retention.</p>
        ) : !overview ? (
          <Loading what="Retention and Purge" />
        ) : (
          <>
            <div className="callout">
              <Icon name="i-eye-off" />
              <div>
                <strong>Metadata only.</strong>{" "}
                <span className="muted">
                  Admins have no automatic access to any Incident. This page shows each Incident's
                  code, title, Incident Status and retention dates, never its contents.
                </span>
              </div>
            </div>
            <ClosedTable rows={rows} selected={selected} onSelect={setPicked} />
            <Tombstones items={overview.tombstones} />
            <DefaultPeriod overview={overview} />
          </>
        )}
      </Work>
    </Frame>
  );
}
