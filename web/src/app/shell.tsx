import type { ReactNode } from "react";
import { Link, NavLink } from "react-router";
import { globalNav } from "./features";
import { useSession } from "./session";

/** The application grid: rail, top bar, then the page's <Work> (work area and status line). */
export function Frame(props: {
  railLabel: string;
  rail: ReactNode;
  crumbs: ReactNode;
  search?: ReactNode;
  role?: string;
  children: ReactNode;
}) {
  const { me } = useSession();
  const role = props.role ?? (me.is_admin ? "Admin" : undefined);
  return (
    <div className="app">
      <aside className="rail" aria-label={props.railLabel}>
        <Link className="wordmark" to="/">
          imladris
        </Link>
        {props.rail}
        {globalNav.length > 0 && (
          <nav className="nav nav--global" aria-label="Shared across Incidents">
            {globalNav.map((item) => (
              <NavLink key={item.to} to={item.to}>
                {item.label}
              </NavLink>
            ))}
          </nav>
        )}
      </aside>
      <header className="top">
        <nav className="crumbs" aria-label="Breadcrumb">
          {props.crumbs}
        </nav>
        {props.search ?? <div className="search" />}
        <span className="who">
          {me.username}
          {role && <span className="muted">{role}</span>}
        </span>
      </header>
      {props.children}
    </div>
  );
}

export function Work(props: { children: ReactNode; aside?: ReactNode; status: ReactNode }) {
  return (
    <>
      <div className={props.aside ? "work work--aside" : "work"}>
        <main className="main">{props.children}</main>
        {props.aside}
      </div>
      <footer className="status-line" aria-live="polite">
        {props.status}
      </footer>
    </>
  );
}

export function Loading(props: { what: string }) {
  return (
    <span className="skeleton" role="status">
      <span className="sr">Loading {props.what}</span>
    </span>
  );
}
