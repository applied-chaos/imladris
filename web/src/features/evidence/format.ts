import type { Schemas } from "../../app/http";

export type EvidenceType = Schemas["EvidenceType"];

export const EVIDENCE_TYPES: readonly EvidenceType[] = [
  "file",
  "log_extract",
  "command_output",
  "screenshot",
  "written_observation",
];

export const typeLabel = (type: EvidenceType) => type.replaceAll("_", " ");

export function formatSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 ** 2) return `${Math.round(bytes / 1024)} KB`;
  if (bytes < 1024 ** 3) return `${(bytes / 1024 ** 2).toFixed(1)} MB`;
  return `${(bytes / 1024 ** 3).toFixed(1)} GB`;
}

export const shortHash = (sha256: string) => `${sha256.slice(0, 6)}…${sha256.slice(-4)}`;

function offsetMs(instant: number, zone: string): number {
  const parts = new Intl.DateTimeFormat("en-GB", {
    timeZone: zone,
    hourCycle: "h23",
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
  }).formatToParts(new Date(instant));
  const n = (type: string) => Number(parts.find((p) => p.type === type)?.value);
  const local = Date.UTC(n("year"), n("month") - 1, n("day"), n("hour"), n("minute"), n("second"));
  return local - Math.floor(instant / 1000) * 1000;
}

/** The instant at which the wall clock in `zone` reads `date` (YYYY-MM-DD) and `time` (HH:MM). */
export function zonedToUtc(date: string, time: string, zone: string): Date | null {
  const d = /^(\d{4})-(\d{2})-(\d{2})$/.exec(date);
  const t = /^(\d{2}):(\d{2})$/.exec(time);
  if (!d || !t) return null;
  const [, y, mo, da] = d.map(Number);
  const [, h, mi] = t.map(Number);
  const wall = Date.UTC(y as number, (mo as number) - 1, da as number, h as number, mi as number);
  const check = new Date(wall);
  if (
    check.getUTCFullYear() !== y ||
    check.getUTCMonth() !== (mo as number) - 1 ||
    check.getUTCDate() !== da ||
    (h as number) > 23 ||
    (mi as number) > 59
  ) {
    return null;
  }
  const first = wall - offsetMs(wall, zone);
  return new Date(wall - offsetMs(first, zone));
}

/** Hex SHA-256 of a file, computed in the browser. */
export async function sha256Hex(file: Blob): Promise<string> {
  const digest = await crypto.subtle.digest("SHA-256", await file.arrayBuffer());
  return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, "0")).join("");
}

const UNITS: Record<string, number> = {
  B: 1,
  KB: 1024,
  MB: 1024 ** 2,
  GB: 1024 ** 3,
  TB: 1024 ** 4,
};

/** Bytes from "16 GB", "48.2 MB" or a bare byte count; null when it is not a size. */
export function parseSize(text: string): number | null {
  const m = /^(\d+(?:\.\d+)?)\s*([A-Za-z]{1,2})?$/.exec(text.trim());
  if (!m) return null;
  const unit = m[2] ? UNITS[m[2].toUpperCase()] : 1;
  if (unit === undefined) return null;
  if (!m[2] && m[1]?.includes(".")) return null;
  return Math.round(Number(m[1]) * unit);
}
