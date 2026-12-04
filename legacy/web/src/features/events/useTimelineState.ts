import { useCallback } from "react";
import { useSearchParams } from "react-router";
import {
  columnsFromParams,
  DEFAULT_COLUMNS,
  type Filters,
  filtersFromParams,
  toParams,
} from "./filters";

/** Filters and visible columns live in the URL so the Export screen sees the same Timeline. */
export function useTimelineState() {
  const [params, setParams] = useSearchParams();
  const filters = filtersFromParams(params);
  const explicit = columnsFromParams(params);
  const columns = explicit ?? DEFAULT_COLUMNS;

  const update = useCallback(
    (next: Filters, cols: string[] | null) => setParams(toParams(next, cols), { replace: true }),
    [setParams],
  );
  return {
    filters,
    columns,
    setFilters: (next: Filters) => update(next, explicit),
    setColumns: (cols: string[] | null) => update(filters, cols),
    apply: update,
    search: params.toString(),
  };
}
