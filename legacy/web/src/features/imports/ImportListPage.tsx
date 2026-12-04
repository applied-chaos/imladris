import { Link } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { useImports } from "./api";
import { AuthorMark } from "./ImportDetailPage";
import "./imports.css";

export function ImportListPage() {
  const { code } = useCurrentIncident();
  const { data, isPending, error } = useImports(code);
  return (
    <Work status={<b>{code}</b>}>
      <div className="head">
        <div className="head-text">
          <h1>{plural(data?.length ?? 0, "Import")}</h1>
        </div>
      </div>
      {error && (
        <div className="empty" role="alert">
          <h3>Could not load Imports</h3>
          <p>{error.message}</p>
        </div>
      )}
      {isPending && <Loading what="Imports" />}
      {data && data.length === 0 && (
        <div className="empty">
          <h3>No Imports yet.</h3>
          <p>
            Load an Import Bundle with <code>imladris imports push</code>; each Import appears here
            and can be rolled back as a unit.
          </p>
        </div>
      )}
      {data && data.length > 0 && (
        <table className="table" aria-label="Imports">
          <thead>
            <tr>
              <th scope="col">Code</th>
              <th scope="col">Source</th>
              <th scope="col">Author</th>
              <th scope="col" className="num">
                Records
              </th>
              <th scope="col">State</th>
              <th scope="col" className="num">
                Received
              </th>
            </tr>
          </thead>
          <tbody>
            {data.map((i) => (
              <tr
                key={i.code}
                className={i.review_state === "proposed" ? "is-proposed" : undefined}
              >
                <td className="code">
                  <Link to={`/incidents/${code}/imports/${i.code}`}>{i.code}</Link>
                </td>
                <td>{i.source}</td>
                <td>
                  <AuthorMark name={i.author} kind={i.author_kind} />
                </td>
                <td className="num">{i.records}</td>
                <td>
                  {i.rolled_back_at ? (
                    <span className="muted">rolled back</span>
                  ) : (
                    <span className={`review review--${i.review_state}`}>{i.review_state}</span>
                  )}
                </td>
                <td className="num">{utcMinutes(i.received_at)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
    </Work>
  );
}
