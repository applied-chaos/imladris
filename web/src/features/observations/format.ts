import type { Schemas } from "../../app/http";

export type Kind = Schemas["Kind"];
export type RelationshipType = Schemas["RelationshipTypeOut"];
export type ConfidenceLabel = Schemas["Confidence"];

export const KINDS: { kind: Kind; label: string; prefix: string }[] = [
  { kind: "host", label: "Host", prefix: "HO" },
  { kind: "ip_address", label: "IP Address", prefix: "IP" },
  { kind: "domain_name", label: "Domain Name", prefix: "DN" },
  { kind: "network", label: "Network", prefix: "NW" },
  { kind: "service", label: "Service", prefix: "SV" },
  { kind: "file", label: "File", prefix: "FI" },
  { kind: "user_account", label: "User Account", prefix: "UA" },
  { kind: "identity", label: "Identity", prefix: "ID" },
  { kind: "threat_actor", label: "Threat Actor", prefix: "TA" },
  { kind: "exposure", label: "Exposure", prefix: "EX" },
];

export const kindLabel = (kind: Kind) => KINDS.find((k) => k.kind === kind)?.label ?? kind;

/** STIX 2.1 scale midpoints stored when an Analyst picks a label. */
export const CONFIDENCE_VALUE: Record<ConfidenceLabel, number> = {
  none: 0,
  low: 15,
  med: 50,
  high: 85,
};
export const CONFIDENCE_LABELS: ConfidenceLabel[] = ["none", "low", "med", "high"];

export function typeAllows(type: RelationshipType, source: Kind, target: Kind): boolean {
  return type.pairs === null || type.pairs.some(([s, t]) => s === source && t === target);
}

/** Which way a Relationship of this type must point between the two kinds, if it can at all. */
export function orientation(
  type: RelationshipType,
  record: Kind,
  other: Kind,
): "outgoing" | "incoming" | null {
  if (typeAllows(type, record, other)) return "outgoing";
  if (typeAllows(type, other, record)) return "incoming";
  return null;
}

export function timeRange(start: string | null, stop: string | null): string {
  const short = (iso: string) => iso.slice(0, 16).replace("T", " ");
  if (!start && !stop) return "any time";
  if (!start) return `until ${short(stop as string)}`;
  if (!stop) return `${short(start)} → now`;
  const [d1, t1] = short(start).split(" ");
  const [d2, t2] = short(stop).split(" ");
  return d1 === d2 ? `${d1} ${t1} → ${t2}` : `${d1} ${t1} → ${d2} ${t2}`;
}

export interface Neighbour {
  code: string;
  kind: Kind;
  name: string;
  type: string;
  direction: "outgoing" | "incoming";
  proposed: boolean;
}

export function neighbours(detail: Schemas["ObservationDetail"]): Neighbour[] {
  return [
    ...detail.outgoing.map((r) => ({
      ...r.target,
      type: r.type,
      direction: "outgoing" as const,
      proposed: r.review_state === "proposed",
    })),
    ...detail.incoming.map((r) => ({
      ...r.source,
      type: r.type,
      direction: "incoming" as const,
      proposed: r.review_state === "proposed",
    })),
  ];
}

export const THREAT_ACTOR_TYPES = [
  "activist",
  "competitor",
  "crime-syndicate",
  "criminal",
  "hacker",
  "insider-accidental",
  "insider-disgruntled",
  "nation-state",
  "sensationalist",
  "spy",
  "terrorist",
  "unknown",
];
export const IDENTITY_CLASSES = [
  "individual",
  "group",
  "system",
  "organization",
  "class",
  "unspecified",
];
export const EXPOSURE_STATUSES = ["suspected", "confirmed", "exploited", "remediated"] as const;

export function attributeRows(
  kind: Kind,
  a: Record<string, string | number | string[] | null>,
): [string, string][] {
  const table: Record<Kind, [string, string | number | string[] | null | undefined][]> = {
    host: [
      ["Name", a.name],
      ["Operating system", a.os],
      ["Host type", a.host_type],
      ["First seen", a.first_seen],
      ["Last seen", a.last_seen],
    ],
    ip_address: [["Address", a.address]],
    domain_name: [["Name", a.name]],
    network: [["CIDR", a.cidr]],
    service: [
      ["Protocol", a.protocol],
      ["Port", a.port],
      ["Product", a.product],
      ["Version", a.version],
      ["Host", a.host],
    ],
    file: [
      ["Name", a.name],
      ["Path", a.path],
      ["sha256", a.sha256],
      ["sha1", a.sha1],
      ["md5", a.md5],
      ["Size (bytes)", a.size_bytes],
      ["Host", a.host],
    ],
    user_account: [
      ["Account type", a.account_type],
      ["Login", a.login],
    ],
    identity: [
      ["Name", a.name],
      ["Identity class", a.identity_class],
    ],
    threat_actor: [
      ["Name", a.name],
      ["Threat actor types", a.threat_actor_types],
    ],
    exposure: [
      ["Affected", a.target],
      ["Vulnerability", a.vulnerability],
      ["Described weakness", a.weakness],
      ["Status", a.status],
      ["Confidence", a.confidence],
    ],
  };
  return table[kind].flatMap(([k, v]) =>
    v === null || v === undefined || v === "" || (Array.isArray(v) && v.length === 0)
      ? []
      : [[k, Array.isArray(v) ? v.join(", ") : String(v)]],
  );
}
