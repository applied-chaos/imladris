import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";
import { incidentKeys } from "../incidents/api";

export type ReportOut = Schemas["ReportOut"];
export type ReportFormat = Schemas["ReportFormat"];

const path = (code: string) => `/incidents/${code}/report`;
const reportKey = (code: string) => [...incidentKeys.one(code), "report"] as const;

const EXTENSION: Record<ReportFormat, string> = { pdf: "pdf", markdown: "md", json: "json" };

export function useReport(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: reportKey(code),
    queryFn: () => http<ReportOut>("GET", path(code)),
  });
}

export function useApproveReport(code: string) {
  const { http } = useSession();
  const client = useQueryClient();
  return useMutation({
    mutationFn: () => http<Schemas["ReportVersion"]>("POST", `${path(code)}/approve`),
    onSuccess: () => client.invalidateQueries({ queryKey: reportKey(code) }),
  });
}

export function useExportReport(code: string) {
  const { fetchBlob } = useSession();
  return useMutation({
    mutationFn: async (format: ReportFormat) => {
      const blob = await fetchBlob(`${path(code)}/export`, { format });
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = `${code}-report.${EXTENSION[format]}`;
      link.click();
      URL.revokeObjectURL(url);
    },
  });
}
