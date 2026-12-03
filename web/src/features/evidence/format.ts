import { sha256 } from "@noble/hashes/sha2.js";
import { bytesToHex } from "@noble/hashes/utils.js";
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

/** Bytes hashed per step, so progress moves and a large file never sits in memory whole. */
const HASH_CHUNK = 4 * 1024 * 1024;

export type HashOptions = {
  onProgress?: (hashed: number, total: number) => void;
  signal?: AbortSignal;
};

/** Hex SHA-256 of a file, computed in the browser one chunk at a time. */
export async function sha256Hex(file: Blob, options: HashOptions = {}): Promise<string> {
  const hash = sha256.create();
  for (let offset = 0; offset < file.size; offset += HASH_CHUNK) {
    options.signal?.throwIfAborted();
    hash.update(new Uint8Array(await file.slice(offset, offset + HASH_CHUNK).arrayBuffer()));
    options.onProgress?.(Math.min(offset + HASH_CHUNK, file.size), file.size);
  }
  options.signal?.throwIfAborted();
  return bytesToHex(hash.digest());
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
