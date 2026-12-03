import type { Schemas } from "../../app/http";

type Precision = Schemas["Precision"];

const pad = (n: number) => String(n).padStart(2, "0");

export function utcDay(iso: string): string {
  const d = new Date(iso);
  return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
}

/** The clock part of a time, as precise as the Event's precision claims. */
export function clock(iso: string, precision: Precision): string {
  const d = new Date(iso);
  const hh = pad(d.getUTCHours());
  const mm = pad(d.getUTCMinutes());
  if (precision === "day") return "all day";
  if (precision === "hour") return `${hh}:00`;
  if (precision === "minute") return `${hh}:${mm}`;
  return `${hh}:${mm}:${pad(d.getUTCSeconds())}`;
}

export function timeSpan(e: { time: string; end_time: string | null; precision: Precision }) {
  if (!e.end_time) return clock(e.time, e.precision);
  return `${clock(e.time, e.precision)}–${clock(e.end_time, e.precision)}`;
}

export function minutesBetween(a: string, b: string): number {
  return Math.round((new Date(b).getTime() - new Date(a).getTime()) / 60_000);
}

/** "47 min" for spans, "5h 10m" and "1d 13h 08m" for compressed gaps. */
export function duration(minutes: number, style: "span" | "gap"): string {
  if (style === "span" && minutes < 60) return `${minutes} min`;
  const days = Math.floor(minutes / 1440);
  const hours = Math.floor((minutes % 1440) / 60);
  const mins = minutes % 60;
  if (days > 0) return `${days}d ${hours}h ${pad(mins)}m`;
  return `${hours}h ${pad(mins)}m`;
}

/** Time of day the source clock recorded, with seconds, before Clock Skew was applied. */
export function recordedClock(iso: string): string {
  const d = new Date(iso);
  return `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())}`;
}

export function skewTitle(skew: Schemas["SkewOut"], otherHosts: string[] = []): string {
  const base = `Clock Skew ${skew.label} on ${skew.host.code}, backed by ${skew.evidence.join(", ")}`;
  return otherHosts.length === 0
    ? base
    : `${base}. Also linked to ${otherHosts.join(", ")}, whose Clock Skew is not applied`;
}

export const GAP_MINUTES = 120;

/** Parses "+3m12s", "-1h", "90s" into seconds; null if it is not an offset. */
export function parseOffset(text: string): number | null {
  const m = /^([+-])?\s*(?:(\d+)h)?\s*(?:(\d+)m)?\s*(?:(\d+)s)?$/i.exec(text.trim());
  if (!m || !(m[2] || m[3] || m[4])) return null;
  const seconds = Number(m[2] ?? 0) * 3600 + Number(m[3] ?? 0) * 60 + Number(m[4] ?? 0);
  return m[1] === "-" ? -seconds : seconds;
}

export function digest(sha: string): string {
  return `sha256 ${sha.slice(0, 6)}…${sha.slice(-4)}`;
}
