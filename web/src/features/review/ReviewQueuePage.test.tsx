import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, incident, nth, renderAt, reply } from "../../test/harness";

type Claim = Schemas["ClaimOut"];

function claim(overrides: Partial<Claim> = {}): Claim {
  return {
    code: "FD-004",
    kind: "finding",
    claim: "Password spray against VPN, 27-28 Nov",
    author: "agent:triage-bot",
    author_kind: "agent",
    review_state: "proposed",
    support: "supported",
    counted_links: 2,
    confidence: 50,
    confidence_label: "med",
    proposed_at: new Date(Date.now() - 26 * 3600_000).toISOString(),
    import_code: null,
    ...overrides,
  };
}

const ITEMS = [
  claim({ code: "FD-004" }),
  claim({
    code: "RL-041",
    kind: "relationship",
    claim: "Alex Wren owns CORP\\a.wren",
    support: "unsupported",
    counted_links: 0,
    confidence: 15,
    confidence_label: "low",
    proposed_at: new Date(Date.now() - 6 * 3600_000).toISOString(),
  }),
  claim({
    code: "RL-042",
    kind: "relationship",
    claim: "wks-fin-14 communicates-with 10.0.0.4",
    author: "agent:edr-import",
    counted_links: 1,
    import_code: "IM-009",
  }),
];

const QUEUE: Schemas["QueueOut"] = {
  items: ITEMS,
  counts: { all: 3, finding: 1, relationship: 2 },
  agents: [
    { name: "agent:edr-import", count: 1 },
    { name: "agent:triage-bot", count: 2 },
  ],
  imports: [{ code: "IM-009", count: 1 }],
  without_import: 2,
};

function detail(c: Claim, extra: Partial<Schemas["ClaimDetail"]> = {}): Schemas["ClaimDetail"] {
  return {
    ...c,
    author_issuer: c.author_kind === "agent" ? "m.arden" : null,
    reviewed_by: null,
    reviewed_at: null,
    reason: "",
    citations: [
      {
        code: "EV-014",
        kind: "evidence",
        stance: "supports",
        label: "vpn-auth.log",
        locator: "lines 2211-2240",
        excerpt: "1,204 failed sign-ins",
      },
    ],
    support_detail: {
      state: c.support ?? "unsupported",
      supported: c.support === "supported",
      refuted: false,
      counted_links: c.counted_links,
      problems: [],
      refuted_by: [],
      tree: {
        code: c.code,
        kind: c.kind === "finding" ? "finding" : "relationship",
        label: c.claim,
        counted: true,
        end: null,
        children: [
          {
            code: "EV-014",
            kind: "evidence",
            label: "vpn-auth.log",
            counted: true,
            end: "evidence",
            children: [],
          },
        ],
      },
    },
    relied_on_by: [],
    ...extra,
  };
}

function serve(role: Schemas["Role"] = "lead", queue = QUEUE) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/review": () => queue,
    ...Object.fromEntries(
      ITEMS.map((c) => [
        `GET /incidents/INC-0031/review/${c.code}`,
        () =>
          detail(
            c,
            c.code === "RL-041"
              ? { relied_on_by: [{ code: "FD-008", statement: "Alex Wren used the VPN" }] }
              : {},
          ),
      ]),
    ),
  });
}

describe("SCR-REVIEW Observations and Clock Skews", () => {
  const skew = claim({
    code: "CS-002",
    kind: "clock_skew",
    claim: "Clock Skew of fs-fin-01",
    support: null,
    counted_links: 0,
    confidence: null,
    confidence_label: null,
  });
  const host = { ...skew, code: "HO-008", kind: "observation" as const, claim: "wks-fin-14" };
  const queue: Schemas["QueueOut"] = {
    ...QUEUE,
    items: [skew, host],
    counts: { all: 2, observation: 1, clock_skew: 1 },
  };

  it("offers the two kinds as chips after the others", async () => {
    serve("lead", queue);
    renderAt("/incidents/INC-0031/review");

    await screen.findByRole("heading", { name: "2 proposed claims to review" });
    const kinds = within(screen.getByRole("group", { name: "Claim kind" }));
    expect(kinds.getAllByRole("button").map((b) => b.textContent)).toEqual([
      "All 2",
      "Observation 1",
      "Clock Skew 1",
    ]);
  });

  it("shows n/a instead of support and confidence, and does not block bulk accept", async () => {
    fakeApi({
      "GET /incidents": () => [incident({ your_role: "lead" })],
      "GET /incidents/INC-0031": () => incident({ your_role: "lead" }),
      "GET /incidents/INC-0031/review": () => queue,
      "GET /incidents/INC-0031/review/HO-008": () => ({
        ...detail(host),
        support_detail: null,
        citations: [],
      }),
    });
    renderAt("/incidents/INC-0031/review");
    const table = await screen.findByRole("table", { name: "Proposed claims" });

    const row = within(table).getByRole("row", { name: /HO-008/ });
    expect(within(row).getAllByText("n/a")).toHaveLength(2);
    await userEvent.click(within(table).getByRole("checkbox", { name: "Select all" }));
    expect(screen.getByRole("button", { name: "Accept 2 selected" })).not.toHaveAttribute(
      "aria-disabled",
      "true",
    );
    await userEvent.click(within(row).getByRole("cell", { name: "HO-008" }));
    const aside = await screen.findByRole("complementary", { name: /HO-008/ });
    expect(within(aside).queryByText("Support")).toBeNull();
    expect(within(aside).queryByRole("group", { name: /Support chain/ })).toBeNull();
  });
});

describe("SCR-REVIEW review queue", () => {
  it("offers a chip per kind that has claims, with readable labels", async () => {
    serve("lead", {
      ...QUEUE,
      counts: { all: 4, finding: 1, relationship: 2, verdict: 0, event: 0, reference_link: 1 },
    });
    renderAt("/incidents/INC-0031/review");

    await screen.findByRole("heading", { name: "4 proposed claims to review" });
    const kinds = within(screen.getByRole("group", { name: "Claim kind" }));
    expect(kinds.getAllByRole("button").map((b) => b.textContent)).toEqual([
      "All 4",
      "Finding 1",
      "Relationship 2",
      "Reference link 1",
    ]);
  });

  it("lists proposed claims with kind, author, support, confidence and age", async () => {
    serve();
    renderAt("/incidents/INC-0031/review");

    expect(
      await screen.findByRole("heading", { name: "3 proposed claims to review", level: 1 }),
    ).toBeVisible();
    const table = screen.getByRole("table", { name: "Proposed claims" });
    const row = within(table)
      .getAllByRole("row")
      .find((r) => r.textContent?.includes("RL-041"));
    if (!row) throw new Error("no RL-041 row");
    const cells = within(row);
    expect(cells.getByText("Relationship")).toBeVisible();
    expect(cells.getByText("triage-bot")).toBeVisible();
    expect(cells.getByText("0 Unsupported")).toBeVisible();
    expect(cells.getByText("low")).toBeVisible();
    expect(cells.getByText("6h")).toBeVisible();
    expect(within(table).getAllByText("1d")).toHaveLength(2);
    expect(screen.getByRole("link", { name: /Review queue/ })).toHaveAttribute(
      "aria-current",
      "page",
    );
  });

  it("shows the proposed count on the rail", async () => {
    serve();
    renderAt("/incidents/INC-0031/review");

    expect(await screen.findByLabelText("3 proposed")).toBeVisible();
  });

  it("filters by claim kind and Agent through the API", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("table", { name: "Proposed claims" });

    expect(screen.getByRole("button", { name: /^All 3/ })).toHaveAttribute("aria-pressed", "true");
    await userEvent.click(screen.getByRole("button", { name: /^Relationship 2/ }));
    expect(screen.getByRole("button", { name: /^Relationship 2/ })).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    await waitFor(() =>
      expect(
        api.calls.filter((c) => c.path === "/incidents/INC-0031/review").length,
      ).toBeGreaterThan(1),
    );
    await userEvent.selectOptions(screen.getByLabelText("Agent"), "agent:edr-import");
    await waitFor(() => expect(screen.getByLabelText("Agent")).toHaveValue("agent:edr-import"));
  });

  it("shows the Import of each claim and filters by it", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/review");
    const table = await screen.findByRole("table", { name: "Proposed claims" });

    expect(within(table).getByRole("link", { name: "IM-009" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/imports/IM-009",
    );
    expect(screen.getByRole("option", { name: "IM-009 (1)" })).toBeVisible();
    expect(screen.getByRole("option", { name: "No Import (2)" })).toBeVisible();

    await userEvent.selectOptions(screen.getByLabelText("Import"), "IM-009");
    await waitFor(() =>
      expect(api.calls.some((c) => c.path === "/incidents/INC-0031/review")).toBe(true),
    );
  });

  it("shows the selected claim with Citations, support chain and Findings that rely on it", async () => {
    serve();
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("table", { name: "Proposed claims" });

    await userEvent.click(screen.getByRole("cell", { name: "RL-041" }));

    const aside = await screen.findByRole("complementary", { name: /RL-041/ });
    expect(within(aside).getByText("proposed")).toBeVisible();
    expect(within(aside).getByText("agent:triage-bot")).toBeVisible();
    expect(within(aside).getByRole("table", { name: "Citations of RL-041" })).toBeVisible();
    expect(within(aside).getByText("lines 2211-2240")).toBeVisible();
    expect(within(aside).getByRole("group", { name: "Support chain of RL-041" })).toBeVisible();
    expect(within(aside).getByRole("link", { name: "FD-008" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/findings/FD-008",
    );
    expect(within(aside).getByText(/flags 1 Finding that relies on it/)).toBeVisible();
  });

  it("names who issued the Agent's token and opens on the claim in the link", async () => {
    serve();
    renderAt("/incidents/INC-0031/review?claim=RL-042");

    expect(await screen.findByText(/token issued by m.arden/)).toBeVisible();
    expect(await screen.findByRole("heading", { name: /RL-042/ })).toBeVisible();
  });

  it("accepts the selected claim", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("table", { name: "Proposed claims" });
    const aside = await screen.findByRole("complementary", { name: /FD-004/ });

    await userEvent.click(within(aside).getByRole("button", { name: /^Accept/ }));

    await waitFor(() =>
      expect(
        api.calls.find((c) => c.method === "POST" && c.path.endsWith("/review/FD-004/accept")),
      ).toBeDefined(),
    );
  });

  it("will not reject without a reason, then rejects with it", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/review");
    const aside = await screen.findByRole("complementary", { name: /FD-004/ });

    await userEvent.click(within(aside).getByRole("button", { name: /^Reject/ }));
    expect(await within(aside).findByRole("alert")).toHaveTextContent("reason");
    expect(api.calls.some((c) => c.path.endsWith("/reject"))).toBe(false);

    await userEvent.type(within(aside).getByLabelText(/Reason/), "Wrong host");
    await userEvent.click(within(aside).getByRole("button", { name: /^Reject/ }));
    await waitFor(() =>
      expect(api.calls.find((c) => c.path.endsWith("/review/FD-004/reject"))?.body).toEqual({
        reason: "Wrong host",
      }),
    );
  });

  it("disables bulk accept while an Unsupported claim is selected and names it", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("table", { name: "Proposed claims" });

    await userEvent.click(screen.getByRole("checkbox", { name: "Select FD-004" }));
    await userEvent.click(screen.getByRole("checkbox", { name: "Select RL-041" }));

    const bulk = screen.getByRole("group", { name: "Bulk review" });
    const accept = within(bulk).getByRole("button", { name: "Accept 2 selected" });
    expect(accept).toHaveAttribute("aria-disabled", "true");
    expect(
      within(bulk).getByText("RL-041 is Unsupported. Add a Citation or deselect it."),
    ).toBeVisible();
    await userEvent.click(accept);
    expect(api.calls.some((c) => c.path.endsWith("/review/accept"))).toBe(false);

    await userEvent.click(screen.getByRole("checkbox", { name: "Select RL-041" }));
    await userEvent.click(within(bulk).getByRole("button", { name: "Accept 1 selected" }));
    await waitFor(() =>
      expect(api.calls.find((c) => c.path.endsWith("/review/accept"))?.body).toEqual({
        codes: ["FD-004"],
      }),
    );
  });

  it("selects every row with Select all and clears the selection", async () => {
    serve();
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("table", { name: "Proposed claims" });

    await userEvent.click(screen.getByRole("checkbox", { name: "Select all" }));
    expect(screen.getByText("3 selected")).toBeVisible();
    await userEvent.click(screen.getByRole("button", { name: "Clear selection" }));
    expect(screen.getByText("0 selected")).toBeVisible();
  });

  it("moves with J and K and selects rows with X", async () => {
    serve();
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("complementary", { name: /FD-004/ });

    await userEvent.keyboard("j");
    expect(await screen.findByRole("complementary", { name: /RL-041/ })).toBeVisible();
    await userEvent.keyboard("x");
    expect(screen.getByRole("checkbox", { name: "Select RL-041" })).toBeChecked();
    await userEvent.keyboard("k");
    expect(await screen.findByRole("complementary", { name: /FD-004/ })).toBeVisible();
  });

  it("is read-only for Viewers", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/review");
    await screen.findByRole("complementary", { name: /FD-004/ });

    expect(screen.queryByRole("button", { name: /^Accept/ })).toBeNull();
    expect(screen.queryByRole("button", { name: /^Reject/ })).toBeNull();
    expect(screen.queryByRole("checkbox", { name: "Select all" })).toBeNull();
  });

  it("shows an empty state when nothing awaits review", async () => {
    serve("lead", {
      items: [],
      counts: { all: 0, finding: 0, relationship: 0 },
      agents: [],
      imports: [],
      without_import: 0,
    });
    renderAt("/incidents/INC-0031/review");

    expect(await screen.findByText("Nothing is waiting for review.")).toBeVisible();
  });

  it("shows the API error when a review fails", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/review": () => QUEUE,
      "GET /incidents/INC-0031/review/FD-004": () => detail(nth(ITEMS, 0)),
      "POST /incidents/INC-0031/review/FD-004/accept": () =>
        reply(403, { detail: "Agents cannot review" }),
    });
    renderAt("/incidents/INC-0031/review");
    const aside = await screen.findByRole("complementary", { name: /FD-004/ });

    await userEvent.click(within(aside).getByRole("button", { name: /^Accept/ }));

    expect(await within(aside).findByRole("alert")).toHaveTextContent("Agents cannot review");
  });
});
