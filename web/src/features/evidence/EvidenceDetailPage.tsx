import { Fragment, useState } from "react";
import { Link, useParams } from "react-router";
import { utcMinutes } from "../../app/format";
import { ApiError } from "../../app/http";
import { Icon, type IconName } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import {
  type CustodyEntryOut,
  type EvidenceOut,
  useCustody,
  useDownload,
  useEvidence,
  usePreview,
} from "./api";
import { formatSize, shortHash, typeLabel } from "./format";
import "./evidence.css";

const WINDOW = 200;

const ACTION_ICON: Record<CustodyEntryOut["action"], IconName> = {
  collected: "i-plus",
  accessed: "i-file",
  transferred: "i-link",
  exported: "i-link",
  verified: "i-check",
};

function CodeLinks(props: { base: string; codes: string[] }) {
  return props.codes.map((code, i) => (
    <Fragment key={code}>
      {i > 0 && ", "}
      <Link className="code" to={`${props.base}/${code}`}>
        {code}
      </Link>
    </Fragment>
  ));
}

function ContentPreview(props: { code: string; item: EvidenceOut }) {
  const { code, item } = props;
  const [start, setStart] = useState(1);
  const { data, error } = usePreview(code, item.code, start, WINDOW, item.storage === "stored");

  if (item.storage === "external") {
    return (
      <p className="muted">
        The content is held outside imladris at {item.external_location}. Only its hash is recorded
        here.
      </p>
    );
  }
  if (error) {
    return (
      <p className="muted" role="status">
        {error.message}
      </p>
    );
  }
  if (!data) return <Loading what="content preview" />;

  const last = data.start + data.lines.length - 1;
  const label = `${data.filename ?? item.code}, lines ${data.start}–${last} of ${data.total_lines.toLocaleString("en-GB")}`;
  return (
    <>
      <div className="section-head">
        <h2 id="prev-h">Content preview</h2>
        <span className="muted" style={{ fontSize: "var(--t-sm)" }}>
          {label}
        </span>
      </div>
      <div
        className="preview"
        // biome-ignore lint/a11y/noNoninteractiveTabindex: a scrollable region must be keyboard reachable
        tabIndex={0}
        role="region"
        aria-label={`${data.filename ?? item.code} lines ${data.start} to ${last}`}
      >
        <table>
          <caption className="sr">
            Lines {data.start} to {last}
          </caption>
          <tbody>
            {data.lines.map((line, i) => (
              // biome-ignore lint/suspicious/noArrayIndexKey: line position is its identity
              <tr key={i}>
                <td className="ln">{data.start + i}</td>
                <td className="src">{line}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {data.total_lines > WINDOW && (
        <div className="actions">
          <button
            className="btn btn--sm"
            type="button"
            disabled={start === 1}
            onClick={() => setStart(Math.max(1, start - WINDOW))}
          >
            Previous {WINDOW} lines
          </button>
          <button
            className="btn btn--sm"
            type="button"
            disabled={last >= data.total_lines}
            onClick={() => setStart(start + WINDOW)}
          >
            Next {WINDOW} lines
          </button>
        </div>
      )}
    </>
  );
}

function Custody(props: { entries: CustodyEntryOut[] }) {
  return (
    <section className="section" aria-labelledby="coc-h">
      <div className="section-head">
        <h2 id="coc-h">Chain of Custody</h2>
        <span className="muted" style={{ fontSize: "var(--t-sm)" }}>
          Append-only. Entries cannot be edited or removed.
        </span>
      </div>
      <table className="table" aria-labelledby="coc-h">
        <thead>
          <tr>
            <th scope="col" className="num">
              No.
            </th>
            <th scope="col" className="num">
              When
            </th>
            <th scope="col">Action</th>
            <th scope="col">By</th>
            <th scope="col">Detail</th>
          </tr>
        </thead>
        <tbody>
          {props.entries.map((e) => (
            <tr key={e.number}>
              <td className="num muted">{e.number}</td>
              <td className="num">{utcMinutes(e.occurred_at)}</td>
              <td>
                <span className="mark">
                  <Icon name={ACTION_ICON[e.action]} />
                  {e.action}
                </span>
              </td>
              <td>{e.by}</td>
              <td>
                {e.detail}
                {e.hash_verified && (
                  <span className="mark mark--supports" style={{ marginLeft: "var(--u)" }}>
                    <Icon name="i-check" />
                    {e.action === "collected" ? "hash verified on upload" : "hash verified"}
                  </span>
                )}
              </td>
            </tr>
          ))}
        </tbody>
      </table>
    </section>
  );
}

function Metadata(props: { item: EvidenceOut; base: string; verifiedAt: string | null }) {
  const { item, base, verifiedAt } = props;
  const supersession = [
    item.supersedes && (
      <span key="of">
        supersedes <CodeLinks base={base} codes={[item.supersedes]} />
      </span>
    ),
    item.superseded_by.length > 0 && (
      <span key="by">
        superseded by <CodeLinks base={base} codes={item.superseded_by} />
      </span>
    ),
  ].filter(Boolean);
  return (
    <aside className="aside" aria-labelledby="meta-h">
      <div className="section-head">
        <h2 id="meta-h">Metadata</h2>
        <span className="code muted" style={{ marginLeft: "auto" }}>
          {item.code}
        </span>
      </div>
      <dl className="meta">
        <dt>sha256</dt>
        <dd className="hash mono">{item.sha256}</dd>
        <dt>Size</dt>
        <dd className="mono">
          {item.size_bytes.toLocaleString("en-GB")} bytes ({formatSize(item.size_bytes)})
        </dd>
        <dt>Type</dt>
        <dd>{typeLabel(item.type)}</dd>
        <dt>Filename</dt>
        <dd className="mono">{item.filename ?? "none"}</dd>
        {item.external_location && (
          <>
            <dt>Held at</dt>
            <dd className="mono">{item.external_location}</dd>
          </>
        )}
        <dt>Source</dt>
        <dd>{item.source_system || "Not recorded"}</dd>
        <dt>Method</dt>
        <dd>{item.collection_method || "Not recorded"}</dd>
        <dt>Collected at</dt>
        <dd className="mono">{utcMinutes(item.collected_at)}</dd>
        <dt>Collected by</dt>
        <dd>{item.collected_by}</dd>
        <dt>Saved by</dt>
        <dd>{item.saved_by} (Author)</dd>
        <dt>Supersession</dt>
        {supersession.length > 0 ? (
          <dd>
            {supersession.map((part, i) => (
              <Fragment key={i === 0 ? "first" : "second"}>
                {i > 0 && "; "}
                {part}
              </Fragment>
            ))}
          </dd>
        ) : (
          <dd className="muted">Not superseded, supersedes nothing</dd>
        )}
      </dl>
      {verifiedAt && (
        <div className="callout">
          <Icon name="i-check" style={{ color: "var(--supports)" }} />
          <div>
            <strong>Hash verified.</strong>{" "}
            <span className="muted">
              The sha256 computed by the uploader matched the server on {verifiedAt}.
            </span>
          </div>
        </div>
      )}
    </aside>
  );
}

export function EvidenceDetailPage() {
  const incident = useCurrentIncident();
  const ev = useParams().evidenceCode ?? "";
  const base = `/incidents/${incident.code}/evidence`;
  const { data: item, error } = useEvidence(incident.code, ev);
  const { data: custody = [] } = useCustody(incident.code, ev);
  const download = useDownload(incident.code, ev);
  const collected = custody.find((e) => e.action === "collected" && e.hash_verified);

  if (error || !item) {
    const missing = error instanceof ApiError && error.status === 404;
    return (
      <Work status={<b>{ev}</b>}>
        {error ? (
          <div className="empty" role={missing ? undefined : "alert"}>
            <h3>{missing ? "Evidence not found" : "Could not load this Evidence"}</h3>
            <p>{missing ? "It does not exist in this Incident." : error.message}</p>
          </div>
        ) : (
          <Loading what="Evidence" />
        )}
      </Work>
    );
  }

  const status = (
    <>
      <b>{item.code}</b>
      <span>sha256 {shortHash(item.sha256)}</span>
      <span>
        collected {utcMinutes(item.collected_at)} by {item.collected_by}
      </span>
      <span className="end">immutable{collected ? " · hash verified" : ""}</span>
    </>
  );

  return (
    <Work
      status={status}
      aside={
        <Metadata
          item={item}
          base={base}
          verifiedAt={collected ? utcMinutes(collected.occurred_at) : null}
        />
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>
            <span className="code">{item.code}</span> {item.title}
          </h1>
        </div>
        <div className="head-actions">
          {item.storage === "stored" && (
            <button
              className="btn"
              type="button"
              disabled={download.isPending}
              onClick={() => download.mutate(item.filename ?? `${item.code}.bin`)}
            >
              <Icon name="i-file" />
              Download
            </button>
          )}
          {incident.your_role !== "viewer" && (
            <Link className="btn" to={`${base}/new?supersedes=${item.code}`}>
              <Icon name="i-undo" />
              Supersede
            </Link>
          )}
        </div>
      </div>
      {download.error && (
        <span className="error" role="alert">
          {download.error.message}
        </span>
      )}

      <dl className="facts">
        <div>
          <dt>Type</dt>
          <dd>{typeLabel(item.type)}</dd>
        </div>
        <div>
          <dt>Size</dt>
          <dd className="mono">{formatSize(item.size_bytes)}</dd>
        </div>
        <div>
          <dt>Custody entries</dt>
          <dd className="mono">{custody.length || item.custody_entries}</dd>
        </div>
        <div className="end">
          <dt>Collected</dt>
          <dd className="mono">{utcMinutes(item.collected_at)}</dd>
        </div>
      </dl>

      <div className="callout">
        <Icon name="i-lock" style={{ color: "var(--supports)" }} />
        <div>
          <strong>Immutable.</strong>{" "}
          <span className="muted">
            This Evidence cannot be edited. To correct it, Supersede it with a new item.
          </span>
        </div>
      </div>

      <section className="section" aria-labelledby="prev-h">
        <ContentPreview code={incident.code} item={item} />
      </section>

      <Custody entries={custody} />
    </Work>
  );
}
