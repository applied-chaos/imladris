import { useId, useState } from "react";
import { Link, useParams } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type ImportDetail,
  type ImportRecord,
  NO_FILTERS,
  type RecordFilters,
  type RecordType,
  useImport,
  useImportActions,
  useImportRecords,
  useRollbackPreview,
} from "./api";
import "./imports.css";

const TYPE_LABEL: Record<RecordType, string> = {
  observation: "Observation",
  relationship: "Relationship",
  event: "Event",
  finding: "Finding",
  verdict: "Verdict",
  clock_skew: "Clock Skew",
  reference_link: "Reference link",
};
const TYPE_PLURAL: Record<RecordType, string> = {
  observation: "Observations",
  relationship: "Relationships",
  event: "Events",
  finding: "Findings",
  verdict: "Verdicts",
  clock_skew: "Clock Skews",
  reference_link: "Reference links",
};

export function AuthorMark(props: { name: string; kind: "human" | "agent" }) {
  if (props.kind !== "agent") return <>{props.name}</>;
  return (
    <span className="mark">
      <Icon name="i-agent" />
      {props.name}
    </span>
  );
}

function ReviewCell(props: { counts: ImportDetail["counts"][number] }) {
  const r = props.counts.review;
  if (!r) return <span className="muted">n/a</span>;
  return (
    <>
      <span className="review review--proposed">{r.proposed} proposed</span>{" "}
      <span className="muted mono">
        {r.accepted} accepted · {r.rejected} rejected
      </span>
    </>
  );
}

function Counts(props: { batch: ImportDetail }) {
  return (
    <section className="section" aria-labelledby="counts-h">
      <div className="section-head">
        <h2 id="counts-h">Records by type</h2>
        <span className="muted mono" style={{ marginLeft: "auto" }}>
          {props.batch.records} total
        </span>
      </div>
      <table className="table">
        <thead>
          <tr>
            <th scope="col">Type</th>
            <th scope="col" className="num">
              Records
            </th>
            <th scope="col">Review State</th>
          </tr>
        </thead>
        <tbody>
          {props.batch.counts.map((c) => (
            <tr key={c.type}>
              <td>{TYPE_PLURAL[c.type]}</td>
              <td className="num">{c.records}</td>
              <td>
                <ReviewCell counts={c} />
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}

function Warnings(props: {
  batch: ImportDetail;
  incident: string;
  show: (type: RecordType, warning: string) => void;
}) {
  const { batch } = props;
  return (
    <section className="section" aria-labelledby="warn-h">
      <div className="section-head">
        <h2 id="warn-h">Validation warnings</h2>
        <span className="muted mono" style={{ marginLeft: "auto" }}>
          {batch.validation_warnings.length + batch.duplicates.length}
        </span>
      </div>
      <div className="warns">
        {batch.duplicates.map((d) => (
          <div className="callout callout--warn" key={d.code}>
            <Icon name="i-warn" style={{ color: "var(--warn)" }} />
            <div>
              <span className="code">{d.code}</span> duplicates <span className="code">{d.of}</span>{" "}
              ({d.value}). Suggest Merge.
            </div>
            <Link
              className="btn btn--sm"
              to={`/incidents/${props.incident}/observations/${d.code}/merge?into=${d.of}`}
            >
              <Icon name="i-merge" />
              Open Merge flow
            </Link>
          </div>
        ))}
        {batch.validation_warnings.map((w) => (
          <div className="callout callout--warn" key={`${w.type}-${w.message}`}>
            <Icon name="i-warn" style={{ color: "var(--warn)" }} />
            <div>
              {w.count} {w.count === 1 ? TYPE_LABEL[w.type] : TYPE_PLURAL[w.type]}: {w.message}.
            </div>
            <button
              className="btn btn--sm"
              type="button"
              onClick={() => props.show(w.type, w.message)}
            >
              Show {w.count} {w.count === 1 ? TYPE_LABEL[w.type] : TYPE_PLURAL[w.type]}
            </button>
          </div>
        ))}
      </div>
      <p className="muted" style={{ fontSize: "var(--t-xs)" }}>
        Warnings do not block acceptance. {batch.records} records are valid, 0 are invalid.
      </p>
    </section>
  );
}

function Rollback(props: { code: string; batch: ImportDetail; onCancel: () => void }) {
  const { code, batch } = props;
  const { data: preview, error } = useRollbackPreview(code, batch.code, true);
  const { rollBack } = useImportActions(code, batch.code);
  const [typed, setTyped] = useState("");
  const confirmId = useId();
  const ready = typed.trim() === batch.code;
  const breakdown = preview
    ? (Object.entries(preview.counts) as [RecordType, number][])
        .map(([t, n]) => `${n} ${n === 1 ? TYPE_LABEL[t] : TYPE_PLURAL[t]}`)
        .join(", ")
    : "";
  return (
    <section className="rb" id="rollback" aria-labelledby="rb-h">
      <div className="rb-head">
        <Icon name="i-undo" />
        <h2 id="rb-h">Roll back {batch.code}</h2>
        <button
          className="btn btn--quiet btn--sm"
          type="button"
          style={{ marginLeft: "auto" }}
          onClick={props.onCancel}
        >
          Cancel
        </button>
      </div>
      <div className="rb-body">
        {error && <p role="alert">{error.message}</p>}
        {!preview && !error && <Loading what="rollback preview" />}
        {preview && (
          <>
            <p>
              All <strong>{plural(preview.total, "record")}</strong> ({breakdown}) are tombstoned.
              Nothing is deleted: they stay viewable with their history, struck through, and{" "}
              {batch.code} is listed as rolled back. This cannot be undone from the Import; each
              record can be restored one by one.
            </p>
            {preview.dependents.length > 0 && (
              <div className="section">
                <h3>
                  {plural(preview.dependents.length, "Citation")} by other Authors depend on these
                  records and will be flagged
                </h3>
                <table className="table" aria-label="Dependent Citations">
                  <thead>
                    <tr>
                      <th scope="col">Claim</th>
                      <th scope="col">Author</th>
                      <th scope="col">Cites</th>
                      <th scope="col">Effect</th>
                    </tr>
                  </thead>
                  <tbody>
                    {preview.dependents.map((d) => (
                      <tr
                        key={`${d.claim}-${d.cites}`}
                        className={d.author_kind === "agent" ? "is-proposed" : undefined}
                      >
                        <td className="code">{d.claim}</td>
                        <td>
                          <AuthorMark name={d.author} kind={d.author_kind} />
                        </td>
                        <td className="code">{d.cites}</td>
                        <td>
                          <span className="mark mark--unsupported">
                            <Icon name="dr" />
                            {d.effect}
                          </span>
                        </td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </>
        )}
        <div className="rb-confirm">
          <div className="field">
            <label htmlFor={confirmId}>Type {batch.code} to confirm</label>
            <input
              className="input mono"
              id={confirmId}
              autoComplete="off"
              placeholder={batch.code}
              aria-describedby="rb-why"
              value={typed}
              onChange={(e) => setTyped(e.target.value)}
            />
          </div>
          <button
            className="btn btn--danger"
            type="button"
            aria-disabled={!ready}
            onClick={() => ready && rollBack.mutate(typed.trim())}
          >
            <Icon name="i-undo" />
            Roll back Import
          </button>
          <span className="rb-why" id="rb-why">
            {ready ? "Ready." : "Disabled until the code matches."}
          </span>
        </div>
        {rollBack.error && <p role="alert">{rollBack.error.message}</p>}
      </div>
    </section>
  );
}

function RecordRow(props: {
  r: ImportRecord;
  canWrite: boolean;
  rolledBack: boolean;
  restore: (code: string) => void;
}) {
  const { r } = props;
  return (
    <tr
      className={[
        r.review_state === "proposed" ? "is-proposed" : "",
        r.tombstoned ? "rolled-back" : "",
      ]
        .filter(Boolean)
        .join(" ")}
    >
      <td className="code">{r.code}</td>
      <td>{TYPE_LABEL[r.type]}</td>
      <td>{r.record}</td>
      <td>
        {r.warnings.length > 0 ? (
          <span className="mark mark--unsupported">
            <Icon name="i-warn" />
            {r.warnings.join("; ")}
          </span>
        ) : (
          <span className="mark">
            <Icon name="i-check" />
            {r.outcome === "matched" ? "matched existing" : "valid"}
          </span>
        )}
      </td>
      <td>
        {r.tombstoned ? (
          <span className="muted">rolled back</span>
        ) : r.review_state ? (
          <span className={`review review--${r.review_state}`}>{r.review_state}</span>
        ) : (
          <span className="muted">n/a</span>
        )}
      </td>
      {props.rolledBack && (
        <td>
          {r.tombstoned && props.canWrite && r.outcome === "created" && (
            <button className="btn btn--sm" type="button" onClick={() => props.restore(r.code)}>
              Restore {r.code}
            </button>
          )}
        </td>
      )}
    </tr>
  );
}

function Records(props: {
  code: string;
  batch: ImportDetail;
  filters: RecordFilters;
  setFilters: (f: RecordFilters) => void;
  canWrite: boolean;
}) {
  const { code, batch, filters, setFilters } = props;
  const { data, isPending, error } = useImportRecords(code, batch.code, filters);
  const { restore } = useImportActions(code, batch.code);
  const rolledBack = batch.rolled_back_at !== null;
  const typeId = useId();
  const stateId = useId();
  return (
    <section className="section" id="records" aria-labelledby="rec-h">
      <div className="section-head">
        <h2 id="rec-h">Records</h2>
      </div>
      <div className="fl" role="group" aria-label="Record filters">
        <div className="field">
          <span className="label" id={typeId}>
            Type
          </span>
          <div className="chips" role="group" aria-labelledby={typeId}>
            <button
              className="chip"
              type="button"
              aria-pressed={filters.type === ""}
              onClick={() => setFilters({ ...filters, type: "", warning: "" })}
            >
              All <span className="mono">{batch.records}</span>
            </button>
            {batch.counts.map((c) => (
              <button
                key={c.type}
                className="chip"
                type="button"
                aria-pressed={filters.type === c.type}
                onClick={() => setFilters({ ...filters, type: c.type, warning: "" })}
              >
                {TYPE_LABEL[c.type]} <span className="mono">{c.records}</span>
              </button>
            ))}
          </div>
        </div>
        <div className="field">
          <label htmlFor={stateId}>Review State</label>
          <select
            className="select"
            id={stateId}
            value={filters.reviewState}
            onChange={(e) =>
              setFilters({
                ...filters,
                reviewState: e.target.value as RecordFilters["reviewState"],
              })
            }
          >
            <option value="">All states</option>
            <option value="proposed">proposed</option>
            <option value="accepted">accepted</option>
            <option value="rejected">rejected</option>
          </select>
        </div>
        <label className="toggle">
          <input
            type="checkbox"
            checked={filters.warningsOnly}
            onChange={(e) => setFilters({ ...filters, warningsOnly: e.target.checked })}
          />
          Warnings only
        </label>
      </div>
      {error && <p role="alert">{error.message}</p>}
      {isPending && <Loading what="records" />}
      {data && (
        <>
          <table className="table" aria-label={`Records in ${batch.code}`}>
            <thead>
              <tr>
                <th scope="col">Code</th>
                <th scope="col">Type</th>
                <th scope="col">Record</th>
                <th scope="col">Validation</th>
                <th scope="col">Review State</th>
                {rolledBack && (
                  <th scope="col">
                    <span className="sr">Restore</span>
                  </th>
                )}
              </tr>
            </thead>
            <tbody>
              {data.items.map((r) => (
                <RecordRow
                  key={r.code}
                  r={r}
                  canWrite={props.canWrite}
                  rolledBack={rolledBack}
                  restore={(c) => restore.mutate(c)}
                />
              ))}
            </tbody>
          </table>
          <p className="muted" style={{ fontSize: "var(--t-xs)" }}>
            Showing {data.items.length} of {data.total} records.
          </p>
        </>
      )}
      {restore.error && <p role="alert">{restore.error.message}</p>}
    </section>
  );
}

function Detail(props: { code: string; batch: ImportDetail; canWrite: boolean }) {
  const { code, batch, canWrite } = props;
  const [filters, setFilters] = useState<RecordFilters>(NO_FILTERS);
  const [open, setOpen] = useState(false);
  const { acceptValid } = useImportActions(code, batch.code);
  const rolledBack = batch.rolled_back_at !== null;
  const proposed = batch.counts.reduce((n, c) => n + (c.review?.proposed ?? 0), 0);

  const showWarning = (type: RecordType, warning: string) => {
    setFilters({ ...filters, type, warning });
    document.getElementById("records")?.scrollIntoView?.();
  };

  return (
    <Work
      status={
        <>
          <b>{batch.code}</b>
          <span>
            {plural(batch.records, "record")} ·{" "}
            {plural(
              batch.validation_warnings.length + batch.duplicates.length,
              "validation warning",
            )}
          </span>
          <span>received {utcMinutes(batch.received_at)}</span>
          <span className="end">
            {rolledBack ? "rolled back" : `${proposed} proposed · rollback needs confirmation`}
          </span>
        </>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            <span className="code">{batch.code}</span> {batch.source} → Import Bundle v
            {batch.bundle_version}
          </h1>
        </div>
        {canWrite && !rolledBack && (
          <div className="head-actions">
            <button
              className="btn btn--danger"
              type="button"
              aria-expanded={open}
              aria-controls="rollback"
              onClick={() => setOpen(!open)}
            >
              <Icon name="i-undo" />
              Roll back Import
            </button>
            <button
              className="btn btn--primary"
              type="button"
              disabled={acceptValid.isPending}
              onClick={() => acceptValid.mutate()}
            >
              <Icon name="i-check" />
              Accept all valid
            </button>
          </div>
        )}
      </div>

      {rolledBack && (
        <div className="callout" role="note">
          <Icon name="i-undo" />
          <div>
            <strong>{batch.code} was rolled back</strong> by {batch.rolled_back_by} at{" "}
            {utcMinutes(batch.rolled_back_at ?? "")}. Its records are tombstoned and listed struck
            through below.
          </div>
        </div>
      )}
      {acceptValid.data && (
        <div className="callout" role="status">
          <Icon name="i-check" />
          <div>
            Accepted {plural(acceptValid.data.accepted.length, "claim")}.
            {acceptValid.data.skipped.length > 0 && (
              <ul>
                {acceptValid.data.skipped.map((s) => (
                  <li key={s.code}>
                    <span className="code">{s.code}</span> stays proposed: {s.reason}
                  </li>
                ))}
              </ul>
            )}
          </div>
        </div>
      )}
      {acceptValid.error && <p role="alert">{acceptValid.error.message}</p>}

      <dl className="facts facts--wrap">
        <div>
          <dt>Author</dt>
          <dd>
            <AuthorMark name={batch.author} kind={batch.author_kind} />
            {batch.author_issuer && (
              <span className="muted"> token issued by {batch.author_issuer}</span>
            )}
          </dd>
        </div>
        <div>
          <dt>Source</dt>
          <dd>{batch.source}</dd>
        </div>
        <div>
          <dt>Bundle version</dt>
          <dd className="mono">v{batch.bundle_version}</dd>
        </div>
        <div className="end">
          <dt>Received</dt>
          <dd className="mono">{utcMinutes(batch.received_at)}</dd>
        </div>
        <div className="wide">
          <dt>sha256 of the bundle</dt>
          <dd className="mono" style={{ fontSize: "var(--t-sm)" }}>
            {batch.sha256}
          </dd>
        </div>
      </dl>

      <div className="split">
        <Counts batch={batch} />
        <Warnings batch={batch} incident={props.code} show={showWarning} />
      </div>

      {open && !rolledBack && (
        <Rollback code={code} batch={batch} onCancel={() => setOpen(false)} />
      )}

      <Records
        code={code}
        batch={batch}
        filters={filters}
        setFilters={setFilters}
        canWrite={canWrite}
      />
    </Work>
  );
}

export function ImportDetailPage() {
  const incident = useCurrentIncident();
  const { importCode = "" } = useParams();
  const { data, isPending, error } = useImport(incident.code, importCode);
  if (error)
    return (
      <Work status={<b>{importCode}</b>}>
        <div className="empty" role="alert">
          <h3>Could not load {importCode}</h3>
          <p>{error.message}</p>
        </div>
      </Work>
    );
  if (isPending || !data)
    return (
      <Work status={<b>{importCode}</b>}>
        <Loading what="Import" />
      </Work>
    );
  return <Detail code={incident.code} batch={data} canWrite={incident.your_role !== "viewer"} />;
}
