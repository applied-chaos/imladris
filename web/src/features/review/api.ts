import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type Queue = Schemas["QueueOut"];
export type ClaimOut = Schemas["ClaimOut"];
export type ClaimDetail = Schemas["ClaimDetail"];
export type ClaimKind = Schemas["ReviewKind"];

const base = (code: string) => `/incidents/${code}/review`;

export const reviewKeys = {
  queue: (code: string, kind: string, agent: string, imported: string) =>
    ["incidents", code, "review", "queue", kind, agent, imported] as const,
  claim: (code: string, claim: string) => ["incidents", code, "review", "claim", claim] as const,
};

export function useQueue(code: string, kind = "", agent = "", imported = "") {
  const { http } = useSession();
  const params = new URLSearchParams();
  if (kind) params.set("kind", kind);
  if (agent) params.set("agent", agent);
  if (imported) params.set("import", imported);
  const query = params.size > 0 ? `?${params}` : "";
  return useQuery({
    queryKey: reviewKeys.queue(code, kind, agent, imported),
    queryFn: () => http<Queue>("GET", `${base(code)}${query}`),
  });
}

export function useClaim(code: string, claim: string | undefined) {
  const { http } = useSession();
  return useQuery({
    queryKey: reviewKeys.claim(code, claim ?? ""),
    queryFn: () => http<ClaimDetail>("GET", `${base(code)}/${claim}`),
    enabled: claim !== undefined,
  });
}

export function useReviewActions(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  const done = () => client.invalidateQueries({ queryKey: ["incidents", code] });
  return {
    accept: useMutation({
      mutationFn: (claim: string) => http<ClaimDetail>("POST", `${base(code)}/${claim}/accept`, {}),
      onSuccess: done,
    }),
    reject: useMutation({
      mutationFn: (v: { claim: string; reason: string }) =>
        http<ClaimDetail>("POST", `${base(code)}/${v.claim}/reject`, { reason: v.reason }),
      onSuccess: done,
    }),
    acceptMany: useMutation({
      mutationFn: (codes: string[]) => http<ClaimOut[]>("POST", `${base(code)}/accept`, { codes }),
      onSuccess: done,
    }),
  };
}
