import { createContext, Fragment, useContext, useEffect, useState } from "react";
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
import { Icon } from "../../app/icon";
import { ROLE_LABEL } from "../../app/roles";
import { Frame, Loading, NoticeContext, Work } from "../../app/shell";
import { IncidentSearch } from "../search/IncidentSearch";
import { type IncidentOut, useIncident, useIncidents } from "./api";
import "./incidents.css";

/** Route `handle` for pages below a rail section; adds a breadcrumb after the section. */
export interface RouteHandle {
  crumb?: string | ((params: Params) => string);
}

function isRouteHandle(handle: unknown): handle is RouteHandle {
  return typeof handle === "object" && handle !== null;
}

const IncidentContext = createContext<IncidentOut | null>(null);

const CrumbSuffixContext = createContext<(label: string | null) => void>(() => {});

/** Adds a last breadcrumb that depends on loaded data, such as the Report's version. */
export function useCrumbSuffix(label: string | undefined): void {
  const set = useContext(CrumbSuffixContext);
  useEffect(() => {
    set(label ?? null);
    return () => set(null);
  }, [label, set]);
}

const RealRoleContext = createContext<IncidentOut["your_role"] | null>(null);

/** The Incident as the UI should treat it: a closed Incident is read-only, so everyone is a Viewer. */
export function useCurrentIncident(): IncidentOut {
  const incident = useContext(IncidentContext);
  if (!incident) throw new Error("useCurrentIncident outside an Incident route");
  return incident;
}

/** Only Incident Status uses this: a Lead reopens a closed Incident. */
export function useIsLead(): boolean {
  return useContext(RealRoleContext) === "lead";
}

function ReadOnlyNotice(props: { code: string; isLead: boolean }) {
  return (
    <div className="callout" role="note">
      <Icon name="i-lock" />
      <div>
        <strong>This Incident is closed and read-only.</strong>{" "}
        <span className="muted">
          {props.isLead ? (
            <>
              Reopen it from <Link to={`/incidents/${props.code}/status`}>Incident Status</Link> to
              make changes.
            </>
          ) : (
            "A Lead can reopen it."
          )}
        </span>
      </div>
    </div>
  );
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
  const [suffix, setSuffix] = useState<string | null>(null);
  const matched = useMatches().flatMap((m) => {
    const crumb = isRouteHandle(m.handle) ? m.handle.crumb : undefined;
    if (!crumb) return [];
    return [typeof crumb === "function" ? crumb(m.params) : crumb];
  });
  const trail = suffix ? [...matched, suffix] : matched;
  const section = incidentNav.find((n) => pathname.startsWith(`/incidents/${code}/${n.path}`));

  const crumbs = (
    <>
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
    const closed = incident.status === "closed";
    const isLead = incident.your_role === "lead";
    body = (
      <RealRoleContext value={incident.your_role}>
        <IncidentContext value={closed ? { ...incident, your_role: "viewer" } : incident}>
          <NoticeContext value={closed ? <ReadOnlyNotice code={code} isLead={isLead} /> : null}>
            <CrumbSuffixContext value={setSuffix}>
              <Outlet />
            </CrumbSuffixContext>
          </NoticeContext>
        </IncidentContext>
      </RealRoleContext>
    );
  }

  return (
    <Frame
      railLabel="Incident navigation"
      rail={rail}
      crumbs={crumbs}
      search={<IncidentSearch code={code} />}
      {...(incident ? { role: ROLE_LABEL[incident.your_role] } : {})}
    >
      {body}
    </Frame>
  );
}
