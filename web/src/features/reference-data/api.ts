import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type RefKind = Schemas["RefKind"];
export type ReferenceList = Schemas["ReferenceList"];
export type ReferenceOut = Schemas["ReferenceOut"];
export type ReferenceDetail = Schemas["ReferenceDetail"];
export type ReferenceIn = Schemas["ReferenceIn"];
export type ProposalOut = Schemas["ProposalOut"];

const keys = {
  all: ["reference-data"] as const,
  list: (kind: RefKind, q: string) => ["reference-data", "list", kind, q] as const,
  one: (code: string) => ["reference-data", "one", code] as const,
};

export function useReferenceList(kind: RefKind, q: string) {
  const { http } = useSession();
  const query = new URLSearchParams({ kind, limit: "500" });
  if (q) query.set("q", q);
  return useQuery({
    queryKey: keys.list(kind, q),
    queryFn: () => http<ReferenceList>("GET", `/reference-data?${query}`),
  });
}

export function useReferenceItem(code: string | null) {
  const { http } = useSession();
  return useQuery({
    queryKey: keys.one(code ?? ""),
    queryFn: () => http<ReferenceDetail>("GET", `/reference-data/${code}`),
    enabled: code !== null,
  });
}

export function useCreateReference() {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: ReferenceIn) => http<ReferenceOut>("POST", "/reference-data", body),
    onSuccess: () => client.invalidateQueries({ queryKey: keys.all }),
  });
}

export function useAddUses(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (target: string) =>
      http<ReferenceDetail>("POST", `/reference-data/${code}/relations`, {
        type: "uses",
        target,
      }),
    onSuccess: () => client.invalidateQueries({ queryKey: keys.all }),
  });
}

export function useProposals(enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...keys.all, "proposals"] as const,
    queryFn: () => http<ProposalOut[]>("GET", "/reference-data/proposals"),
    enabled,
  });
}

export function useProposeCreate() {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (create: ReferenceIn) =>
      http<ProposalOut>("POST", "/reference-data/proposals", { action: "create", create }),
    onSuccess: () => client.invalidateQueries({ queryKey: keys.all }),
  });
}

export function useReviewProposal() {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (v: { id: string; reject?: string }) =>
      v.reject === undefined
        ? http<ProposalOut>("POST", `/reference-data/proposals/${v.id}/accept`)
        : http<ProposalOut>("POST", `/reference-data/proposals/${v.id}/reject`, {
            reason: v.reject,
          }),
    onSuccess: () => client.invalidateQueries({ queryKey: keys.all }),
  });
}

export type ReferencePatch = Schemas["ReferencePatch"];

export function useEditReference(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (edit: ReferencePatch) =>
      http<ReferenceOut>("PATCH", `/reference-data/${code}`, edit),
    onSuccess: () => client.invalidateQueries({ queryKey: keys.all }),
  });
}

export function useProposeEdit(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (edit: ReferencePatch) =>
      http<ProposalOut>("POST", "/reference-data/proposals", {
        action: "edit",
        reference: code,
        edit,
      }),
    onSuccess: () => client.invalidateQueries({ queryKey: keys.all }),
  });
}
