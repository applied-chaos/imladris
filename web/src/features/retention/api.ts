import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import type { RetentionYears } from "../../app/retention";
import { useSession } from "../../app/session";

export type Overview = Schemas["RetentionOverviewOut"];
export type ClosedIncident = Schemas["ClosedIncidentOut"];
export type Tombstone = Schemas["TombstoneOut"];
export type PurgePreview = Schemas["PurgePreviewOut"];

const base = "/admin/retention";
const overviewKey = ["admin", "retention"] as const;

export function useOverview(enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: overviewKey,
    queryFn: () => http<Overview>("GET", base),
    enabled,
  });
}

export function useSetDefault() {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (years: RetentionYears) => http<Overview>("PUT", `${base}/default`, { years }),
    onSuccess: (data) => client.setQueryData(overviewKey, data),
  });
}

export function usePreview(code: string | undefined) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...overviewKey, "preview", code ?? ""] as const,
    queryFn: () => http<PurgePreview>("GET", `${base}/incidents/${code}/purge`),
    enabled: code !== undefined,
  });
}

export function usePurge(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (confirm: string) =>
      http<Tombstone>("POST", `${base}/incidents/${code}/purge`, { confirm }),
    onSuccess: () => client.invalidateQueries({ queryKey: ["admin"] }),
  });
}
