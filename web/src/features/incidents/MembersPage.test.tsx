import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, type Handler, incident, member, renderAt, reply } from "../../test/harness";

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

function serve(role: Schemas["Role"], extra: Record<string, Handler> = {}) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/members": () => MEMBERS,
    "GET /incidents/INC-0031/audit": () => AUDIT,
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
      "Incidents/INC-0031/Members",
    );
    expect(screen.getByText("last change 2026-11-30 09:12 UTC by j.okafor")).toBeVisible();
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
