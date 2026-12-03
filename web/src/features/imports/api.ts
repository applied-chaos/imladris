import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import type { Schemas } from "../../app/http";
import { useSession } from "../../app/session";

export type ImportSummary = Schemas["ImportSummary"];
export type ImportDetail = Schemas["ImportDetail"];
export type ImportRecord = Schemas["ImportRecordOut"];
export type RecordsPage = Schemas["ImportRecordsOut"];
export type RollbackPreview = Schemas["RollbackPreview"];
export type AcceptResult = Schemas["AcceptResult"];
export type RecordType = Schemas["RecordType"];

export interface RecordFilters {
  type: RecordType | "";
  reviewState: Schemas["ReviewState"] | "";
  warningsOnly: boolean;
  warning: string;
}

export const NO_FILTERS: RecordFilters = {
  type: "",
  reviewState: "",
  warningsOnly: false,
  warning: "",
};

const base = (code: string) => `/incidents/${code}/imports`;

export function useImports(code: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: ["incidents", code, "imports"] as const,
    queryFn: () => http<ImportSummary[]>("GET", base(code)),
  });
}

export function useImport(code: string, importCode: string) {
  const { http } = useSession();
  return useQuery({
    queryKey: ["incidents", code, "imports", importCode] as const,
    queryFn: () => http<ImportDetail>("GET", `${base(code)}/${importCode}`),
  });
}

export function useImportRecords(code: string, importCode: string, f: RecordFilters) {
  const { http } = useSession();
  const params = new URLSearchParams({ limit: "100" });
  if (f.type) params.set("type", f.type);
  if (f.reviewState) params.set("review_state", f.reviewState);
  if (f.warningsOnly) params.set("warnings_only", "true");
  if (f.warning) params.set("warning", f.warning);
  return useQuery({
    queryKey: ["incidents", code, "imports", importCode, "records", f] as const,
    queryFn: () => http<RecordsPage>("GET", `${base(code)}/${importCode}/records?${params}`),
  });
}

export function useRollbackPreview(code: string, importCode: string, enabled: boolean) {
  const { http } = useSession();
  return useQuery({
    queryKey: ["incidents", code, "imports", importCode, "rollback-preview"] as const,
    queryFn: () => http<RollbackPreview>("GET", `${base(code)}/${importCode}/rollback-preview`),
    enabled,
  });
}

export function useImportActions(code: string, importCode: string) {
  const { http } = useSession();
  const client = useQueryClient();
  const done = () => client.invalidateQueries({ queryKey: ["incidents", code] });
  return {
    rollBack: useMutation({
      mutationFn: (confirm: string) =>
        http<ImportDetail>("POST", `${base(code)}/${importCode}/rollback`, { confirm }),
      onSuccess: done,
    }),
    restore: useMutation({
      mutationFn: (record: string) =>
        http<ImportRecord>("POST", `${base(code)}/${importCode}/records/${record}/restore`, {}),
      onSuccess: done,
    }),
    acceptValid: useMutation({
      mutationFn: () => http<AcceptResult>("POST", `${base(code)}/${importCode}/accept`, {}),
      onSuccess: done,
    }),
  };
}
