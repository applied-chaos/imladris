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

/** A non-200 response, e.g. `reply(404, { detail: "Incident not found" })`. */
export const reply = (status: number, body?: unknown) => new Reply(status, body);

export type Handler = (request: { body: unknown; url: URL }) => unknown;

export interface FakeApi {
  calls: { method: string; path: string; body: unknown }[];
}

/** Stubs fetch with a fake API keyed by "METHOD /path" (path without /api, no query). */
export function fakeApi(handlers: Record<string, Handler>): FakeApi {
  const api: FakeApi = { calls: [] };
  vi.stubGlobal("fetch", async (input: string, init: RequestInit = {}) => {
    const url = new URL(input, "http://localhost");
    const method = init.method ?? "GET";
    const path = url.pathname.replace(/^\/api/, "");
    const body: unknown = init.body ? JSON.parse(String(init.body)) : undefined;
    api.calls.push({ method, path, body });
    const handler = handlers[`${method} ${path}`];
    if (!handler) throw new Error(`Unexpected request ${method} ${path}`);
    const result = handler({ body, url });
    const { status, body: payload } = result instanceof Reply ? result : new Reply(200, result);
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
    ...overrides,
  };
}
