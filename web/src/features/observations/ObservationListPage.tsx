import { useState } from "react";
import { Link } from "react-router";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { useObservations } from "./api";
import { KINDS, kindLabel } from "./format";
import "./observations.css";

export function ObservationListPage() {
  const incident = useCurrentIncident();
  const base = `/incidents/${incident.code}/observations`;
  const { data: items, error } = useObservations(incident.code);
  const [kind, setKind] = useState("");
  const [q, setQ] = useState("");

  const term = q.trim().toLowerCase();
  const shown = (items ?? []).filter(
    (o) =>
      (!kind || o.kind === kind) &&
      (!term ||
        o.code.toLowerCase().includes(term) ||
        o.name.toLowerCase().includes(term) ||
        Object.values(o.attributes).some((v) => String(v).toLowerCase().includes(term))),
  );

  return (
    <Work
      status={
        <>
          <b>{incident.code}</b>
          <span className="end">{items?.length ?? 0} Observations</span>
        </>
      }
    >
      <div className="head">
        <div className="head-text">
          <h1>Observations</h1>
        </div>
        {incident.your_role !== "viewer" && (
          <div className="head-actions">
            <Link className="btn btn--primary" to={`${base}/new`}>
              <Icon name="i-plus" />
              New Observation
            </Link>
          </div>
        )}
      </div>

      {!items && !error && <Loading what="Observations" />}
      {error && (
        <div className="empty" role="alert">
          <h3>Could not load Observations</h3>
          <p>{error.message}</p>
        </div>
      )}
      {items && items.length === 0 && (
        <div className="empty">
          <h3>No Observations yet</h3>
          <p>Record the Hosts, IP Addresses, Domain Names, Networks, Services and Files you see.</p>
        </div>
      )}
      {items && items.length > 0 && (
        <>
          <form
            className="filters"
            aria-label="Filter Observations"
            onSubmit={(e) => e.preventDefault()}
          >
            <div className="field">
              <label htmlFor="f-kind">Kind</label>
              <select
                className="select"
                id="f-kind"
                value={kind}
                onChange={(e) => setKind(e.target.value)}
              >
                <option value="">All kinds</option>
                {KINDS.map((k) => (
                  <option key={k.kind} value={k.kind}>
                    {k.label}
                  </option>
                ))}
              </select>
            </div>
            <div className="field">
              <label htmlFor="f-q">Search</label>
              <input
                className="input"
                id="f-q"
                type="search"
                aria-label="Search Observations"
                placeholder="Code, name or address"
                value={q}
                onChange={(e) => setQ(e.target.value)}
              />
            </div>
            <span className="count-line">
              Showing {shown.length} of {items.length}
            </span>
          </form>
          <table className="table">
            <caption className="sr">Observations in {incident.code}</caption>
            <thead>
              <tr>
                <th scope="col">Code</th>
                <th scope="col">Kind</th>
                <th scope="col">Name</th>
                <th scope="col" className="num">
                  Relationships
                </th>
              </tr>
            </thead>
            <tbody>
              {shown.map((o) => (
                <tr key={o.code}>
                  <td className="code">
                    {o.code}
                    {o.review_state !== "accepted" && (
                      <>
                        {" "}
                        <span className={`review review--${o.review_state}`}>{o.review_state}</span>
                      </>
                    )}
                  </td>
                  <td>{kindLabel(o.kind)}</td>
                  <td>
                    <Link to={`${base}/${o.code}`}>{o.name}</Link>
                  </td>
                  <td className="num">{o.relationships}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </>
      )}
    </Work>
  );
}
