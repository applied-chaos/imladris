import type { Schemas } from "../../app/http";

export type ReviewState = Schemas["ReviewState"];
export type EventKind = Schemas["EventKind"];
export type TimelineFilter = Schemas["TimelineFilter"];
export type CitationsFilter = TimelineFilter["citations"];

export const DEFAULT_COLUMNS = [
  "time",
  "precision",
  "event",
  "description",
  "host",
  "citations",
  "review_state",
];

export const EVENT_KINDS: { value: EventKind; label: string }[] = [
  { value: "authentication", label: "Authentication" },
  { value: "execution", label: "Execution" },
  { value: "network", label: "Network" },
  { value: "file", label: "File" },
  { value: "other", label: "Other" },
];

/** Time bounds are kept as typed ("2026-11-27 22:00", UTC) and converted at the API boundary. */
export interface Filters {
  review: ReviewState[];
  hosts: string[];
  accounts: string[];
  from: string;
  to: string;
  kind: EventKind | "";
  text: string;
  threatActor: string;
  attackPattern: string;
  author: string;
  citations: CitationsFilter;
}

export const NO_FILTERS: Filters = {
  review: [],
  hosts: [],
  accounts: [],
  from: "",
  to: "",
  kind: "",
  text: "",
  threatActor: "",
  attackPattern: "",
  author: "",
  citations: "all",
};

const REVIEW_STATES: ReviewState[] = ["proposed", "accepted", "rejected"];
const CITATION_VALUES: CitationsFilter[] = ["all", "cites", "without"];

export function parseUtc(value: string): string | null {
  const m = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(?::(\d{2}))?Z?$/.exec(value.trim());
  return m ? `${m[1]}T${m[2]}:${m[3] ?? "00"}Z` : null;
}

function typedUtc(iso: string | null | undefined): string {
  return iso ? iso.slice(0, 16).replace("T", " ") : "";
}

export function filtersFromParams(p: URLSearchParams): Filters {
  const kind = p.get("kind");
  const citations = p.get("cit");
  return {
    review: p
      .getAll("rs")
      .filter((s): s is ReviewState => REVIEW_STATES.includes(s as ReviewState)),
    hosts: p.getAll("host"),
    accounts: p.getAll("ua"),
    from: p.get("from") ?? "",
    to: p.get("to") ?? "",
    kind: EVENT_KINDS.some((k) => k.value === kind) ? (kind as EventKind) : "",
    text: p.get("text") ?? "",
    threatActor: p.get("ta") ?? "",
    attackPattern: p.get("ap") ?? "",
    author: p.get("author") ?? "",
    citations: CITATION_VALUES.includes(citations as CitationsFilter)
      ? (citations as CitationsFilter)
      : "all",
  };
}

export function columnsFromParams(p: URLSearchParams): string[] | null {
  const cols = p.get("cols");
  return cols ? cols.split(",").filter(Boolean) : null;
}

export function toParams(filters: Filters, columns: string[] | null): URLSearchParams {
  const p = new URLSearchParams();
  for (const s of filters.review) p.append("rs", s);
  for (const h of filters.hosts) p.append("host", h);
  for (const a of filters.accounts) p.append("ua", a);
  if (filters.from) p.set("from", filters.from);
  if (filters.to) p.set("to", filters.to);
  if (filters.kind) p.set("kind", filters.kind);
  if (filters.text) p.set("text", filters.text);
  if (filters.threatActor) p.set("ta", filters.threatActor);
  if (filters.attackPattern) p.set("ap", filters.attackPattern);
  if (filters.author) p.set("author", filters.author);
  if (filters.citations !== "all") p.set("cit", filters.citations);
  if (columns) p.set("cols", columns.join(","));
  return p;
}

/** The API's filter body, used for saved filters and exports. */
export function toFilterBody(f: Filters): TimelineFilter {
  return {
    review_state: f.review,
    host: f.hosts,
    user_account: f.accounts,
    time_from: parseUtc(f.from),
    time_to: parseUtc(f.to),
    kind: f.kind || null,
    text: f.text,
    threat_actor: f.threatActor,
    attack_pattern: f.attackPattern,
    author: f.author,
    citations: f.citations,
  };
}

export function filtersFromBody(b: TimelineFilter): Filters {
  return {
    review: b.review_state ?? [],
    hosts: b.host ?? [],
    accounts: b.user_account ?? [],
    from: typedUtc(b.time_from),
    to: typedUtc(b.time_to),
    kind: b.kind ?? "",
    text: b.text,
    threatActor: b.threat_actor,
    attackPattern: b.attack_pattern,
    author: b.author,
    citations: b.citations,
  };
}

export function toQuery(f: Filters, columns: string[]): URLSearchParams {
  const p = new URLSearchParams();
  for (const s of f.review) p.append("review_state", s);
  for (const h of f.hosts) p.append("host", h);
  for (const a of f.accounts) p.append("user_account", a);
  const from = parseUtc(f.from);
  const to = parseUtc(f.to);
  if (from) p.set("from", from);
  if (to) p.set("to", to);
  if (f.kind) p.set("kind", f.kind);
  if (f.text) p.set("text", f.text);
  if (f.threatActor) p.set("threat_actor", f.threatActor);
  if (f.attackPattern) p.set("attack_pattern", f.attackPattern);
  if (f.author) p.set("author", f.author);
  if (f.citations !== "all") p.set("citations", f.citations);
  for (const c of columns) p.append("columns", c);
  return p;
}

export function sameFilters(a: Filters, b: Filters): boolean {
  return JSON.stringify(toFilterBody(a)) === JSON.stringify(toFilterBody(b));
}

export interface Chip {
  id: string;
  name: string;
  value: string;
  remove: (f: Filters) => Filters;
}

const CITATION_LABEL: Record<CitationsFilter, string> = {
  all: "All",
  cites: "Cites Evidence",
  without: "Without Evidence",
};

/** One chip per active filter value; `label` resolves Observation codes to "HO-003 fs-fin-01". */
export function activeChips(f: Filters, label: (code: string) => string): Chip[] {
  const chips: Chip[] = [];
  for (const s of f.review)
    chips.push({
      id: `rs-${s}`,
      name: "Review State",
      value: s,
      remove: (x) => ({ ...x, review: x.review.filter((r) => r !== s) }),
    });
  for (const h of f.hosts)
    chips.push({
      id: `host-${h}`,
      name: "Host",
      value: label(h),
      remove: (x) => ({ ...x, hosts: x.hosts.filter((c) => c !== h) }),
    });
  for (const a of f.accounts)
    chips.push({
      id: `ua-${a}`,
      name: "User Account",
      value: label(a),
      remove: (x) => ({ ...x, accounts: x.accounts.filter((c) => c !== a) }),
    });
  if (f.from || f.to) {
    const value =
      f.from && f.to
        ? `${f.from} to ${f.to} UTC`
        : f.from
          ? `from ${f.from} UTC`
          : `until ${f.to} UTC`;
    chips.push({ id: "time", name: "Time", value, remove: (x) => ({ ...x, from: "", to: "" }) });
  }
  if (f.kind)
    chips.push({
      id: "kind",
      name: "Event kind",
      value: EVENT_KINDS.find((k) => k.value === f.kind)?.label ?? f.kind,
      remove: (x) => ({ ...x, kind: "" }),
    });
  if (f.text)
    chips.push({ id: "text", name: "Text", value: f.text, remove: (x) => ({ ...x, text: "" }) });
  if (f.threatActor)
    chips.push({
      id: "ta",
      name: "Threat Actor",
      value: f.threatActor,
      remove: (x) => ({ ...x, threatActor: "" }),
    });
  if (f.author)
    chips.push({
      id: "author",
      name: "Author",
      value: f.author,
      remove: (x) => ({ ...x, author: "" }),
    });
  if (f.attackPattern)
    chips.push({
      id: "ap",
      name: "Attack Pattern",
      value: f.attackPattern,
      remove: (x) => ({ ...x, attackPattern: "" }),
    });
  if (f.citations !== "all")
    chips.push({
      id: "cit",
      name: "Citations",
      value: CITATION_LABEL[f.citations],
      remove: (x) => ({ ...x, citations: "all" }),
    });
  return chips;
}

/** Moves `key` within the visible columns; Time stays first. */
export function moveColumn(columns: string[], key: string, by: -1 | 1): string[] {
  const from = columns.indexOf(key);
  const to = from + by;
  if (key === "time" || from < 0 || to < 1 || to >= columns.length) return columns;
  const next = [...columns];
  next.splice(from, 1);
  next.splice(to, 0, key);
  return next;
}

/**
 * The order the Columns popover lists every column: the visible ones in their chosen order, each
 * hidden one kept just after the column that precedes it in the standard order.
 */
export function popoverOrder(standard: string[], visible: string[]): string[] {
  const order = [...visible];
  standard.forEach((key, i) => {
    if (order.includes(key)) return;
    const before = standard
      .slice(0, i)
      .reverse()
      .find((k) => order.includes(k));
    order.splice(before ? order.indexOf(before) + 1 : 0, 0, key);
  });
  return order;
}
