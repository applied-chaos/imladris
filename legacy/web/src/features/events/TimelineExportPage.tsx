import { useState } from "react";
import { Link } from "react-router";
import { digest, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { useSession } from "../../app/session";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { useObservations } from "../observations/api";
import { AddEventForm } from "./AddEventForm";
import { type ExportFormat, useExports, useExportTimeline, useTimeline } from "./api";
import { FilterPanel } from "./FilterPanel";
import { activeChips, toFilterBody } from "./filters";
import { clock, utcDay } from "./format";
import { TimelineBlock } from "./TimelineTable";
import { useTimelineState } from "./useTimelineState";
import "./events.css";

const FORMATS: { value: ExportFormat; label: string; note: string; button: string }[] = [
  {
    value: "pdf",
    label: "Timeline report (PDF)",
    note: "Printable, light paper, footnoted to Citations.",
    button: "Export PDF",
  },
  {
    value: "csv",
    label: "CSV",
    note: "One row per Event, one column per shown column.",
    button: "Export CSV",
  },
  {
    value: "json",
    label: "JSON",
    note: "Full Event records for scripts and other tools.",
    button: "Export JSON",
  },
  {
    value: "stix",
    label: "STIX 2.1 bundle",
    note: "Events carried as an imladris extension (ADR 0008).",
    button: "Export STIX 2.1 bundle",
  },
];

export function TimelineExportPage() {
  const incident = useCurrentIncident();
  const code = incident.code;
  const { me } = useSession();
  const state = useTimelineState();
  const { filters, columns } = state;
  const timeline = useTimeline(code, filters, columns);
  const { data: observations = [] } = useObservations(code);
  const { data: exports = [] } = useExports(code);
  const exportTimeline = useExportTimeline(code);
  const [format, setFormat] = useState<ExportFormat>("pdf");
  const [adding, setAdding] = useState(false);
  const canWrite = incident.your_role !== "viewer";
  const [original, setOriginal] = useState(false);
  const [citations, setCitations] = useState(true);
  const [proposed, setProposed] = useState(true);

  const label = (c: string) => {
    const o = observations.find((x) => x.code === c);
    return o ? `${c} ${o.name}` : c;
  };
  const chips = activeChips(filters, label);
  const data = timeline.data;
  const acceptedOnly = filters.review.length > 0 && !filters.review.includes("proposed");
  const last = exports[0];
  const chosen = FORMATS.find((f) => f.value === format) ?? FORMATS[0];
  const timelineSearch = state.search ? `?${state.search}` : "";

  const status = (
    <>
      <b>Export</b>
      <span>
        {chosen?.label}
        {data ? `, ${data.matched} Events` : ""}
      </span>
      {data && (
        <span className="end">
          {data.matched} of {data.total} Events · {data.uncited} without Evidence
        </span>
      )}
    </>
  );

  const aside = (
    <aside className="aside ex" aria-labelledby="ex-h">
      <div className="section-head">
        <h2 id="ex-h">Export Timeline</h2>
      </div>

      <fieldset>
        <legend>Format</legend>
        {FORMATS.map((f) => (
          <label className="opt" key={f.value}>
            <input
              type="radio"
              name="fmt"
              checked={format === f.value}
              onChange={() => setFormat(f.value)}
            />
            <span>{f.label}</span>
            <small>{f.note}</small>
          </label>
        ))}
      </fieldset>

      <section aria-labelledby="sc-h" style={{ display: "flex", flexDirection: "column", gap: 8 }}>
        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "baseline" }}>
          <h3 id="sc-h">Scope</h3>
          <Link
            to={`/incidents/${code}/timeline${timelineSearch}`}
            style={{ fontSize: "var(--t-xs)" }}
          >
            Change filter
          </Link>
        </div>
        <p style={{ margin: 0 }}>
          <b style={{ color: "var(--text-strong)" }}>
            {data
              ? `Uses the current filter and columns: ${data.matched} of ${data.total} Events, ${data.columns.length} columns`
              : "Uses the current filter and columns"}
          </b>
        </p>
        <ul
          className="chips"
          aria-label="Active filters, read only"
          style={{ listStyle: "none", padding: 0, margin: 0 }}
        >
          {chips.map((c) => (
            <li className="chip" key={c.id}>
              {c.name}: <b>{c.value}</b>
            </li>
          ))}
        </ul>
      </section>

      <fieldset>
        <legend>Options</legend>
        <p className="muted" style={{ margin: 0 }}>
          Times are in UTC with Clock Skew applied. Always.
        </p>
        <label className="opt">
          <input
            type="checkbox"
            checked={original}
            onChange={(e) => setOriginal(e.target.checked)}
          />
          <span>Include original timestamps</span>
        </label>
        <label className="opt">
          <input
            type="checkbox"
            checked={citations}
            onChange={(e) => setCitations(e.target.checked)}
          />
          <span>
            Include Citations <span className="muted">(Evidence codes and hashes)</span>
          </span>
        </label>
        <label className={acceptedOnly ? "opt is-off" : "opt"}>
          <input
            type="checkbox"
            checked={acceptedOnly ? false : proposed}
            disabled={acceptedOnly}
            onChange={(e) => setProposed(e.target.checked)}
          />
          <span>Include proposed claims</span>
          {acceptedOnly && (
            <small>
              <Icon name="i-lock" />
              Current filter shows accepted only.
            </small>
          )}
        </label>
      </fieldset>

      <div className="callout callout--warn">
        <Icon name="i-lock" style={{ color: "var(--warn)" }} />
        <div>
          <span className="mark mark--restricted">Restricted</span>{" "}
          <span className="muted">
            Excerpts from Restricted Evidence are never exported; their code and hash are.
          </span>
        </div>
      </div>
      <p className="muted" style={{ margin: 0 }}>
        The export is recorded in the Incident's audit history with your name, the filter and a hash
        of the file.
      </p>

      {last && (
        <div className="last" role="group" aria-label="Last export">
          <span>
            <b>Last export</b> {last.format.toUpperCase()} by {last.exported_by}
          </span>
          <span>
            <span className="mono">{utcMinutes(last.exported_at)}</span> &nbsp;{" "}
            <span className="hash">{digest(last.sha256)}</span>
          </span>
        </div>
      )}

      {exportTimeline.error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{exportTimeline.error.message}</span>
        </div>
      )}
      {exportTimeline.isSuccess && <p role="status">Exported. The file has been downloaded.</p>}

      <div className="acts">
        <button
          className="btn btn--primary"
          type="button"
          disabled={exportTimeline.isPending || !data}
          onClick={() =>
            exportTimeline.mutate({
              format,
              filters: toFilterBody(filters),
              columns,
              include_original: original,
              include_citations: citations,
              include_proposed: acceptedOnly ? false : proposed,
            })
          }
        >
          <Icon name="i-down" />
          {chosen?.button}
        </button>
        <Link className="btn" to={`/incidents/${code}/timeline${timelineSearch}`}>
          Cancel
        </Link>
      </div>
    </aside>
  );

  const preview = data?.events.slice(0, 4) ?? [];
  const filterText = chips.map((c) => `${c.name} ${c.value}`).join(", ") || "none";

  return (
    <Work status={status} aside={aside} mainClassName="main--gap">
      <div className="head">
        <div className="head-text">
          <h1>{data ? `${data.matched} of ${data.total} Events` : "Export Timeline"}</h1>
        </div>
        <div className="head-actions">
          <Link className="btn" to={`/incidents/${code}/timeline${timelineSearch}`}>
            <Icon name="i-down" />
            Export
          </Link>
          {canWrite && (
            <button className="btn" type="button" onClick={() => setAdding(!adding)}>
              <Icon name="i-plus" />
              Add Event
            </button>
          )}
        </div>
      </div>

      {adding && <AddEventForm incident={code} onDone={() => setAdding(false)} />}

      <FilterPanel incident={code} canWrite={canWrite} state={state} />

      {timeline.error && (
        <div className="inline-warn" role="alert">
          <Icon name="i-warn" />
          <span>{timeline.error.message}</span>
        </div>
      )}
      {!data && !timeline.error && <Loading what="Timeline" />}
      {data && (
        <>
          <section aria-labelledby="pv-h" className="pvrow">
            <div>
              <h2 id="pv-h">Report preview, page 1</h2>
              <p>
                Timeline report (PDF), light paper. Shows the first {preview.length} of{" "}
                {data.matched} Events.
              </p>
            </div>
            <div
              className="pv"
              role="img"
              aria-label={`Preview of page 1 of the Timeline report: ${code} Timeline, first ${preview.length} Events`}
            >
              <div className="paper" data-theme="light">
                <h1>{code} Timeline</h1>
                <div className="m">
                  <span>
                    Generated {utcMinutes(new Date().toISOString())} by {me.username}
                  </span>
                  <span>Filter: {filterText}</span>
                </div>
                <table>
                  <thead>
                    <tr>
                      <th>Time (UTC)</th>
                      <th>Event</th>
                      <th>Description</th>
                      <th>Host</th>
                      <th>Citations</th>
                    </tr>
                  </thead>
                  <tbody>
                    {preview.map((e) => (
                      <tr key={e.code}>
                        <td className="mono">
                          {utcDay(e.time)} {clock(e.time, e.precision)}
                        </td>
                        <td className="code">{e.code}</td>
                        <td>{e.description}</td>
                        <td className="mono">{e.hosts.map((h) => h.name).join(", ")}</td>
                        <td>{e.citation_count}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
                <div className="ft">
                  <span>{code} Timeline</span>
                  <span>Page 1</span>
                </div>
              </div>
            </div>
          </section>
          <TimelineBlock
            incident={code}
            data={data}
            visible={columns}
            onColumns={state.setColumns}
            wrapped
          />
        </>
      )}
    </Work>
  );
}
