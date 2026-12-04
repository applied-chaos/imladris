import { cleanup, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import { fakeApi, renderAt, reply } from "../../test/harness";

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

const counts = { threat_actor: 2, intrusion_set: 1, attack_pattern: 691, vulnerability: 1284 };
const lastSync = { source: "nvd.json", at: "2026-11-30T10:00:00Z", counts: {} };

const heron = {
  code: "REF-IS-03",
  kind: "intrusion_set",
  name: "Grey Heron",
  external_id: null,
  description: "Sprays passwords.",
  attributes: { aliases: ["HERON-7", "Spray Kitten"], motivation: "Financial" },
  updated_at: "2026-12-02T23:10:00Z",
  created_by: "k.mensah",
  attack_patterns: 3,
  incidents: 1,
};

const detail = {
  ...heron,
  uses: [
    {
      code: "REF-AP-0001",
      kind: "attack_pattern",
      name: "Password Spraying",
      external_id: "T1110.003",
    },
  ],
  used_by: [],
  attributed_to: [],
  linked_in: [
    {
      incident: "INC-0031",
      link: "RL-045",
      type: "attributed-to",
      source: "TA-001",
      source_name: "Unidentified Threat Actor",
      review_state: "proposed",
      created_by: "m.arden",
      confidence: 15,
      confidence_label: "low",
    },
  ],
  hidden_incidents: 1,
  history: [{ at: "2026-12-02T23:10:00Z", by: "j.okafor", text: "changed attributes" }],
};

type Access = { can_edit: boolean; can_propose: boolean };
const EDITOR: Access = { can_edit: true, can_propose: false };
const PROPOSER: Access = { can_edit: false, can_propose: true };
const READER: Access = { can_edit: false, can_propose: false };

const proposal = {
  id: "11111111-1111-1111-1111-111111111111",
  action: "create",
  state: "proposed",
  kind: "intrusion_set",
  name: "Salt Orchard",
  reference: null,
  change: { kind: "intrusion_set", name: "Salt Orchard" },
  proposed_by: "m.arden",
  proposed_at: "2026-12-03T09:00:00Z",
  reviewed_by: null,
  reason: "",
};

function api(extra: Record<string, () => unknown> = {}, access: Access = EDITOR) {
  const withAccess = <T extends object>(list: T) => ({ ...list, ...access });
  return fakeApi({
    "GET /reference-data/proposals": () => [],
    "GET /reference-data": ({ url }) =>
      url.searchParams.get("kind") === "attack_pattern"
        ? withAccess({
            items: [
              {
                ...heron,
                code: "REF-AP-0001",
                kind: "attack_pattern",
                name: "Password Spraying",
                external_id: "T1110.003",
                attributes: { tactics: ["credential-access"], platforms: ["Windows"] },
              },
            ],
            total: 1,
            counts,
            last_sync: lastSync,
          })
        : withAccess({ items: [heron], total: 1, counts, last_sync: lastSync }),
    "GET /reference-data/REF-IS-03": () => detail,
    ...extra,
  });
}

describe("SCR-REFDATA", () => {
  it("lists Intrusion Sets with tab counts and the shared-data callout", async () => {
    api();
    renderAt("/reference-data");
    expect(await screen.findByRole("link", { name: "Grey Heron" })).toBeTruthy();
    expect(screen.getByText(/Shared across all Incidents/)).toBeTruthy();
    expect(screen.getByText(/Analysts propose changes; a Lead or Admin reviews them/)).toBeTruthy();
    expect(screen.getByText("You are a Lead, so your edits apply directly.")).toBeTruthy();
    const tabs = screen.getByRole("navigation", { name: "Reference Data sections" });
    expect(within(tabs).getByRole("link", { name: /Vulnerabilities/ }).textContent).toContain(
      "1,284",
    );
    expect(
      within(tabs)
        .getByRole("link", { name: /Intrusion Sets/ })
        .getAttribute("aria-current"),
    ).toBe("page");
    expect(screen.getByRole("columnheader", { name: "Motivation" })).toBeTruthy();
    expect(screen.getByText(/Last synced from offline bundle nvd.json 2026-11-30/)).toBeTruthy();
  });

  it("switches tab and shows that kind's columns", async () => {
    api();
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("link", { name: /Attack Patterns/ }));
    expect(await screen.findByRole("columnheader", { name: "ATT&CK id" })).toBeTruthy();
    expect(screen.getByText("T1110.003")).toBeTruthy();
    expect(screen.getByText("credential-access")).toBeTruthy();
  });

  it("opens the detail aside with uses, links, hidden count and history", async () => {
    api();
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("link", { name: "Grey Heron" }));
    const aside = await screen.findByRole("complementary", { name: "Grey Heron" });
    expect(await within(aside).findByText("T1110.003")).toBeTruthy();
    expect(within(aside).getByText("RL-045")).toBeTruthy();
    expect(within(aside).getByText("proposed")).toBeTruthy();
    expect(within(aside).getByText(/1 more Incident you can't open/)).toBeTruthy();
    expect(within(aside).getByText(/j.okafor changed attributes/)).toBeTruthy();
  });

  it("adds an Intrusion Set through the form and shows API refusals", async () => {
    const fake = api({
      "POST /reference-data": () =>
        reply(403, { detail: "Only a Lead or an Admin can change Reference Data" }),
    });
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("button", { name: "Add Intrusion Set" }));
    await userEvent.type(screen.getByLabelText("Name"), "Salt Orchard");
    await userEvent.click(screen.getByRole("button", { name: "Create Intrusion Set" }));
    expect((await screen.findByRole("alert")).textContent).toContain("Only a Lead or an Admin");
    expect(fake.calls.find((c) => c.method === "POST")?.body).toMatchObject({
      kind: "intrusion_set",
      name: "Salt Orchard",
    });
  });

  it("adds an Attack Pattern to an Intrusion Set", async () => {
    const fake = api({ "POST /reference-data/REF-IS-03/relations": () => detail });
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("link", { name: "Grey Heron" }));
    await userEvent.type(await screen.findByLabelText("Attack Pattern id"), "T1567.002");
    await userEvent.click(screen.getByRole("button", { name: "Add Attack Pattern" }));
    await waitFor(() =>
      expect(fake.calls.find((c) => c.method === "POST")?.body).toEqual({
        type: "uses",
        target: "T1567.002",
      }),
    );
  });

  it("says proposals until reviewed to Analysts and offers no Add button to readers", async () => {
    api({}, PROPOSER);
    renderAt("/reference-data");
    expect(
      await screen.findByText("Your changes are proposals until a Lead or Admin accepts them."),
    ).toBeTruthy();
    expect(screen.getByRole("button", { name: "Propose Intrusion Set" })).toBeTruthy();
    cleanup();
    api({}, READER);
    renderAt("/reference-data");
    expect(await screen.findByText("You can read Reference Data.")).toBeTruthy();
    expect(screen.queryByRole("button", { name: /^(Add|Propose) Intrusion Set/ })).toBeNull();
    expect(screen.queryByRole("region", { name: "Proposed changes" })).toBeNull();
  });

  it("an Analyst's form posts a proposal and confirms it", async () => {
    const fake = api({ "POST /reference-data/proposals": () => reply(201, proposal) }, PROPOSER);
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("button", { name: "Propose Intrusion Set" }));
    await userEvent.type(screen.getByLabelText("Name"), "Salt Orchard");
    await userEvent.click(
      within(screen.getByRole("form", { name: "Add Intrusion Set" })).getByRole("button", {
        name: "Propose Intrusion Set",
      }),
    );
    expect(await screen.findByText(/Proposed: Salt Orchard/)).toBeTruthy();
    expect(fake.calls.find((c) => c.method === "POST")?.body).toMatchObject({
      action: "create",
      create: { kind: "intrusion_set", name: "Salt Orchard" },
    });
  });

  it("lets a Lead edit an item directly through PATCH", async () => {
    const fake = api({ "PATCH /reference-data/REF-IS-03": () => heron });
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("link", { name: "Grey Heron" }));
    const aside = await screen.findByRole("complementary", { name: "Grey Heron" });
    await userEvent.click(await within(aside).findByRole("button", { name: "Edit Intrusion Set" }));
    const form = within(screen.getByRole("form", { name: "Edit Intrusion Set" }));
    expect(form.getByLabelText("Name")).toHaveValue("Grey Heron");
    expect(form.getByLabelText("Aliases")).toHaveValue("HERON-7, Spray Kitten");
    await userEvent.clear(form.getByLabelText("Description"));
    await userEvent.type(form.getByLabelText("Description"), "Sprays passwords at scale.");
    await userEvent.click(form.getByRole("button", { name: "Save changes" }));
    await waitFor(() =>
      expect(fake.calls.find((c) => c.method === "PATCH")?.body).toEqual({
        description: "Sprays passwords at scale.",
      }),
    );
  });

  it("lets an Analyst propose an edit instead", async () => {
    const fake = api({ "POST /reference-data/proposals": () => reply(201, proposal) }, PROPOSER);
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("link", { name: "Grey Heron" }));
    const aside = await screen.findByRole("complementary", { name: "Grey Heron" });
    await userEvent.click(await within(aside).findByRole("button", { name: "Propose edit" }));
    const form = within(screen.getByRole("form", { name: "Edit Intrusion Set" }));
    await userEvent.clear(form.getByLabelText("Motivation"));
    await userEvent.type(form.getByLabelText("Motivation"), "Espionage");
    await userEvent.click(form.getByRole("button", { name: "Propose changes" }));
    await waitFor(() =>
      expect(fake.calls.find((c) => c.method === "POST")?.body).toEqual({
        action: "edit",
        reference: "REF-IS-03",
        edit: { attributes: { motivation: "Espionage" } },
      }),
    );
  });

  it("offers a reader no edit button", async () => {
    api({}, READER);
    renderAt("/reference-data");
    await userEvent.click(await screen.findByRole("link", { name: "Grey Heron" }));
    const aside = await screen.findByRole("complementary", { name: "Grey Heron" });
    await within(aside).findByText("T1110.003");
    expect(within(aside).queryByRole("button", { name: /Edit/ })).toBeNull();
  });

  it("shows the signed-in role badge in the top bar", async () => {
    api();
    renderAt("/reference-data");
    await screen.findByRole("link", { name: "Grey Heron" });
    expect(screen.getByText("Lead")).toBeVisible();
  });

  it("lists proposed changes for a Lead, who accepts or rejects with a reason", async () => {
    const fake = api({
      "GET /reference-data/proposals": () => [proposal],
      "POST /reference-data/proposals/11111111-1111-1111-1111-111111111111/accept": () =>
        reply(200, { ...proposal, state: "accepted" }),
      "POST /reference-data/proposals/11111111-1111-1111-1111-111111111111/reject": () =>
        reply(200, { ...proposal, state: "rejected", reason: "Unsourced" }),
    });
    renderAt("/reference-data");
    const section = await screen.findByRole("region", { name: "Proposed changes" });
    expect(within(section).getByText("Salt Orchard")).toBeTruthy();
    expect(within(section).getByText("m.arden")).toBeTruthy();
    await userEvent.click(within(section).getByRole("button", { name: "Accept" }));
    await waitFor(() => expect(fake.calls.some((c) => c.path.endsWith("/accept"))).toBe(true));
    await userEvent.click(within(section).getByRole("button", { name: "Reject" }));
    await userEvent.click(within(section).getByRole("button", { name: "Reject" }));
    expect((await within(section).findByRole("alert")).textContent).toContain("reason");
    await userEvent.type(within(section).getByLabelText("Reason for rejecting"), "Unsourced");
    await userEvent.click(within(section).getByRole("button", { name: "Reject" }));
    await waitFor(() =>
      expect(fake.calls.find((c) => c.path.endsWith("/reject"))?.body).toEqual({
        reason: "Unsourced",
      }),
    );
  });

  it("shows an Analyst their own proposals with the outcome and reason", async () => {
    api(
      {
        "GET /reference-data/proposals": () => [
          { ...proposal, state: "rejected", reviewed_by: "j.okafor", reason: "Unsourced" },
        ],
      },
      PROPOSER,
    );
    renderAt("/reference-data");
    const section = await screen.findByRole("region", { name: "Proposed changes" });
    expect(within(section).getByText("rejected")).toBeTruthy();
    expect(within(section).getByText(/Unsourced/)).toBeTruthy();
    expect(within(section).queryByRole("button", { name: "Accept" })).toBeNull();
  });
});
