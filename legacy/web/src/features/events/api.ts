import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";
import { type Filters, toFilterBody, toQuery } from "./filters";

export type EventOut = Schemas["EventOut"];
export type EventIn = Schemas["EventIn"];
export type TimelineOut = Schemas["TimelineOut"];
export type SavedFilterOut = Schemas["SavedFilterOut"];
export type ExportOut = Schemas["ExportOut"];
export type ExportFormat = Schemas["ExportFormat"];
export type SkewOut = Schemas["SkewOut"];
export type SkewIn = Schemas["SkewIn"];

const base = (code: string) => `/incidents/${code}`;

export const eventKeys = {
  timeline: (code: string) => ["incidents", code, "timeline"] as const,
  filters: (code: string) => ["incidents", code, "timeline-filters"] as const,
  exports: (code: string) => ["incidents", code, "timeline-exports"] as const,
  skews: (code: string) => ["incidents", code, "clock-skews"] as const,
};

export function useTimeline(code: string, filters: Filters, columns: string[]) {
  const { http } = useSession();
  const query = toQuery(filters, columns).toString();
  return useQuery({
    queryKey: [...eventKeys.timeline(code), query],
    queryFn: () => http<TimelineOut>("GET", `${base(code)}/timeline?${query}`),
    placeholderData: keepPreviousData,
  });
}

export function useSavedFilters(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: eventKeys.filters(code),
    queryFn: () => http<SavedFilterOut[]>("GET", `${base(code)}/timeline/filters`),
  });
}

export function useSaveFilter(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (v: { name: string; filters: Filters; columns: string[] }) =>
      http<SavedFilterOut>("POST", `${base(code)}/timeline/filters`, {
        name: v.name,
        filters: toFilterBody(v.filters),
        columns: v.columns,
      }),
    onSuccess: () => client.invalidateQueries({ queryKey: eventKeys.filters(code) }),
  });
}

export function useDeleteFilter(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (id: string) => http<void>("DELETE", `${base(code)}/timeline/filters/${id}`),
    onSuccess: () => client.invalidateQueries({ queryKey: eventKeys.filters(code) }),
  });
}

export function useCreateEvent(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: EventIn) =>
      http<Schemas["EventDetail"]>("POST", `${base(code)}/events`, body),
    onSuccess: () => client.invalidateQueries({ queryKey: eventKeys.timeline(code) }),
  });
}

export function useExports(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: eventKeys.exports(code),
    queryFn: () => http<ExportOut[]>("GET", `${base(code)}/timeline/exports`),
  });
}

const EXTENSION: Record<ExportFormat, string> = {
  pdf: "pdf",
  csv: "csv",
  json: "json",
  stix: "json",
};

export function useExportTimeline(code: string) {
  const { fetchBlob } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (body: Schemas["ExportIn"]) => {
      const blob = await fetchBlob(`${base(code)}/timeline/export`, body);
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `${code}-timeline.${EXTENSION[body.format]}`;
      link.click();
      URL.revokeObjectURL(url);
    },
    onSuccess: () => client.invalidateQueries({ queryKey: eventKeys.exports(code) }),
  });
}

export function useClockSkews(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: eventKeys.skews(code),
    queryFn: () => http<SkewOut[]>("GET", `${base(code)}/clock-skews`),
  });
}

function invalidateSkew(client: ReturnType<typeof useQueryClient>, code: string) {
  return Promise.all([
    client.invalidateQueries({ queryKey: eventKeys.skews(code) }),
    client.invalidateQueries({ queryKey: eventKeys.timeline(code) }),
  ]);
}

export function useSetSkew(code: string, host: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: (body: SkewIn) =>
      http<SkewOut>("PUT", `${base(code)}/hosts/${host}/clock-skew`, body),
    onSuccess: () => invalidateSkew(client, code),
  });
}

export function useClearSkew(code: string, host: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: () => http<void>("DELETE", `${base(code)}/hosts/${host}/clock-skew`),
    onSuccess: () => invalidateSkew(client, code),
  });
}
