import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import type { Role } from "../../app/roles";
import { useSession } from "../../app/session";

export type IncidentOut = Schemas["IncidentOut"];
export type MemberOut = Schemas["MemberOut"];
export type AuditEntryOut = Schemas["AuditEntryOut"];

export const incidentKeys = {
  all: ["incidents"] as const,
  one: (code: string) => ["incidents", code] as const,
  members: (code: string) => ["incidents", code, "members"] as const,
  audit: (code: string) => ["incidents", code, "audit"] as const,
};

export function useIncidents() {
  const { http } = useSession();
  return useQuery({
    queryKey: incidentKeys.all,
    queryFn: () => http<IncidentOut[]>("GET", "/incidents"),
  });
}

export function useIncident(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: incidentKeys.one(code),
    queryFn: () => http<IncidentOut>("GET", `/incidents/${code}`),
  });
}

export function useMembers(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: incidentKeys.members(code),
    queryFn: () => http<MemberOut[]>("GET", `/incidents/${code}/members`),
  });
}

export function useAudit(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: incidentKeys.audit(code),
    queryFn: () => http<AuditEntryOut[]>("GET", `/incidents/${code}/audit?limit=1`),
  });
}

export function usePrincipalSearch(q: string) {
  const { http } = useSession();
  const term = q.trim();
  return useQuery({
    queryKey: ["principals", term],
    queryFn: () =>
      http<Schemas["PrincipalOut"][]>("GET", `/principals?q=${encodeURIComponent(term)}`),
    enabled: term.length > 0,
    staleTime: 30_000,
  });
}

export function useCreateIncident() {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: Schemas["IncidentCreate"]) => http<IncidentOut>("POST", "/incidents", body),
    onSuccess: () => client.invalidateQueries({ queryKey: incidentKeys.all }),
  });
}

/** Membership changes: add, change role, remove. Each refreshes the Incident's queries. */
export function useMembership(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  const onSuccess = () => client.invalidateQueries({ queryKey: incidentKeys.all });
  const base = `/incidents/${code}/members`;
  return {
    add: useMutation({
      mutationFn: (body: { username: string; role: Role }) => http<MemberOut[]>("POST", base, body),
      onSuccess,
    }),
    changeRole: useMutation({
      mutationFn: ({ username, role }: { username: string; role: Role }) =>
        http<MemberOut[]>("PATCH", `${base}/${encodeURIComponent(username)}`, { role }),
      onSuccess,
    }),
    remove: useMutation({
      mutationFn: (username: string) =>
        http<void>("DELETE", `${base}/${encodeURIComponent(username)}`),
      onSuccess,
    }),
  };
}
