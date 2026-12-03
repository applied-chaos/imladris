import { useMemo, useState } from "react";
import { Link } from "react-router";
import { plural, utcMinutes } from "../../app/format";
import { Icon } from "../../app/icon";
import { INCIDENT_STATUSES, type IncidentStatus, ROLE_LABEL } from "../../app/roles";
import { useSession } from "../../app/session";
import { Frame, Loading, Work } from "../../app/shell";
import { type IncidentOut, useIncidents } from "./api";
import { NewIncidentForm } from "./NewIncidentForm";
import "./incidents.css";

type SortKey = "code" | "title" | "status" | "role" | "activity" | "members" | "findings";
type Sort = { key: SortKey; dir: "ascending" | "descending" };

const COLUMNS: { key: SortKey; label: string; num?: boolean }[] = [
  { key: "code", label: "Code" },
  { key: "title", label: "Title" },
  { key: "status", label: "Incident Status" },
  { key: "role", label: "Your role" },
  { key: "activity", label: "Last activity", num: true },
  { key: "members", label: "Members", num: true },
  { key: "findings", label: "Findings", num: true },
];

const sortValue: Record<SortKey, (i: IncidentOut) => string | number> = {
  code: (i) => i.code,
  title: (i) => i.title.toLocaleLowerCase("en-GB"),
  status: (i) => INCIDENT_STATUSES.indexOf(i.status),
  role: (i) => ROLE_LABEL[i.your_role],
  activity: (i) => i.last_activity_at,
  members: (i) => i.counts.members ?? 0,
  findings: (i) => i.counts.findings ?? 0,
};

function sorted(incidents: IncidentOut[], sort: Sort): IncidentOut[] {
  const value = sortValue[sort.key];
  const sign = sort.dir === "ascending" ? 1 : -1;
  return [...incidents].sort((a, b) => {
    const [x, y] = [value(a), value(b)];
    return x < y ? -sign : x > y ? sign : 0;
  });
}

export function IncidentListPage() {
  const { me } = useSession();
  const { data: incidents, isPending, error } = useIncidents();
  const [status, setStatus] = useState<IncidentStatus | "all">("all");
  const [query, setQuery] = useState("");
  const [sort, setSort] = useState<Sort>({ key: "activity", dir: "descending" });
  const [pointed, setPointed] = useState<IncidentOut | null>(null);
  const [formErrors, setFormErrors] = useState(0);

  const all = incidents ?? [];
  const showFindings = all.some((i) => "findings" in i.counts);
  const columns = COLUMNS.filter((c) => c.key !== "findings" || showFindings);
  const shown = useMemo(() => {
    const q = query.trim().toLocaleLowerCase("en-GB");
    const matches = (incidents ?? []).filter(
      (i) =>
        (status === "all" || i.status === status) &&
        (!q ||
          i.code.toLocaleLowerCase("en-GB").includes(q) ||
          i.title.toLocaleLowerCase("en-GB").includes(q)),
    );
    return sorted(matches, sort);
  }, [incidents, status, query, sort]);

  const chooseSort = (key: SortKey) =>
    setSort((s) =>
      s.key === key
        ? { key, dir: s.dir === "ascending" ? "descending" : "ascending" }
        : { key, dir: key === "activity" ? "descending" : "ascending" },
    );

  const statusLine = (
    <>
      {pointed && (
        <>
          <b>{pointed.code}</b>
          <span>{pointed.title}</span>
          <span>{pointed.status}</span>
        </>
      )}
      <span className="end">
        {plural(all.length, "Incident")}
        {formErrors > 0 && ` · ${plural(formErrors, "error")} in form`}
      </span>
    </>
  );

  return (
    <Frame
      railLabel="Navigation"
      rail={
        <nav className="nav">
          <Link to="/" aria-current="page">
            Incidents
          </Link>
          {me.is_admin && <Link to="/admin/retention">Retention and Purge</Link>}
        </nav>
      }
      crumbs={<span aria-current="page">Incidents</span>}
      search={
        <div className="search">
          <input
            className="input"
            type="search"
            placeholder="Search Incidents by code or title"
            aria-label="Search Incidents"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
          />
        </div>
      }
    >
      <Work aside={<NewIncidentForm onErrors={setFormErrors} />} status={statusLine}>
        <div className="head">
          <div className="head-text">
            <h1>Incidents</h1>
            <p className="muted">
              Incidents you are a member of. Admins see no Incident unless added.
            </p>
          </div>
        </div>

        {error && (
          <div className="callout callout--refutes" role="alert">
            <Icon name="i-warn" />
            <div>Could not load Incidents: {error.message}</div>
          </div>
        )}
        {isPending && <Loading what="Incidents" />}
        {incidents && all.length === 0 && (
          <div className="empty">
            <h3>No Incidents yet</h3>
            <p>Open one with the New Incident form, or ask a Lead to add you to theirs.</p>
          </div>
        )}
        {all.length > 0 && (
          <>
            <div className="filters" role="group" aria-label="Filter by Incident Status">
              <span className="label">Incident Status</span>
              <div className="chips">
                {(["all", ...INCIDENT_STATUSES] as const).map((s) => (
                  <button
                    key={s}
                    className="chip"
                    type="button"
                    aria-pressed={status === s}
                    onClick={() => setStatus(s)}
                  >
                    {s}{" "}
                    <span className="n">
                      {s === "all" ? all.length : all.filter((i) => i.status === s).length}
                    </span>
                  </button>
                ))}
              </div>
            </div>

            <table className="table">
              <caption className="sr">
                Incidents you are a member of, sorted by{" "}
                {COLUMNS.find((c) => c.key === sort.key)?.label.toLocaleLowerCase("en-GB")},{" "}
                {sort.dir}
              </caption>
              <thead>
                <tr>
                  {columns.map((c) => (
                    <th
                      key={c.key}
                      scope="col"
                      className={c.num ? "num" : undefined}
                      aria-sort={sort.key === c.key ? sort.dir : undefined}
                    >
                      <button className="th-sort" type="button" onClick={() => chooseSort(c.key)}>
                        {c.label}
                      </button>
                    </th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {shown.map((i) => (
                  <tr
                    key={i.code}
                    aria-selected={pointed?.code === i.code || undefined}
                    onMouseEnter={() => setPointed(i)}
                    onFocus={() => setPointed(i)}
                  >
                    <td className="code">{i.code}</td>
                    <td>
                      <Link to={`/incidents/${i.code}`}>{i.title}</Link>
                      {i.status === "closed" && (
                        <>
                          {" "}
                          <span className="mark muted">
                            <Icon name="i-lock" />
                            read-only
                          </span>
                        </>
                      )}
                    </td>
                    <td>
                      <span className={`status status--${i.status}`}>{i.status}</span>
                    </td>
                    <td>{ROLE_LABEL[i.your_role]}</td>
                    <td className="num">{utcMinutes(i.last_activity_at)}</td>
                    <td className="num">{i.counts.members ?? 0}</td>
                    {showFindings && <td className="num">{i.counts.findings ?? 0}</td>}
                  </tr>
                ))}
              </tbody>
            </table>
            <p className="muted" style={{ fontSize: "var(--t-sm)" }}>
              {shown.length} of {plural(all.length, "Incident")} shown.
            </p>
          </>
        )}
      </Work>
    </Frame>
  );
}
