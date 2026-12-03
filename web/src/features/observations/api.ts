import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";
import { incidentKeys } from "../incidents/api";
import { referenceKeys } from "../reference-data/api";

export type ObservationOut = Schemas["ObservationOut"];
export type ObservationDetail = Schemas["ObservationDetail"];
export type RelationshipOut = Schemas["RelationshipOut"];
export type RelationshipIn = Schemas["RelationshipIn"];
export type RelationshipTypeOut = Schemas["RelationshipTypeOut"];
export type MergePreview = Schemas["MergePreviewOut"];
export type MergeIn = Schemas["MergeIn"];
export type MergeOut = Schemas["MergeOut"];
export type MergeRecord = Schemas["MergeRecordOut"];
export type HistoryEntry = Schemas["HistoryEntryOut"];
export type EventOut = Schemas["EventOut"];
export type VerdictOut = Schemas["VerdictOut"];
export type VerdictIn = Schemas["VerdictIn"];
export type ReferenceList = Schemas["ReferenceList"];
export type ReferenceLinkOut = Schemas["LinkOut"];
export type ReferenceLinkIn = Schemas["LinkIn"];
export type CitationIn = Schemas["CitationIn"];
export type ObservationBody = { kind: Schemas["Kind"] } & Record<string, unknown>;

const base = (code: string) => `/incidents/${code}`;

export const observationKeys = {
  all: (code: string) => ["incidents", code, "observations"] as const,
  one: (code: string, obs: string) => ["incidents", code, "observations", obs] as const,
  types: (code: string) => ["incidents", code, "relationship-types"] as const,
  preview: (code: string, obs: string, into: string) =>
    ["incidents", code, "observations", obs, "merge-preview", into] as const,
  merges: (code: string, obs: string) =>
    ["incidents", code, "observations", obs, "merges"] as const,
  history: (code: string, obs: string) =>
    ["incidents", code, "observations", obs, "history"] as const,
  relationships: (code: string) => ["incidents", code, "relationships", "list"] as const,
  verdicts: (code: string) => ["incidents", code, "verdicts"] as const,
  referenceLinks: (code: string, obs: string) =>
    ["incidents", code, "reference-links", obs] as const,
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

export function useObservationEvents<T = EventOut[]>(
  code: string,
  obs: string,
  select?: (events: EventOut[]) => T,
) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...observationKeys.one(code, obs), "events"],
    queryFn: async () => {
      const out = await http<Schemas["TimelineOut"]>(
        "GET",
        `${base(code)}/timeline?observation=${encodeURIComponent(obs)}`,
      );
      return out.events;
    },
    ...(select ? { select } : {}),
  });
}

export function useLinkedEvents(code: string, obs: string) {
  return useObservationEvents(code, obs, (events) => events.map((e) => e.code));
}

export function useRelationshipTypes(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.types(code),
    queryFn: () => http<RelationshipTypeOut[]>("GET", `${base(code)}/relationship-types`),
    staleTime: Number.POSITIVE_INFINITY,
  });
}

export function useObservationHistory(code: string, obs: string) {
  const { http } = useSession();
  return useInfiniteQuery({
    queryKey: observationKeys.history(code, obs),
    initialPageParam: null as number | null,
    queryFn: ({ pageParam }) =>
      http<Schemas["ObservationHistoryOut"]>(
        "GET",
        `${base(code)}/observations/${obs}/history?limit=50${pageParam === null ? "" : `&cursor=${pageParam}`}`,
      ),
    getNextPageParam: (last) => last.next_cursor,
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

export function useMergePreview(code: string, obs: string, into: string | null) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.preview(code, obs, into ?? ""),
    queryFn: () =>
      http<MergePreview>(
        "GET",
        `${base(code)}/observations/${obs}/merge-preview?into=${encodeURIComponent(into ?? "")}`,
      ),
    enabled: into !== null,
  });
}

export function useMerge(code: string, obs: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: MergeIn) =>
      http<MergeOut>("POST", `${base(code)}/observations/${obs}/merge`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: incidentKeys.one(code) }),
  });
}

export function useMerges(code: string, obs: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.merges(code, obs),
    queryFn: () => http<MergeRecord[]>("GET", `${base(code)}/observations/${obs}/merges`),
  });
}

export function useUnmerge(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => http<MergeRecord>("POST", `${base(code)}/merges/${id}/reverse`),
    onSuccess: () => client.invalidateQueries({ queryKey: incidentKeys.one(code) }),
  });
}

export function useVerdicts(code: string, obs: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...observationKeys.verdicts(code), obs] as const,
    queryFn: () => http<VerdictOut[]>("GET", `${base(code)}/verdicts?observation=${obs}`),
  });
}

export function useAddVerdict(code: string, obs: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: VerdictIn) =>
      http<VerdictOut>("POST", `${base(code)}/observations/${obs}/verdicts`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: observationKeys.verdicts(code) }),
  });
}

export function useReferenceSearch(kind: string, q: string, enabled = true) {
  const { http } = useSession();
  return useQuery({
    queryKey: referenceKeys.search(kind, q),
    queryFn: () =>
      http<ReferenceList>("GET", `/reference-data?kind=${kind}&q=${encodeURIComponent(q)}`),
    enabled,
  });
}

export function useReferenceLinks(code: string, obs: string, enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.referenceLinks(code, obs),
    queryFn: () => http<ReferenceLinkOut[]>("GET", `${base(code)}/reference-links?source=${obs}`),
    enabled,
  });
}
