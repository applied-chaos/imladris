import type { Schemas } from "./http";

export type RetentionYears = Schemas["RetentionOut"]["years"];
export const RETENTION_YEARS: readonly RetentionYears[] = [1, 2, 3, 5];

export function parseRetentionYears(value: string): RetentionYears | null {
  return RETENTION_YEARS.find((y) => String(y) === value) ?? null;
}
