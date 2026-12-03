import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import { fakeApi, incident, renderAt, reply } from "../../test/harness";

const INCIDENTS = [
  incident({
    code: "INC-0032",
    title: "Suspicious OAuth consent grants",
    status: "open",
    your_role: "analyst",
    last_activity_at: "2026-12-03T08:47:00Z",
    counts: { members: 3 },
  }),
  incident(),
  incident({
    code: "INC-0030",
    title: "Payroll phishing wave",
    status: "closed",
    last_activity_at: "2026-11-20T17:32:00Z",
  }),
];

function rows() {
  const [, ...body] = screen.getAllByRole("row");
  return body.map((r) =>
    within(r)
      .getAllByRole("cell")
      .map((c) => c.textContent),
  );
}

describe("SCR-INC-LIST Incident list", () => {
  it("lists the Incidents you are a member of with status, role and activity", async () => {
    fakeApi({ "GET /incidents": () => INCIDENTS });
    renderAt("/");

    expect(await screen.findByRole("heading", { name: "Incidents", level: 1 })).toBeVisible();
    expect(await screen.findByText("INC-0032")).toBeVisible();
    expect(rows()).toEqual([
      [
        "INC-0032",
        "Suspicious OAuth consent grants",
        "open",
        "Analyst",
        "2026-12-03 08:47 UTC",
        "3",
      ],
      [
        "INC-0031",
        "Finance file-server intrusion",
        "contained",
        "Lead",
        "2026-12-02 23:41 UTC",
        "4",
      ],
      [
        "INC-0030",
        "Payroll phishing wave read-only",
        "closed",
        "Lead",
        "2026-11-20 17:32 UTC",
        "4",
      ],
    ]);
    expect(
      screen.getByText("Admins see no Incident unless added.", { exact: false }),
    ).toBeVisible();
  });

  it("filters by Incident Status with counts per status", async () => {
    fakeApi({ "GET /incidents": () => INCIDENTS });
    renderAt("/");
    await screen.findByText("INC-0032");

    const closed = screen.getByRole("button", { name: "closed 1" });
    expect(screen.getByRole("button", { name: "all 3" })).toHaveAttribute("aria-pressed", "true");
    await userEvent.click(closed);

    expect(closed).toHaveAttribute("aria-pressed", "true");
    expect(rows().map((r) => r[0])).toEqual(["INC-0030"]);
    expect(screen.getByText("1 of 3 Incidents shown.", { exact: false })).toBeVisible();
  });

  it("searches by code or title", async () => {
    fakeApi({ "GET /incidents": () => INCIDENTS });
    renderAt("/");
    await screen.findByText("INC-0032");

    await userEvent.type(screen.getByRole("searchbox", { name: "Search Incidents" }), "payroll");

    expect(rows().map((r) => r[0])).toEqual(["INC-0030"]);
  });

  it("sorts by a column when its header is chosen", async () => {
    fakeApi({ "GET /incidents": () => INCIDENTS });
    renderAt("/");
    await screen.findByText("INC-0032");

    await userEvent.click(screen.getByRole("button", { name: "Title" }));

    expect(rows().map((r) => r[0])).toEqual(["INC-0031", "INC-0030", "INC-0032"]);
    expect(screen.getByRole("columnheader", { name: /Title/ })).toHaveAttribute(
      "aria-sort",
      "ascending",
    );
  });

  it("shows an empty state when you are a member of no Incident", async () => {
    fakeApi({ "GET /incidents": () => [] });
    renderAt("/");

    expect(await screen.findByText("No Incidents yet")).toBeVisible();
  });

  it("links each Incident to its members", async () => {
    fakeApi({ "GET /incidents": () => INCIDENTS });
    renderAt("/");

    const link = await screen.findByRole("link", { name: "Finance file-server intrusion" });
    expect(link).toHaveAttribute("href", "/incidents/INC-0031");
  });
});

describe("SCR-INC-LIST New Incident form", () => {
  it("requires a title", async () => {
    const api = fakeApi({ "GET /incidents": () => [] });
    renderAt("/");
    await screen.findByText("No Incidents yet");

    await userEvent.click(screen.getByRole("button", { name: "Create Incident" }));

    expect(screen.getByLabelText("Title")).toHaveAttribute("aria-invalid", "true");
    expect(screen.getByText("Title is required")).toBeVisible();
    expect(screen.getByRole("contentinfo")).toHaveTextContent("0 Incidents · 1 error in form");
    expect(api.calls.filter((c) => c.method === "POST")).toEqual([]);
  });

  it("creates an Incident with initial members; you are added as Lead", async () => {
    const created = incident({
      code: "INC-0033",
      title: "Ransom note on file share",
      status: "open",
    });
    const api = fakeApi({
      "GET /incidents": () => [],
      "GET /principals": () => [],
      "POST /incidents": () => reply(201, created),
      "GET /incidents/INC-0033": () => created,
      "GET /incidents/INC-0033/members": () => [],
      "GET /incidents/INC-0033/audit": () => [],
    });
    const router = renderAt("/");
    await screen.findByText("No Incidents yet");

    expect(screen.getByRole("textbox", { name: "Member 1" })).toHaveValue("j.okafor");
    await userEvent.type(screen.getByLabelText("Title"), "Ransom note on file share");
    await userEvent.type(screen.getByLabelText("Summary"), "Reported by the service desk");
    await userEvent.type(screen.getByRole("combobox", { name: "Member 2" }), "m.arden");
    await userEvent.selectOptions(
      screen.getByRole("combobox", { name: "Role of member 2" }),
      "Viewer",
    );
    await userEvent.click(screen.getByRole("button", { name: "Add member" }));
    await userEvent.type(screen.getByRole("combobox", { name: "Member 3" }), "s.patel");
    await userEvent.click(screen.getByRole("button", { name: "Create Incident" }));

    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      title: "Ransom note on file share",
      summary: "Reported by the service desk",
      members: [
        { username: "m.arden", role: "viewer" },
        { username: "s.patel", role: "analyst" },
      ],
    });
    await waitFor(() => expect(router.state.location.pathname).toBe("/incidents/INC-0033/members"));
  });

  it("shows the API's refusal next to the members", async () => {
    fakeApi({
      "GET /incidents": () => [],
      "GET /principals": () => [],
      "POST /incidents": () => reply(422, { detail: "No one called nobody has signed in yet" }),
    });
    renderAt("/");
    await screen.findByText("No Incidents yet");

    await userEvent.type(screen.getByLabelText("Title"), "Ransom note");
    await userEvent.type(screen.getByRole("combobox", { name: "Member 2" }), "nobody");
    await userEvent.click(screen.getByRole("button", { name: "Create Incident" }));

    expect(await screen.findByText("No one called nobody has signed in yet")).toBeVisible();
  });
});
