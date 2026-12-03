import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { render } from "@testing-library/react";
import { createMemoryRouter, RouterProvider } from "react-router";
import { vi } from "vitest";
import { buildRoutes } from "../app/App";
import type { Schemas } from "../app/http";
import { type Me, SessionProvider } from "../app/session";

export class Reply {
  constructor(
    readonly status: number,
    readonly body?: unknown,
  ) {}
}

/** Element `i` of `items`, failing the test when it is missing. */
export function nth<T>(items: ArrayLike<T> | null | undefined, i: number): T {
  const item = items?.[i];
  if (item === undefined) throw new Error(`no item at index ${i}`);
  return item;
}

/** The nearest ancestor of `el` matching `selector`, failing the test when there is none. */
export function closestOf(el: Element, selector: string): HTMLElement {
  const found = el.closest<HTMLElement>(selector);
  if (!found) throw new Error(`no ancestor matching ${selector}`);
  return found;
}

/** A non-200 response, e.g. `reply(404, { detail: "Incident not found" })`. */
export const reply = (status: number, body?: unknown) => new Reply(status, body);

export type Handler = (request: { body: unknown; url: URL }) => unknown;

export interface FakeApi {
  calls: { method: string; path: string; body: unknown }[];
}

function parseBody(body: BodyInit | null | undefined): unknown {
  if (body instanceof FormData) return Object.fromEntries(body.entries());
  return body ? JSON.parse(String(body)) : undefined;
}

/** Stubs fetch with a fake API keyed by "METHOD /path" (path without /api, no query). */
export function fakeApi(handlers: Record<string, Handler>): FakeApi {
  const api: FakeApi = { calls: [] };
  vi.stubGlobal("fetch", async (input: string, init: RequestInit = {}) => {
    const url = new URL(input, "http://localhost");
    const method = init.method ?? "GET";
    const path = url.pathname.replace(/^\/api/, "");
    const body = parseBody(init.body);
    api.calls.push({ method, path, body });
    const handler = handlers[`${method} ${path}`];
    if (!handler) throw new Error(`Unexpected request ${method} ${path}`);
    const result = handler({ body, url });
    const { status, body: payload } = result instanceof Reply ? result : new Reply(200, result);
    if (payload instanceof Blob) return new Response(await payload.text(), { status });
    return new Response(payload === undefined ? null : JSON.stringify(payload), {
      status,
      headers: { "Content-Type": "application/json" },
    });
  });
  return api;
}

export const ME: Me = {
  username: "j.okafor",
  display_name: "j.okafor",
  kind: "human",
  is_admin: false,
};

export function renderAt(path: string, options: { me?: Me } = {}) {
  const router = createMemoryRouter(buildRoutes(), { initialEntries: [path] });
  const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
  render(
    <QueryClientProvider client={queryClient}>
      <SessionProvider me={options.me ?? ME} token={() => "t"} signOut={() => {}}>
        <RouterProvider router={router} />
      </SessionProvider>
    </QueryClientProvider>,
  );
  return router;
}

export function incident(overrides: Partial<Schemas["IncidentOut"]> = {}): Schemas["IncidentOut"] {
  return {
    code: "INC-0031",
    title: "Finance file-server intrusion",
    summary: "",
    status: "contained",
    your_role: "lead",
    created_at: "2026-11-28T09:20:00Z",
    last_activity_at: "2026-12-02T23:41:00Z",
    counts: { members: 4 },
    ...overrides,
  };
}

export function member(overrides: Partial<Schemas["MemberOut"]> = {}): Schemas["MemberOut"] {
  const username = overrides.username ?? "m.arden";
  return {
    username,
    display_name: username,
    role: "analyst",
    added_by: "j.okafor",
    added_at: "2026-11-28T09:24:00Z",
    restricted_evidence: [],
    ...overrides,
  };
}

export function evidence(overrides: Partial<Schemas["EvidenceOut"]> = {}): Schemas["EvidenceOut"] {
  return {
    code: "EV-014",
    title: "fw-edge-02 VPN authentication log",
    type: "log_extract",
    description: "",
    filename: "vpn-auth.log",
    sha256: "9f3c4b1d0e5a77c2b4d81f3662ac09e5d3187b4f5c2096aa3e4d1b8f5a07e21a",
    size_bytes: 2_517_304,
    storage: "stored",
    external_location: null,
    source_system: "fw-edge-02 syslog export",
    collection_method: "Exported from the appliance console",
    collected_at: "2026-11-29T01:12:00Z",
    collected_by: "j.okafor",
    saved_by: "j.okafor",
    saved_at: "2026-11-29T01:13:00Z",
    supersedes: null,
    superseded_by: [],
    redacted_from: null,
    redacted_copies: [],
    custody_entries: 1,
    cited_by: 0,
    view: "full",
    restricted: false,
    named_members: [],
    ...overrides,
  };
}

export function restrictedEvidence(
  overrides: Partial<Schemas["RestrictedEvidenceOut"]> = {},
): Schemas["RestrictedEvidenceOut"] {
  return {
    view: "restricted",
    code: "EV-027",
    sha256: "5b8e21f4c07a93d61e4b7a02d88f3c15a6290e7b43d1c5f892ab06e37fc90d4e",
    size_bytes: 1_153_024,
    collected_at: "2026-11-30T14:30:00Z",
    collected_by: "j.okafor",
    supersedes: null,
    superseded_by: [],
    redacted_from: null,
    redacted_copies: [],
    custody_entries: 4,
    cited_by: 0,
    leads: ["j.okafor"],
    named_members: [],
    ...overrides,
  };
}

export function observation(
  overrides: Partial<Schemas["ObservationOut"]> = {},
): Schemas["ObservationOut"] {
  return {
    code: "HO-003",
    kind: "host",
    name: "fs-fin-01",
    attributes: { name: "fs-fin-01", os: "Windows Server 2019", host_type: "virtual" },
    created_by: "m.arden",
    created_at: "2026-11-28T02:40:00Z",
    updated_at: "2026-12-02T17:08:00Z",
    relationships: 0,
    source_import: null,
    ...overrides,
  };
}

export function relationship(
  overrides: Partial<Schemas["RelationshipOut"]> = {},
): Schemas["RelationshipOut"] {
  return {
    code: "RL-034",
    type: "assigned-to",
    source: { code: "IP-014", kind: "ip_address", name: "10.20.4.11" },
    target: { code: "HO-003", kind: "host", name: "fs-fin-01" },
    start_time: "2026-11-01T00:00:00Z",
    stop_time: null,
    confidence: 85,
    confidence_label: "high",
    description: "",
    created_by: "m.arden",
    author_kind: "human",
    review_state: "accepted",
    created_at: "2026-11-28T02:45:00Z",
    citations: [],
    ...overrides,
  };
}

export function skewOut(overrides: Partial<Schemas["SkewOut"]> = {}): Schemas["SkewOut"] {
  return {
    host: { code: "HO-003", kind: "host", name: "fs-fin-01" },
    offset_seconds: 192,
    label: "+3m12s",
    note: "",
    evidence: ["EV-031"],
    recorded_by: "m.arden",
    recorded_at: "2026-11-29T10:00:00Z",
    ...overrides,
  };
}

export function eventOut(overrides: Partial<Schemas["EventOut"]> = {}): Schemas["EventOut"] {
  return {
    code: "EVT-106",
    kind: "authentication",
    description: "svc_backup authenticates to fs-fin-01 over SMB (logon type 3)",
    time: "2026-11-28T02:29:00Z",
    end_time: null,
    precision: "second",
    original_timestamp: "2026-11-28 02:25:48",
    source_zone: "UTC",
    recorded_time: "2026-11-28T02:25:48Z",
    recorded_at: "2026-11-29T10:00:00Z",
    author: "j.okafor",
    review_state: "accepted",
    import_code: null,
    hosts: [{ code: "HO-003", kind: "host", name: "fs-fin-01" }],
    user_accounts: [],
    observations: [{ code: "HO-003", kind: "host", name: "fs-fin-01" }],
    threat_actors: [],
    attack_patterns: [],
    citation_count: 1,
    uncited: false,
    system: false,
    skew: skewOut(),
    other_skew_hosts: [],
    ...overrides,
  };
}

export function finding(
  overrides: Partial<Schemas["FindingDetail"]> = {},
): Schemas["FindingDetail"] {
  return {
    code: "FD-007",
    statement: "Initial access was via the VPN account svc_backup after a password spray",
    narrative: "",
    confidence: 85,
    confidence_label: "high",
    state: "supported",
    supported: true,
    problems: [],
    why: null,
    created_by: "j.okafor",
    author_kind: "human",
    review_state: "accepted",
    updated_at: "2026-12-02T23:41:00Z",
    citations: [],
    cited_by: [],
    history: [],
    support: {
      state: "supported",
      supported: true,
      refuted: false,
      counted_links: 0,
      problems: [],
      refuted_by: [],
      tree: {
        code: overrides.code ?? "FD-007",
        kind: "finding",
        label: "",
        counted: true,
        end: null,
        children: [],
      },
    },
    ...overrides,
  };
}
