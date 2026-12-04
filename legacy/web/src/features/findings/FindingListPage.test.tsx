import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, incident, renderAt } from "../../test/harness";

const COUNTS = { all: 9, supported: 4, unsupported: 4, refuted: 1, cycle: 2 };

const cycle: Schemas["FindingSummary"] = {
  code: "FD-013",
  statement: "Archive staging on fs-fin-01 preceded the transfer",
  confidence: 15,
  confidence_label: "low",
  state: "unsupported",
  supported: false,
  problems: ["cycle"],
  why: "cycle: FD-013 → FD-012 → FD-013",
  created_by: "s.patel",
  author_kind: "human",
  review_state: "accepted",
  updated_at: "2026-12-02T21:40:00Z",
};
const missing: Schemas["FindingSummary"] = {
  ...cycle,
  code: "FD-009",
  statement: "Data was exfiltrated with rclone to 185.220.101.47",
  confidence_label: "med",
  problems: ["no_evidence"],
  why: "no Evidence: RL-038 cites none that supports it",
  created_by: "agent:triage-bot",
  author_kind: "agent",
  review_state: "proposed",
  updated_at: "2026-12-02T19:26:00Z",
};

function serve(role: Schemas["Role"] = "analyst") {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/findings": ({ url }) => {
      const support = url.searchParams.get("support");
      const all = [cycle, missing];
      return {
        items: support === "cycle" ? [cycle] : all,
        counts: COUNTS,
      };
    },
  });
}

describe("SCR-FD-LIST Findings list", () => {
  it("shows Review State and marks agent Authors", async () => {
    serve();
    renderAt("/incidents/INC-0031/findings");

    await screen.findByRole("link", { name: "FD-013" });
    expect(screen.getByRole("columnheader", { name: "Review State" })).toBeVisible();
    const rows = screen.getAllByRole("row").slice(1);
    expect(within(rows[0] as HTMLElement).getByText("accepted")).toHaveClass("review");
    const agentRow = within(rows[1] as HTMLElement);
    expect(agentRow.getByText("proposed")).toHaveClass("review--proposed");
    expect(agentRow.getByText("agent:triage-bot")).toBeVisible();
  });

  it("lists Findings with Support, why, Confidence, Author and Updated", async () => {
    serve();
    renderAt("/incidents/INC-0031/findings");

    expect(await screen.findByRole("heading", { name: "Findings", level: 1 })).toBeVisible();
    const link = await screen.findByRole("link", { name: "FD-013" });
    expect(link).toHaveAttribute("href", "/incidents/INC-0031/findings/FD-013");
    const [, first, second] = screen.getAllByRole("row");
    const cells = within(first as HTMLElement).getAllByRole("cell");
    expect(cells.map((c) => c.textContent)).toEqual([
      "FD-013",
      "Archive staging on fs-fin-01 preceded the transfer",
      "Unsupportedcycle: FD-013 → FD-012 → FD-013",
      "low",
      "accepted",
      "s.patel",
      "2026-12-02 21:40 UTC",
    ]);
    expect(within(second as HTMLElement).getByText(/no Evidence: RL-038/)).toBeVisible();
  });

  it("explains that Unsupported includes the Findings in a cycle", async () => {
    serve();
    renderAt("/incidents/INC-0031/findings");
    expect(
      await screen.findByText(
        "Unsupported includes the 2 Findings in a cycle. A Finding that depends on itself through other Findings never ends in Evidence.",
      ),
    ).toBeVisible();
  });

  it("filters by Support with counts on the chips, asking the server", async () => {
    serve();
    renderAt("/incidents/INC-0031/findings");
    await screen.findByRole("link", { name: "FD-013" });

    expect(screen.getByRole("button", { name: /^All 9/ })).toHaveAttribute("aria-pressed", "true");
    expect(screen.getByRole("button", { name: /^Refuted 1/ })).toBeVisible();
    await userEvent.click(screen.getByRole("button", { name: /^Cycle 2/ }));

    expect(await screen.findByRole("button", { name: /^Cycle 2/ })).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    await screen.findByText("2 cycle Findings in INC-0031 · showing 1 of 9");
    expect(screen.queryByRole("link", { name: "FD-009" })).toBeNull();
  });

  it("opens on the Support filter named in the address", async () => {
    serve();
    renderAt("/incidents/INC-0031/findings?support=unsupported");
    expect(await screen.findByRole("button", { name: /^Unsupported 4/ })).toHaveAttribute(
      "aria-pressed",
      "true",
    );
  });

  it("offers New Finding to Analysts only", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/findings");
    await screen.findByRole("link", { name: "FD-013" });
    expect(screen.queryByRole("link", { name: "New Finding" })).toBeNull();
  });

  it("says when there are none", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/findings": () => ({
        items: [],
        counts: { all: 0, supported: 0, unsupported: 0, refuted: 0, cycle: 0 },
      }),
    });
    renderAt("/incidents/INC-0031/findings");
    expect(await screen.findByText("No Findings yet")).toBeVisible();
  });
});
