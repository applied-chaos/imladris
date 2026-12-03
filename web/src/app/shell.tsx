import { createContext, type ReactNode, useContext } from "react";
import { Link, NavLink } from "react-router";
import { globalNav } from "./features";
import { useSession } from "./session";

/** A notice shown at the top of every page's main column, e.g. that the Incident is read-only. */
export const NoticeContext = createContext<ReactNode>(null);

const ScopeContext = createContext("");

/** Names the feature whose stylesheet applies to the pages below; Work puts it on the page root as `f-<name>`. */
export function FeatureScope(props: { name: string; children: ReactNode }) {
  return <ScopeContext value={`f-${props.name}`}>{props.children}</ScopeContext>;
}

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

export function Work(props: {
  children: ReactNode;
  aside?: ReactNode;
  status: ReactNode;
  mainClassName?: string;
}) {
  const notice = useContext(NoticeContext);
  const scope = useContext(ScopeContext);
  const classes = ["work", props.aside ? "work--aside" : "", scope].filter(Boolean).join(" ");
  return (
    <>
      <div className={classes}>
        <main className={props.mainClassName ? `main ${props.mainClassName}` : "main"}>
          {notice}
          {props.children}
        </main>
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
