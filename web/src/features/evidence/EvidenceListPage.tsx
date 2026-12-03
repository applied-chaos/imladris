import { Fragment, useMemo, useState } from "react";
import { Link } from "react-router";
import { utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { type EvidenceOut, useEvidenceList } from "./api";
import { EVIDENCE_TYPES, formatSize, shortHash, typeLabel } from "./format";
import "./evidence.css";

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

function Markers(props: { item: EvidenceOut; base: string }) {
  const { item, base } = props;
  if (!item.supersedes && item.superseded_by.length === 0) return null;
  return (
    <div className="markers">
      {item.supersedes && (
        <span className="mark">
          <Icon name="i-link" />
          supersedes <CodeLinks base={base} codes={[item.supersedes]} />
        </span>
      )}
      {item.superseded_by.length > 0 && (
        <span className="mark">
          <Icon name="i-undo" />
          superseded by <CodeLinks base={base} codes={item.superseded_by} />
        </span>
      )}
    </div>
  );
}

export function EvidenceListPage() {
  const incident = useCurrentIncident();
  const base = `/incidents/${incident.code}/evidence`;
  const { data: items, error } = useEvidenceList(incident.code);
  const [type, setType] = useState("");
  const [by, setBy] = useState("");
  const [pointed, setPointed] = useState<EvidenceOut | null>(null);

  const collectors = useMemo(
    () => [...new Set((items ?? []).map((e) => e.collected_by))].sort(),
    [items],
  );
  const shown = (items ?? []).filter(
    (e) => (!type || e.type === type) && (!by || e.collected_by === by),
  );
  const canAdd = incident.your_role !== "viewer";

  const status = (
    <>
      <b>{pointed?.code ?? incident.code}</b>
      {pointed && <span>sha256 {pointed.sha256}</span>}
      {pointed && (
        <span>
          collected {utcMinutes(pointed.collected_at)} by {pointed.collected_by}
        </span>
      )}
      <span className="end">{pointed ? "immutable" : `${items?.length ?? 0} items`}</span>
    </>
  );

  return (
    <Work status={status}>
      <div className="head">
        <div className="head-text">
          <h1>Evidence</h1>
        </div>
        {canAdd && (
          <div className="head-actions">
            <Link className="btn btn--primary" to={`${base}/new`}>
              <Icon name="i-plus" />
              Add Evidence
            </Link>
          </div>
        )}
      </div>

      {!items && !error && <Loading what="Evidence" />}
      {error && (
        <div className="empty" role="alert">
          <h3>Could not load Evidence</h3>
          <p>{error.message}</p>
        </div>
      )}
      {items && items.length === 0 && (
        <div className="empty">
          <h3>No Evidence yet</h3>
          <p>
            Add a file, log extract, command output or screenshot. It is hashed and cannot be edited
            afterwards.
          </p>
        </div>
      )}
      {items && items.length > 0 && (
        <>
          <form
            className="filters"
            aria-label="Filter Evidence"
            onSubmit={(e) => e.preventDefault()}
          >
            <div className="field">
              <label htmlFor="f-type">Type</label>
              <select
                className="select"
                id="f-type"
                value={type}
                onChange={(e) => setType(e.target.value)}
              >
                <option value="">All types</option>
                {EVIDENCE_TYPES.map((t) => (
                  <option key={t} value={t}>
                    {typeLabel(t)}
                  </option>
                ))}
              </select>
            </div>
            <div className="field">
              <label htmlFor="f-by">Collected by</label>
              <select
                className="select"
                id="f-by"
                value={by}
                onChange={(e) => setBy(e.target.value)}
              >
                <option value="">Anyone</option>
                {collectors.map((c) => (
                  <option key={c} value={c}>
                    {c}
                  </option>
                ))}
              </select>
            </div>
            <span className="count-line">
              Showing {shown.length} of {items.length}
            </span>
          </form>

          <table className="table">
            <caption className="sr">Evidence in {incident.code}, newest code first</caption>
            <thead>
              <tr>
                <th scope="col" aria-sort="descending">
                  Code
                </th>
                <th scope="col">Title and filename</th>
                <th scope="col">Type</th>
                <th scope="col" className="num">
                  Size
                </th>
                <th scope="col" className="num">
                  sha256
                </th>
                <th scope="col" className="num">
                  Collected at
                </th>
                <th scope="col">Collected by</th>
                <th scope="col">Markers</th>
              </tr>
            </thead>
            <tbody>
              {shown.map((e) => (
                <tr
                  key={e.code}
                  aria-selected={pointed?.code === e.code}
                  onMouseEnter={() => setPointed(e)}
                  onMouseLeave={() => setPointed(null)}
                  onFocus={() => setPointed(e)}
                  onBlur={() => setPointed(null)}
                >
                  <td className="code">{e.code}</td>
                  <td>
                    <Link to={`${base}/${e.code}`}>{e.title}</Link>
                    <span className="excerpt">{e.filename ?? "no filename"}</span>
                  </td>
                  <td className="type">{typeLabel(e.type)}</td>
                  <td className="num">{formatSize(e.size_bytes)}</td>
                  <td className="hash num">{shortHash(e.sha256)}</td>
                  <td className="num">{utcMinutes(e.collected_at)}</td>
                  <td>{e.collected_by}</td>
                  <td>
                    <Markers item={e} base={base} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </>
      )}
    </Work>
  );
}
