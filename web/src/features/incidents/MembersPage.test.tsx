import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import {
  closestOf,
  fakeApi,
  type Handler,
  incident,
  member,
  renderAt,
  reply,
} from "../../test/harness";

const MEMBERS = [
  member({
    username: "j.okafor",
    role: "lead",
    added_by: "j.okafor",
    added_at: "2026-11-28T09:20:00Z",
  }),
  member({ username: "m.arden" }),
  member({ username: "r.lindqvist", display_name: "Rut Lindqvist", role: "viewer" }),
];

const AUDIT: Schemas["AuditEntryOut"][] = [
  {
    occurred_at: "2026-11-30T09:12:00Z",
    author: "j.okafor",
    entity_type: "membership",
    action: "update",
    before: null,
    after: null,
  },
];

type Token = Schemas["TokenOut"];

const DAY = 86_400_000;
const inDays = (n: number) => new Date(Date.now() + n * DAY).toISOString();

function token(overrides: Partial<Token> = {}): Token {
  return {
    id: "5c0f6b2e-9d0a-4c52-8f0e-1a2b3c4d5e6f",
    agent: "agent:triage-bot",
    issued_by: "m.arden",
    issued_at: "2026-11-28T10:00:00Z",
    scopes: ["read", "propose"],
    expires_at: inDays(40),
    expired: false,
    last_used_at: "2026-12-02T22:58:00Z",
    incidents: ["INC-0031"],
    ...overrides,
  };
}

function serve(role: Schemas["Role"], extra: Record<string, Handler> = {}) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/members": () => MEMBERS,
    "GET /incidents/INC-0031/audit": () => AUDIT,
    "GET /incidents/INC-0031/agent-tokens": () => [],
    "GET /principals": () => [],
    ...extra,
  });
}

function memberRow(username: string) {
  const row = screen
    .getAllByRole("row")
    .find((r) => r.querySelector("td")?.textContent?.startsWith(username));
  if (!row) throw new Error(`No row for ${username}`);
  return row;
}

describe("SCR-INC-MEMBERS membership", () => {
  it("shows members with role, who added them and when", async () => {
    serve("lead");
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByRole("heading", { name: "Members", level: 2 })).toBeVisible();
    await screen.findByText("m.arden");
    const lead = within(memberRow("j.okafor"));
    expect(lead.getByText("(you)")).toBeVisible();
    expect(lead.getByText("(opened Incident)")).toBeVisible();
    expect(lead.getByText("2026-11-28 09:20 UTC")).toBeVisible();
    expect(within(memberRow("r.lindqvist")).getByText("Rut Lindqvist")).toBeVisible();
    expect(screen.getByText("3 Members")).toBeVisible();
    expect(screen.getByRole("navigation", { name: "Breadcrumb" })).toHaveTextContent(
      "INC-0031/Members",
    );
    expect(screen.getByText("last change 2026-11-30 09:12 UTC by j.okafor")).toBeVisible();
  });

  it("shows which Restricted Evidence names each member, with the footnote and Incident Status button", async () => {
    serve("lead", {
      "GET /incidents/INC-0031/members": () => [
        member({ username: "j.okafor", role: "lead", restricted_evidence: ["EV-027"] }),
        member({ username: "m.arden" }),
      ],
    });
    renderAt("/incidents/INC-0031/members");

    await screen.findByText("m.arden");
    expect(screen.getByRole("columnheader", { name: "Restricted Evidence access" })).toBeVisible();
    expect(within(memberRow("j.okafor")).getByText("EV-027")).toBeVisible();
    expect(within(memberRow("j.okafor")).getByText(/named/)).toBeVisible();
    expect(within(memberRow("m.arden")).getByText("none")).toBeVisible();
    expect(
      screen.getByText(/Restricted Evidence is visible only to the members named on it/),
    ).toBeVisible();
    const head = closestOf(screen.getByRole("heading", { name: "Members and Agents" }), ".head");
    expect(within(head).getByRole("link", { name: "Incident Status" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/status",
    );
  });

  it("warns a Lead that the only Lead cannot be removed or demoted", async () => {
    serve("lead");
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("m.arden");

    expect(screen.getByText("Only one Lead.")).toBeVisible();
    const lead = within(memberRow("j.okafor"));
    expect(lead.getByRole("combobox", { name: "Role of j.okafor" })).toBeDisabled();
    expect(lead.getByRole("button", { name: "Remove" })).toBeDisabled();
    expect(lead.getByText("Last Lead. Make another member Lead first.")).toBeVisible();
  });

  it("lets a Lead change a member's role", async () => {
    const api = serve("lead", {
      "PATCH /incidents/INC-0031/members/m.arden": () => MEMBERS,
    });
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("m.arden");

    await userEvent.selectOptions(
      screen.getByRole("combobox", { name: "Role of m.arden" }),
      "Lead",
    );

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "PATCH",
        path: "/incidents/INC-0031/members/m.arden",
        body: { role: "lead" },
      }),
    );
  });

  it("lets a Lead remove a member", async () => {
    const api = serve("lead", {
      "DELETE /incidents/INC-0031/members/m.arden": () => reply(204),
    });
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("m.arden");

    await userEvent.click(within(memberRow("m.arden")).getByRole("button", { name: "Remove" }));

    await waitFor(() =>
      expect(api.calls.map((c) => `${c.method} ${c.path}`)).toContain(
        "DELETE /incidents/INC-0031/members/m.arden",
      ),
    );
  });

  it("lets a Lead add a member with a role", async () => {
    const api = serve("lead", {
      "POST /incidents/INC-0031/members": () => reply(201, MEMBERS),
    });
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("m.arden");

    await userEvent.type(screen.getByLabelText("Member"), "s.patel");
    await userEvent.selectOptions(screen.getByLabelText("Role"), "Viewer");
    await userEvent.click(screen.getByRole("button", { name: "Add member" }));

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/incidents/INC-0031/members",
        body: { username: "s.patel", role: "viewer" },
      }),
    );
  });

  it("shows why an addition was refused", async () => {
    serve("lead", {
      "POST /incidents/INC-0031/members": () =>
        reply(409, { detail: "m.arden is already a member" }),
    });
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("m.arden");

    await userEvent.type(screen.getByLabelText("Member"), "m.arden");
    await userEvent.click(screen.getByRole("button", { name: "Add member" }));

    expect(await screen.findByText("m.arden is already a member")).toBeVisible();
  });

  it("shows Analysts and Viewers the members without controls", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("m.arden");

    expect(within(memberRow("m.arden")).getByText("Analyst")).toBeVisible();
    expect(screen.queryByRole("button", { name: "Remove" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Add member" })).toBeNull();
    expect(screen.queryByText("Only one Lead.")).toBeNull();
    expect(screen.getByText("Analyst", { selector: ".who .muted" })).toBeVisible();
  });

  it("says an Incident is not found to non-members", async () => {
    fakeApi({
      "GET /incidents/INC-0031": () => reply(404, { detail: "Incident not found" }),
      "GET /incidents/INC-0031/members": () => reply(404, { detail: "Incident not found" }),
      "GET /incidents/INC-0031/audit": () => reply(404, { detail: "Incident not found" }),
    });
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByText("Incident not found")).toBeVisible();
  });
});

describe("SCR-INC-MEMBERS Agents and tokens", () => {
  const TOKENS = [
    token(),
    token({
      id: "7d1e0000-0000-4000-8000-000000000002",
      agent: "agent:edr-import",
      issued_by: "s.patel",
      issued_at: "2026-11-30T08:00:00Z",
      scopes: ["read", "import"],
      expires_at: inDays(2.5),
      last_used_at: null,
    }),
  ];

  function agentRow(name: string) {
    const row = screen
      .getAllByRole("row")
      .find((r) => r.querySelector("td")?.textContent?.includes(name));
    if (!row) throw new Error(`No row for ${name}`);
    return row;
  }

  it("lists Agents with issuer, scopes, last use and expiry, warning when near expiry", async () => {
    serve("lead", { "GET /incidents/INC-0031/agent-tokens": () => TOKENS });
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByRole("heading", { name: "Agents", level: 2 })).toBeVisible();
    const triage = within(await waitFor(() => agentRow("agent:triage-bot")));
    expect(triage.getByText("m.arden")).toBeVisible();
    expect(triage.getByText("2026-11-28")).toBeVisible();
    expect(triage.getByText("propose")).toBeVisible();
    expect(triage.getByText("2026-12-02 22:58 UTC")).toBeVisible();
    expect(triage.queryByText(/^Expires in/)).toBeNull();
    const edr = within(agentRow("agent:edr-import"));
    expect(edr.getByText("never")).toBeVisible();
    expect(edr.getByText("Expires in 2 days")).toBeVisible();
    expect(screen.getByText("3 members · 2 Agents")).toBeVisible();
  });

  it("marks an expired token", async () => {
    serve("lead", {
      "GET /incidents/INC-0031/agent-tokens": () => [token({ expired: true })],
    });
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByText("Expired")).toBeVisible();
  });

  it("lets a Lead revoke a token", async () => {
    const api = serve("lead", {
      "GET /incidents/INC-0031/agent-tokens": () => TOKENS,
      "DELETE /incidents/INC-0031/agent-tokens/5c0f6b2e-9d0a-4c52-8f0e-1a2b3c4d5e6f": () =>
        reply(204),
    });
    renderAt("/incidents/INC-0031/members");
    await screen.findByText("agent:triage-bot");

    await userEvent.click(
      within(agentRow("agent:triage-bot")).getByRole("button", { name: "Revoke token" }),
    );

    await waitFor(() =>
      expect(
        api.calls.some(
          (c) => c.method === "DELETE" && c.path.endsWith("/5c0f6b2e-9d0a-4c52-8f0e-1a2b3c4d5e6f"),
        ),
      ).toBe(true),
    );
  });

  it("issues a token with a 90 day default and shows it once", async () => {
    let issued: unknown;
    serve("lead", {
      "POST /incidents/INC-0031/agent-tokens": ({ body }) => {
        issued = body;
        return reply(201, { ...token({ agent: "agent:new-bot" }), token: "imt_secretvalue" });
      },
    });
    renderAt("/incidents/INC-0031/members");
    const expires = await screen.findByLabelText("Expires (UTC)");
    const want = new Date(Date.now() + 90 * DAY).toISOString().slice(0, 10);
    expect(expires).toHaveValue(`${want} 00:00 UTC`);
    expect(screen.getByText("Required. Maximum 90 days. Revoke any time.")).toBeVisible();

    await userEvent.type(screen.getByLabelText("Agent"), "agent:new-bot");
    await userEvent.click(screen.getByRole("button", { name: "Issue token" }));

    expect(await screen.findByText("imt_secretvalue")).toBeVisible();
    expect(screen.getByText(/cannot be shown again/)).toBeVisible();
    expect(issued).toEqual({ agent: "agent:new-bot", expires_at: `${want}T00:00:00.000Z` });
  });

  it("shows the API error when issuing fails and rejects a malformed date", async () => {
    serve("lead", {
      "POST /incidents/INC-0031/agent-tokens": () =>
        reply(422, { detail: "Tokens last at most 90 days" }),
    });
    renderAt("/incidents/INC-0031/members");
    await userEvent.type(await screen.findByLabelText("Agent"), "agent:x");
    await userEvent.click(screen.getByRole("button", { name: "Issue token" }));
    expect(await screen.findByText("Tokens last at most 90 days")).toBeVisible();

    await userEvent.clear(screen.getByLabelText("Expires (UTC)"));
    await userEvent.type(screen.getByLabelText("Expires (UTC)"), "soon");
    await userEvent.click(screen.getByRole("button", { name: "Issue token" }));
    expect(await screen.findByText(/Use a date like/)).toBeVisible();
  });

  it("shows the Agents section with an empty state when no tokens exist", async () => {
    serve("analyst", { "GET /incidents/INC-0031/agent-tokens": () => [] });
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByRole("heading", { name: "Agents", level: 2 })).toBeVisible();
    expect(screen.getByText("No Agent has a token for this Incident.")).toBeVisible();
  });

  it("hides token controls from non-Leads but still lists Agents", async () => {
    serve("analyst", { "GET /incidents/INC-0031/agent-tokens": () => TOKENS });
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByText("agent:triage-bot")).toBeVisible();
    expect(screen.queryByRole("button", { name: "Revoke token" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Issue token" })).toBeNull();
  });
});
