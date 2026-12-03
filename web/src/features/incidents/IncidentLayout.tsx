import { createContext, Fragment, useContext, useState } from "react";
import {
  Link,
  NavLink,
  Outlet,
  type Params,
  useLocation,
  useMatches,
  useParams,
} from "react-router";
import { incidentNav } from "../../app/features";
import { ApiError } from "../../app/http";
import { ROLE_LABEL } from "../../app/roles";
import { Frame, Loading, Work } from "../../app/shell";
import { type IncidentOut, useIncident, useIncidents } from "./api";
import "./incidents.css";

/** Route `handle` for pages below a rail section; adds a breadcrumb after the section. */
export interface RouteHandle {
  crumb?: string | ((params: Params) => string);
}

const IncidentContext = createContext<IncidentOut | null>(null);

export function useCurrentIncident(): IncidentOut {
  const incident = useContext(IncidentContext);
  if (!incident) throw new Error("useCurrentIncident outside an Incident route");
  return incident;
}

function Switcher(props: { incident: IncidentOut }) {
  const { incident } = props;
  const [open, setOpen] = useState(false);
  const { data: incidents = [] } = useIncidents();
  return (
    <div>
      <button
        className="switcher"
        type="button"
        aria-expanded={open}
        aria-controls="incident-switcher"
        onClick={() => setOpen((o) => !o)}
      >
        <span className="code">{incident.code}</span>
        <strong>{incident.title}</strong>
        <span className={`status status--${incident.status}`}>{incident.status}</span>
      </button>
      {open && (
        <ul className="switcher-menu" id="incident-switcher" aria-label="Switch Incident">
          {incidents.map((i) => (
            <li key={i.code}>
              <Link
                to={`/incidents/${i.code}`}
                aria-current={i.code === incident.code ? "page" : undefined}
                onClick={() => setOpen(false)}
              >
                <span className="code">{i.code}</span>
                {i.title}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export function IncidentLayout() {
  const code = useParams().code ?? "";
  const { pathname } = useLocation();
  const { data: incident, error } = useIncident(code);
  const trail = useMatches().flatMap((m) => {
    const crumb = (m.handle as RouteHandle | undefined)?.crumb;
    if (!crumb) return [];
    return [typeof crumb === "function" ? crumb(m.params) : crumb];
  });
  const section = incidentNav.find((n) => pathname.startsWith(`/incidents/${code}/${n.path}`));

  const crumbs = (
    <>
      <Link to="/">Incidents</Link>
      <span aria-hidden="true">/</span>
      {section ? (
        <>
          <Link to={`/incidents/${code}`}>{code}</Link>
          <span aria-hidden="true">/</span>
          {trail.length > 0 ? (
            <>
              <Link to={`/incidents/${code}/${section.path}`}>{section.label}</Link>
              {trail.map((crumb, i) => (
                <Fragment key={crumb}>
                  <span aria-hidden="true">/</span>
                  {i === trail.length - 1 ? <span aria-current="page">{crumb}</span> : crumb}
                </Fragment>
              ))}
            </>
          ) : (
            <span aria-current="page">{section.label}</span>
          )}
        </>
      ) : (
        <span aria-current="page">{code}</span>
      )}
    </>
  );

  const rail = incident && (
    <>
      <Switcher incident={incident} />
      <nav className="nav">
        {incidentNav.map((item) => (
          <NavLink key={item.path} to={`/incidents/${code}/${item.path}`}>
            {item.label}
            {item.badge && <item.badge code={code} />}
          </NavLink>
        ))}
      </nav>
    </>
  );

  let body: React.ReactNode;
  if (error) {
    const missing = error instanceof ApiError && error.status === 404;
    body = (
      <Work status={<b>{code}</b>}>
        <div className="empty" role={missing ? undefined : "alert"}>
          <h3>{missing ? "Incident not found" : "Could not load this Incident"}</h3>
          <p>
            {missing
              ? "It does not exist, or you are not a member. Admins see no Incident unless added."
              : error.message}
          </p>
        </div>
      </Work>
    );
  } else if (!incident) {
    body = (
      <Work status={<b>{code}</b>}>
        <Loading what="Incident" />
      </Work>
    );
  } else {
    body = (
      <IncidentContext value={incident}>
        <Outlet />
      </IncidentContext>
    );
  }

  return (
    <Frame
      railLabel="Incident navigation"
      rail={rail}
      crumbs={crumbs}
      {...(incident ? { role: ROLE_LABEL[incident.your_role] } : {})}
    >
      {body}
    </Frame>
  );
}
