import type { ComponentType } from "react";
import type { RouteObject } from "react-router";

export interface NavItem {
  label: string;
  /** Path relative to /incidents/:code, e.g. "members". */
  path: string;
  /** Position in the Incident rail; see conventions for the agreed slots. */
  order: number;
  /** Rendered after the label, e.g. a count; receives the Incident code. */
  badge?: ComponentType<{ code: string }>;
}

export interface Feature {
  /** Top-level routes, e.g. "/". */
  routes?: RouteObject[];
  /** Routes under /incidents/:code, rendered inside the Incident shell. */
  incidentRoutes?: RouteObject[];
  incidentNav?: NavItem[];
  /** Links in the rail's "Shared across Incidents" section. */
  globalNav?: { label: string; to: string; order: number }[];
}

const modules = import.meta.glob<{ feature: Feature }>("../features/*/feature.tsx", {
  eager: true,
});

/** A Feature with the directory name that scopes its stylesheet (see FeatureScope). */
export const featureEntries = Object.entries(modules).map(([path, m]) => ({
  name: path.split("/")[2] ?? path,
  feature: m.feature,
}));

export const features: Feature[] = featureEntries.map((e) => e.feature);

const byOrder = (a: { order: number }, b: { order: number }) => a.order - b.order;

export const incidentNav: NavItem[] = features.flatMap((f) => f.incidentNav ?? []).sort(byOrder);
export const globalNav = features.flatMap((f) => f.globalNav ?? []).sort(byOrder);
