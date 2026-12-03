import type { Schemas } from "./http";

export type Role = Schemas["Role"];
export type IncidentStatus = Schemas["IncidentStatus"];

export const ROLE_LABEL: Record<Role, string> = {
  viewer: "Viewer",
  analyst: "Analyst",
  lead: "Lead",
};

export const ROLES: readonly Role[] = ["lead", "analyst", "viewer"];

export const INCIDENT_STATUSES: readonly IncidentStatus[] = [
  "open",
  "contained",
  "eradicated",
  "recovered",
  "closed",
];

export function parseRole(value: string): Role | null {
  return ROLES.find((r) => r === value) ?? null;
}
