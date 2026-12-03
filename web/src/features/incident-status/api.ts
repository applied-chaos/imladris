import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";
import { incidentKeys } from "../incidents/api";

export type IncidentStatusOut = Schemas["IncidentStatusOut"];
export type StatusChange = Schemas["StatusChangeOut"];
export type Phase = Schemas["PhaseOut"];
export type RetentionYears = Schemas["RetentionOut"]["years"];
export const RETENTION_YEARS: readonly RetentionYears[] = [1, 2, 3, 5];

const path = (code: string) => `/incidents/${code}/status`;

export function useIncidentStatus(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...incidentKeys.one(code), "status"] as const,
    queryFn: () => http<IncidentStatusOut>("GET", path(code)),
  });
}

export function useChangeStatus(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: {
      to: Schemas["IncidentStatus"];
      note: string;
      retention_years?: RetentionYears;
    }) => http<IncidentStatusOut>("POST", path(code), body),
    onSuccess: () => client.invalidateQueries({ queryKey: incidentKeys.all }),
  });
}

export function useReopen(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: { note: string }) =>
      http<IncidentStatusOut>("POST", `${path(code)}/reopen`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: incidentKeys.all }),
  });
}
