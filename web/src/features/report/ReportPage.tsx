import { Fragment, useLayoutEffect, useRef, useState } from "react";
import { Link } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCrumbSuffix, useCurrentIncident, useIsLead } from "../incidents/IncidentLayout";
import {
  type ReportFormat,
  type ReportOut,
  useApproveReport,
  useExportReport,
  useReport,
} from "./api";
import "./report.css";

type Footnote = ReportOut["footnotes"][number];

const minutes = (iso: string) => utcMinutes(iso).replace(" UTC", "");

function when(start: string, end: string | null): string {
  return end ? `${minutes(start)}–${minutes(end).slice(-5)}` : minutes(start);
}

function shortHash(sha256: string): string {
  return `sha256 ${sha256.slice(0, 6)}…${sha256.slice(-4)}`;
}

function Marks(props: { numbers: number[]; refutes?: boolean }) {
  if (props.numbers.length === 0) return null;
  return (
    <sup className={props.refutes ? "ref-refutes" : undefined}>
      {props.numbers.map((n, i) => (
        <Fragment key={n}>
          {i > 0 && ","}
          <a href={`#fn${n}`} aria-label={props.refutes ? `Footnote ${n}, refutes` : undefined}>
            {n}
          </a>
        </Fragment>
      ))}
    </sup>
  );
}

function NoteLine(props: { note: Footnote }) {
  const { note } = props;
  const what = note.restricted
    ? "Restricted Evidence"
    : [note.title, note.locator].filter(Boolean).join(", ");
  return (
    <li id={`fn${note.number}`}>
      <span className="mono">{note.number}</span>
      <span className="code">{note.evidence}</span>
      <span>
        {what}
        {note.supports.length > 0 && (
          <>
            {" "}
            <span className="muted">(supports {note.supports.join(", ")})</span>
          </>
        )}
        {note.refutes.length > 0 && (
          <>
            {" "}
            <span className="st">refutes {note.refutes.join(", ")}:</span> {note.excerpt}
          </>
        )}
      </span>
      <span className="hash">{shortHash(note.sha256)}</span>
    </li>
  );
}

const A4_HEIGHT_PX = 1123;

function Paper(props: { report: ReportOut }) {
  const { report } = props;
  const paper = useRef<HTMLElement>(null);
  const [pages, setPages] = useState(1);
  useLayoutEffect(() => {
    const el = paper.current;
    if (!el) return;
    const measure = () => setPages(Math.max(1, Math.ceil(el.scrollHeight / A4_HEIGHT_PX)));
    measure();
    if (typeof ResizeObserver === "undefined") return;
    const observer = new ResizeObserver(measure);
    observer.observe(el);
    return () => observer.disconnect();
  }, []);
  const label = report.version.label;
  return (
    <article
      ref={paper}
      className="paper"
      data-theme="light"
      aria-label={`Incident Report, ${label}`}
    >
      <header>
        <h1>Incident Report: {report.incident_title}</h1>
        <dl className="meta">
          <div>
            <dt>Incident</dt>
            <dd>
              <span className="code">{report.incident_code}</span>
            </dd>
          </div>
          <div>
            <dt>Incident Status</dt>
            <dd>
              <span className={`status status--${report.incident_status}`}>
                {report.incident_status}
              </span>
            </dd>
          </div>
          <div>
            <dt>Report version</dt>
            <dd>{label}</dd>
          </div>
          <div>
            <dt>Opened</dt>
            <dd className="mono">
              {utcMinutes(report.opened_at)} by {report.opened_by}
            </dd>
          </div>
          <div>
            <dt>Contained</dt>
            <dd className="mono">
              {report.contained_at ? utcMinutes(report.contained_at) : "not yet"}
            </dd>
          </div>
          <div>
            <dt>Approved by</dt>
            <dd className={report.version.approved_by ? undefined : "pend"}>
              {report.version.approved_by ?? "pending Lead"}
            </dd>
          </div>
        </dl>
      </header>

      <section aria-labelledby="p-sum">
        <h2 id="p-sum">Executive summary</h2>
        <p>{report.summary}</p>
      </section>

      <section aria-labelledby="p-fd">
        <h2 id="p-fd">Findings</h2>
        {report.findings.length === 0 ? (
          <p>No Finding is accepted and supported yet.</p>
        ) : (
          <ol className="fx" aria-label="Findings">
            {report.findings.map((f) => (
              <li key={f.code}>
                <span className="code">{f.code}</span>
                {f.statement}
                <Marks numbers={f.footnotes} />
                <Marks numbers={f.refuting} refutes />
              </li>
            ))}
          </ol>
        )}
      </section>

      <section aria-labelledby="p-tl">
        <h2 id="p-tl">Timeline excerpt</h2>
        <table className="table">
          <thead>
            <tr>
              <th scope="col" className="num">
                Time (UTC)
              </th>
              <th scope="col">Event</th>
              <th scope="col">Description</th>
              <th scope="col">Host</th>
              <th scope="col">Citations</th>
            </tr>
          </thead>
          <tbody>
            {report.events.map((e) => (
              <tr key={e.code}>
                <td className="num">{when(e.time, e.end_time)}</td>
                <td className="code">{e.code}</td>
                <td>
                  {e.description}
                  {e.skew && <span className="muted"> (Clock Skew {e.skew} applied)</span>}
                  {e.duration_minutes !== null && (
                    <span className="muted"> ({e.duration_minutes} min)</span>
                  )}
                </td>
                <td className="mono">{e.hosts.join(", ")}</td>
                <td>
                  {e.uncited ? (
                    <span className="noev">
                      <Icon name="dr" />
                      no Evidence
                    </span>
                  ) : (
                    <Marks numbers={e.footnotes} />
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </section>

      <section className="foot" aria-label="Footnotes">
        <ol>
          {report.footnotes.map((n) => (
            <NoteLine key={n.number} note={n} />
          ))}
        </ol>
        <div className="pageno" style={{ marginTop: "10px" }}>
          <span>
            {report.incident_code} · Incident Report · {label}
          </span>
          <span>Page 1 of {pages}</span>
        </div>
      </section>
    </article>
  );
}

function Checks(props: { report: ReportOut; code: string }) {
  const { report, code } = props;
  const base = `/incidents/${code}`;
  const reasons: Record<string, string> = {
    unsupported: "Unsupported",
    refuted: "Refuted",
    proposed: "proposed",
    rejected: "rejected",
  };
  const link = (x: ReportOut["excluded"][number]) =>
    x.code.startsWith("FD-") && x.reason !== "proposed" && x.reason !== "rejected"
      ? { to: `${base}/findings/${x.code}`, label: `Open ${x.code}` }
      : { to: `${base}/review`, label: "Open Review queue" };
  const note = (n: number) => report.footnotes.find((f) => f.number === n)?.evidence;
  return (
    <aside className="aside" aria-labelledby="chk-h">
      <div className="section-head">
        <h2 id="chk-h">Report checks</h2>
        <span className="code muted" style={{ marginLeft: "auto" }}>
          {report.version.label}
        </span>
      </div>
      <div className="checks">
        {report.excluded.map((x) => {
          const proposed = x.reason === "proposed";
          const target = link(x);
          return (
            <div
              key={x.code}
              className={proposed ? "callout callout--proposed" : "callout callout--warn"}
            >
              <Icon
                name={proposed ? "proposed" : "dr"}
                style={{ color: proposed ? "var(--proposed)" : "var(--warn)" }}
              />
              <div>
                <strong>
                  <span className="code">{x.code}</span> excluded: {reasons[x.reason]}.
                </strong>{" "}
                <span className="muted">{x.detail}</span> <Link to={target.to}>{target.label}</Link>
              </div>
            </div>
          );
        })}
        {report.refuting.map((x) => (
          <div key={x.code} className="callout callout--refutes">
            <Icon name="cocked" style={{ color: "var(--refutes)" }} />
            <div>
              <strong>
                <span className="code">{x.code}</span> has {plural(x.count, "refuting Citation")}.
              </strong>{" "}
              <span className="muted">
                {x.footnotes.map((n) => note(n)).join(", ")} is listed as footnote{" "}
                {x.footnotes.join(", ")} so readers see it.
              </span>{" "}
              <Link to={`${base}/findings/${x.code}`}>Open {x.code}</Link>
            </div>
          </div>
        ))}
        {report.uncited_events.length > 0 && (
          <div className="callout callout--warn">
            <Icon name="dr" style={{ color: "var(--warn)" }} />
            <div>
              <strong>{plural(report.uncited_events.length, "Event")} without Evidence.</strong>{" "}
              <span className="muted">
                {report.uncited_events.join(", ")} flagged in the excerpt.
              </span>{" "}
              <Link to={`${base}/timeline`}>Open Timeline</Link>
            </div>
          </div>
        )}
      </div>
      <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
        <dt>Version</dt>
        <dd>{report.version.label}</dd>
        <dt>Approved by</dt>
        <dd>{report.version.approved_by ?? "pending Lead"}</dd>
        <dt>Included</dt>
        <dd>
          {plural(report.counts.findings, "Finding")}, {plural(report.counts.events, "Event")},{" "}
          {plural(report.counts.citations, "Citation")}
        </dd>
      </dl>
    </aside>
  );
}

const EXPORTS: { format: ReportFormat; label: string }[] = [
  { format: "pdf", label: "Export PDF" },
  { format: "markdown", label: "Export Markdown" },
  { format: "json", label: "Export JSON" },
];

export function ReportPage() {
  const incident = useCurrentIncident();
  const isLead = useIsLead();
  const query = useReport(incident.code);
  const exporter = useExportReport(incident.code);
  const approve = useApproveReport(incident.code);
  const report = query.data;
  useCrumbSuffix(report?.version.label);
  const error = query.error ?? exporter.error ?? approve.error;

  return (
    <Work
      aside={report && <Checks report={report} code={incident.code} />}
      status={
        report ? (
          <>
            <b>Report {report.version.label}</b>
            <span>
              {plural(report.counts.findings, "Finding")} included · {report.counts.excluded}{" "}
              excluded
            </span>
            <span>{plural(report.counts.citations, "footnote")}</span>
            <span className="end">
              {report.version.approved_by
                ? `approved by ${report.version.approved_by}`
                : "approval pending Lead"}
            </span>
          </>
        ) : (
          <b>Report</b>
        )
      }
    >
      <div className="toolbar" role="toolbar" aria-label="Report actions">
        <span className="lock">
          <Icon name="i-lock" />
          Accepted claims only <b>on</b>
        </span>
        <div className="sp">
          <button className="btn" type="button" onClick={() => window.print()}>
            <Icon name="i-print" />
            Print
          </button>
          {EXPORTS.map((x) => (
            <button
              key={x.format}
              className="btn"
              type="button"
              title={x.format === "json" && !isLead ? "Lead only" : undefined}
              disabled={exporter.isPending || (x.format === "json" && !isLead)}
              onClick={() => exporter.mutate(x.format)}
            >
              <Icon name="i-down" />
              {x.label}
            </button>
          ))}
          <button
            className="btn btn--primary"
            type="button"
            title="Lead only"
            disabled={!isLead || !report || report.version.approved || approve.isPending}
            onClick={() => approve.mutate()}
          >
            <Icon name="i-check" />
            {report?.version.approved ? "Approved" : "Approve Report"}
          </button>
        </div>
      </div>
      {error && (
        <p className="error" role="alert">
          {error.message}
        </p>
      )}
      {report ? <Paper report={report} /> : !error && <Loading what="Incident Report" />}
    </Work>
  );
}
