import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type EvidenceOut = Schemas["EvidenceOut"];
export type RestrictedEvidenceOut = Schemas["RestrictedEvidenceOut"];
export type EvidenceView = EvidenceOut | RestrictedEvidenceOut;
export type CustodyEntryOut = Schemas["CustodyEntryOut"];
export type Preview = Schemas["Preview"];
export type CitedByOut = Schemas["CitedByOut"];

const base = (code: string) => `/incidents/${code}/evidence`;

export const evidenceKeys = {
  list: (code: string) => ["incidents", code, "evidence"] as const,
  one: (code: string, ev: string) => ["incidents", code, "evidence", ev] as const,
  custody: (code: string, ev: string) => ["incidents", code, "evidence", ev, "custody"] as const,
  citedBy: (code: string, ev: string) => ["incidents", code, "evidence", ev, "cited-by"] as const,
  preview: (code: string, ev: string, start: number) =>
    ["incidents", code, "evidence", ev, "preview", start] as const,
};

export function useEvidenceList(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: evidenceKeys.list(code),
    queryFn: () => http<EvidenceView[]>("GET", base(code)),
  });
}

export function useEvidence(code: string, ev: string, enabled = true) {
  const { http } = useSession();
  return useQuery({
    queryKey: evidenceKeys.one(code, ev),
    queryFn: () => http<EvidenceView>("GET", `${base(code)}/${ev}`),
    enabled,
  });
}

export function useCustody(code: string, ev: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: evidenceKeys.custody(code, ev),
    queryFn: () => http<CustodyEntryOut[]>("GET", `${base(code)}/${ev}/custody`),
  });
}

/** Each fetch is an access in the Chain of Custody, so a window is fetched once per visit. */
export function usePreview(
  code: string,
  ev: string,
  start: number,
  count: number,
  enabled: boolean,
) {
  const { http } = useSession();
  const client = useQueryClient();
  return useQuery({
    queryKey: evidenceKeys.preview(code, ev, start),
    queryFn: async () => {
      const preview = await http<Preview>(
        "GET",
        `${base(code)}/${ev}/preview?start=${start}&count=${count}`,
      );
      await client.invalidateQueries({ queryKey: evidenceKeys.custody(code, ev) });
      return preview;
    },
    enabled,
    staleTime: Number.POSITIVE_INFINITY,
    retry: false,
  });
}

export function useAddEvidence(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: FormData | Schemas["EvidenceRegister"]) =>
      http<EvidenceView>(
        "POST",
        body instanceof FormData ? base(code) : `${base(code)}/register`,
        body,
      ),
    onSuccess: () => client.invalidateQueries({ queryKey: evidenceKeys.list(code) }),
  });
}

export function useDownload(code: string, ev: string) {
  const { fetchBlob } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (filename: string) => {
      const blob = await fetchBlob(`${base(code)}/${ev}/content`);
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = filename;
      link.click();
      URL.revokeObjectURL(url);
    },
    onSuccess: () => client.invalidateQueries({ queryKey: evidenceKeys.custody(code, ev) }),
  });
}

export function useRestrict(code: string, ev: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (named: string[] | null) =>
      named
        ? http<EvidenceView>("PUT", `${base(code)}/${ev}/restriction`, { named_members: named })
        : http<EvidenceView>("DELETE", `${base(code)}/${ev}/restriction`),
    onSuccess: () => client.invalidateQueries({ queryKey: evidenceKeys.list(code) }),
  });
}

export function useRedact(code: string, ev: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: FormData) =>
      http<EvidenceView>("POST", `${base(code)}/${ev}/redactions`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: evidenceKeys.list(code) }),
  });
}

export function useCitedBy(code: string, ev: string, enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: evidenceKeys.citedBy(code, ev),
    queryFn: () => http<CitedByOut[]>("GET", `${base(code)}/${ev}/cited-by`),
    enabled,
  });
}

export function useCiteFromEvidence(code: string, ev: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: Schemas["CiteIn"]) =>
      http<CitedByOut>("POST", `${base(code)}/${ev}/cite`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: evidenceKeys.list(code) }),
  });
}
