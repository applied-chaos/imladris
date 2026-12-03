import { Link, useSearchParams } from "react-router";
import { utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { type SupportFilter, useFindings } from "./api";
import { AuthorMark, ConfidenceBadge, ReviewMark, SupportMark } from "./marks";
import "./findings.css";

const CHIPS: { id: SupportFilter; label: string }[] = [
  { id: "all", label: "All" },
  { id: "supported", label: "Supported" },
  { id: "unsupported", label: "Unsupported" },
  { id: "refuted", label: "Refuted" },
  { id: "cycle", label: "Cycle" },
];

const isFilter = (v: string | null): v is SupportFilter => CHIPS.some((c) => c.id === v);

export function FindingListPage() {
  const incident = useCurrentIncident();
  const base = `/incidents/${incident.code}/findings`;
  const [params, setParams] = useSearchParams();
  const asked = params.get("support");
  const support = isFilter(asked) ? asked : "all";
  const { data, error } = useFindings(incident.code, support);
  const canAdd = incident.your_role !== "viewer";

  const status = (
    <>
      <b>{incident.code}</b>
      <span>{data?.counts.all ?? 0} Findings</span>
      <span>{data?.counts.unsupported ?? 0} unsupported</span>
      <span className="end">
        {support === "all" ? "All Findings" : `${support} filter`} · newest first
      </span>
    </>
  );

  return (
    <Work status={status}>
      <div className="head">
        <div className="head-text">
          <h1>Findings</h1>
        </div>
        {canAdd && (
          <div className="head-actions">
            <Link className="btn btn--primary" to={`${base}/new`}>
              <Icon name="i-plus" />
              New Finding
            </Link>
          </div>
        )}
      </div>

      {!data && !error && <Loading what="Findings" />}
      {error && (
        <div className="empty" role="alert">
          <h3>Could not load Findings</h3>
          <p>{error.message}</p>
        </div>
      )}
      {data && data.counts.all === 0 && (
        <div className="empty">
          <h3>No Findings yet</h3>
          <p>State what you found and cite the Evidence, Relationships or Findings behind it.</p>
        </div>
      )}
      {data && data.counts.all > 0 && (
        <>
          <div className="filters" role="group" aria-label="Filter Findings">
            <div className="field">
              <span className="label" id="sup-l">
                Support
              </span>
              <div className="chips" role="group" aria-labelledby="sup-l">
                {CHIPS.map((c) => (
                  <button
                    key={c.id}
                    className="chip"
                    type="button"
                    aria-pressed={support === c.id}
                    onClick={() => setParams(c.id === "all" ? {} : { support: c.id })}
                  >
                    {c.label} <span className="mono">{data.counts[c.id]}</span>
                  </button>
                ))}
              </div>
            </div>
            <span className="count-line">
              {support === "all"
                ? `${data.counts.all} Findings in ${incident.code}`
                : `${data.counts[support]} ${support} Findings in ${incident.code} · showing ${data.items.length} of ${data.counts.all}`}
            </span>
          </div>

          <table className="table" aria-label={`Findings in ${incident.code}`}>
            <caption className="sr">Findings in {incident.code}, newest first</caption>
            <thead>
              <tr>
                <th scope="col">Code</th>
                <th scope="col">Statement</th>
                <th scope="col">Support</th>
                <th scope="col">Confidence</th>
                <th scope="col">Review State</th>
                <th scope="col">Author</th>
                <th scope="col" className="num" aria-sort="descending">
                  Updated
                </th>
              </tr>
            </thead>
            <tbody>
              {data.items.map((f) => (
                <tr key={f.code}>
                  <td className="code">
                    <Link to={`${base}/${f.code}`}>{f.code}</Link>
                  </td>
                  <td className="stmt">{f.statement}</td>
                  <td>
                    <SupportMark state={f.state} />
                    {f.why && <span className="why">{f.why}</span>}
                  </td>
                  <td>
                    <ConfidenceBadge level={f.confidence_label} />
                  </td>
                  <td>
                    <ReviewMark state={f.review_state} />
                  </td>
                  <td>
                    <AuthorMark name={f.created_by} kind={f.author_kind} />
                  </td>
                  <td className="num nowrap">{utcMinutes(f.updated_at)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {data.counts.cycle > 0 && (
            <p className="ovl">
              Unsupported includes the {data.counts.cycle} Findings in a cycle. A Finding that
              depends on itself through other Findings never ends in Evidence.
            </p>
          )}
        </>
      )}
    </Work>
  );
}
