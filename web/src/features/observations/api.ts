import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type ObservationOut = Schemas["ObservationOut"];
export type ObservationDetail = Schemas["ObservationDetail"];
export type RelationshipOut = Schemas["RelationshipOut"];
export type RelationshipIn = Schemas["RelationshipIn"];
export type RelationshipTypeOut = Schemas["RelationshipTypeOut"];
export type AuditEntryOut = Schemas["AuditEntryOut"];
export type ObservationBody = { kind: Schemas["Kind"] } & Record<string, unknown>;

const base = (code: string) => `/incidents/${code}`;

export const observationKeys = {
  all: (code: string) => ["incidents", code, "observations"] as const,
  one: (code: string, obs: string) => ["incidents", code, "observations", obs] as const,
  types: (code: string) => ["incidents", code, "relationship-types"] as const,
  audit: (code: string) => ["incidents", code, "audit", "observations"] as const,
};

export function useObservations(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.all(code),
    queryFn: () => http<ObservationOut[]>("GET", `${base(code)}/observations`),
  });
}

export function useObservation(code: string, obs: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.one(code, obs),
    queryFn: () => http<ObservationDetail>("GET", `${base(code)}/observations/${obs}`),
  });
}

export function useRelationshipTypes(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.types(code),
    queryFn: () => http<RelationshipTypeOut[]>("GET", `${base(code)}/relationship-types`),
    staleTime: Number.POSITIVE_INFINITY,
  });
}

export function useObservationHistory(code: string, obs: string, enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...observationKeys.audit(code), obs],
    queryFn: async () => {
      const entries = await http<AuditEntryOut[]>("GET", `${base(code)}/audit`);
      return entries.filter(
        (e) =>
          e.entity_type === "observation" && (e.after as { code?: string } | null)?.code === obs,
      );
    },
    enabled,
  });
}

export function useCreateObservation(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: ObservationBody) =>
      http<ObservationOut>("POST", `${base(code)}/observations`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: observationKeys.all(code) }),
  });
}

export function useEditObservation(code: string, obs: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: Schemas["ObservationPatch"]) =>
      http<ObservationOut>("PATCH", `${base(code)}/observations/${obs}`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: observationKeys.all(code) }),
  });
}

export function useCreateRelationship(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: RelationshipIn) =>
      http<RelationshipOut>("POST", `${base(code)}/relationships`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: observationKeys.all(code) }),
  });
}
