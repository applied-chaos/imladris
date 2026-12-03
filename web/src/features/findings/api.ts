import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";
import { eventKeys } from "../events/api";
import { incidentKeys } from "../incidents/api";
import { observationKeys } from "../observations/api";
import { referenceKeys } from "../reference-data/api";
import { reviewKeys } from "../review/api";

export type FindingDetail = Schemas["FindingDetail"];
export type FindingSummary = Schemas["FindingSummary"];
export type FindingList = Schemas["FindingList"];
export type FindingCitationOut = Schemas["FindingCitationOut"];
export type FindingCitationIn = Schemas["FindingCitationIn"];
export type SupportNode = Schemas["SupportNode"];
export type SupportFilter = "all" | "supported" | "unsupported" | "refuted" | "cycle";

const base = (code: string) => `/incidents/${code}/findings`;

export const findingKeys = {
  all: (code: string) => ["incidents", code, "findings"] as const,
  list: (code: string, support: SupportFilter) =>
    ["incidents", code, "findings", "list", support] as const,
  one: (code: string, fd: string) => ["incidents", code, "findings", "one", fd] as const,
};

export function useFindings(code: string, support: SupportFilter) {
  const { http } = useSession();
  return useQuery({
    queryKey: findingKeys.list(code, support),
    queryFn: () => http<FindingList>("GET", `${base(code)}?support=${support}`),
  });
}

export function useFinding(code: string, fd: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: findingKeys.one(code, fd),
    queryFn: () => http<FindingDetail>("GET", `${base(code)}/${fd}`),
  });
}

export function useCreateFinding(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: Schemas["FindingIn"]) => http<FindingDetail>("POST", base(code), body),
    onSuccess: () => client.invalidateQueries({ queryKey: findingKeys.all(code) }),
  });
}

export function useEditFinding(code: string, fd: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: Schemas["FindingPatch"]) =>
      http<FindingDetail>("PATCH", `${base(code)}/${fd}`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: findingKeys.all(code) }),
  });
}

export function useCite(code: string, fd: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: FindingCitationIn) =>
      http<FindingCitationOut>("POST", `${base(code)}/${fd}/citations`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: findingKeys.all(code) }),
  });
}

export function useUncite(code: string, fd: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => http<void>("DELETE", `${base(code)}/${fd}/citations/${id}`),
    onSuccess: () => client.invalidateQueries({ queryKey: findingKeys.all(code) }),
  });
}

export function useRelationships(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: observationKeys.relationships(code),
    queryFn: () => http<Schemas["RelationshipOut"][]>("GET", `/incidents/${code}/relationships`),
  });
}

export type AttackLink = Schemas["LinkOut"];
export type ReferenceItem = Schemas["ReferenceOut"];

export function useAttackLinks(code: string, fd: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...findingKeys.one(code, fd), "attack-links"] as const,
    queryFn: () => http<AttackLink[]>("GET", `/incidents/${code}/reference-links?source=${fd}`),
    retry: false,
  });
}

export function useAttackPatternSearch(q: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: referenceKeys.search("attack_pattern", q),
    queryFn: () =>
      http<Schemas["ReferenceList"]>(
        "GET",
        `/reference-data?kind=attack_pattern&limit=8&q=${encodeURIComponent(q)}`,
      ),
    enabled: q.trim().length >= 2,
  });
}

export function useLinkAttackPattern(code: string, fd: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (reference: string) =>
      http<AttackLink>("POST", `/incidents/${code}/reference-links`, {
        type: "uses",
        source: fd,
        reference,
      }),
    onSuccess: () => client.invalidateQueries({ queryKey: findingKeys.one(code, fd) }),
  });
}

export function useUnlinkAttackPattern(code: string, fd: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (link: string) =>
      http<null>("DELETE", `/incidents/${code}/reference-links/${link}`),
    onSuccess: () => client.invalidateQueries({ queryKey: findingKeys.one(code, fd) }),
  });
}

export function useEventChoices(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: [...eventKeys.timeline(code), "event-choices"] as const,
    queryFn: () => http<Schemas["TimelineOut"]>("GET", `/incidents/${code}/timeline`),
    select: (timeline) =>
      timeline.events.map((e) => ({ code: e.code, description: e.description })),
  });
}

export type ClaimDetail = Schemas["ClaimDetail"];

export function useReliance(code: string, fd: string, enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: reviewKeys.claim(code, fd),
    queryFn: () => http<ClaimDetail>("GET", `/incidents/${code}/review/${fd}`),
    enabled,
  });
}

export function useRejectFinding(code: string, fd: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (reason: string) =>
      http<ClaimDetail>("POST", `/incidents/${code}/review/${fd}/reject`, { reason }),
    onSuccess: () => client.invalidateQueries({ queryKey: incidentKeys.one(code) }),
  });
}
