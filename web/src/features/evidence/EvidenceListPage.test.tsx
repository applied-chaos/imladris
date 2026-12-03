import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { evidence, fakeApi, incident, renderAt } from "../../test/harness";

const ITEMS = [
  evidence({
    code: "EV-031",
    title: "fs-fin-01 Sysmon EVTX export",
    type: "file",
    filename: "fs-fin-01-sysmon.evtx",
    size_bytes: 50_540_000,
    sha256: `e83b17${"0".repeat(54)}6a40`,
    collected_at: "2026-11-30T19:45:00Z",
    collected_by: "m.arden",
    supersedes: "EV-017",
  }),
  evidence({
    code: "EV-017",
    title: "fs-fin-01 Sysmon partial extract",
    filename: "sysmon-partial.txt",
    size_bytes: 3_250_000,
    sha256: `2c9a55${"0".repeat(54)}d7f1`,
    collected_at: "2026-11-29T03:40:00Z",
    collected_by: "m.arden",
    superseded_by: ["EV-031"],
  }),
  evidence(),
];

function serve(role: Schemas["Role"] = "analyst", items = ITEMS) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/evidence": () => items,
  });
}

function bodyRows() {
  const [, ...rows] = screen.getAllByRole("row");
  return rows.map((r) => within(r).getAllByRole("cell"));
}

describe("SCR-EV-LIST Evidence list", () => {
  it("lists Evidence with title, filename, type, size, short hash, collection and markers", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence");

    expect(await screen.findByRole("heading", { name: "Evidence", level: 1 })).toBeVisible();
    await screen.findByRole("link", { name: "fs-fin-01 Sysmon EVTX export" });
    const [first, second] = bodyRows();
    expect(first?.map((c) => c.textContent)).toEqual([
      "EV-031",
      "fs-fin-01 Sysmon EVTX exportfs-fin-01-sysmon.evtx",
      "file",
      "48.2 MB",
      "e83b17…6a40",
      "2026-11-30 19:45 UTC",
      "m.arden",
      "supersedes EV-017",
    ]);
    expect(within(first?.[7] as HTMLElement).getByRole("link", { name: "EV-017" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-017",
    );
    expect(second?.[7]?.textContent).toBe("superseded by EV-031");
    expect(screen.getByRole("link", { name: "fs-fin-01 Sysmon EVTX export" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-031",
    );
    expect(bodyRows()[2]?.[2]?.textContent).toBe("log extract");
  });

  it("narrows by type and collector and says how many are shown", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence");
    await screen.findByRole("link", { name: "fs-fin-01 Sysmon EVTX export" });
    expect(screen.getByText("Showing 3 of 3")).toBeVisible();

    await userEvent.selectOptions(screen.getByLabelText("Type"), "log_extract");
    expect(bodyRows().map((r) => r[0]?.textContent)).toEqual(["EV-017", "EV-014"]);
    expect(screen.getByText("Showing 2 of 3")).toBeVisible();

    await userEvent.selectOptions(screen.getByLabelText("Collected by"), "j.okafor");
    expect(bodyRows().map((r) => r[0]?.textContent)).toEqual(["EV-014"]);
  });

  it("offers Add Evidence to Analysts and Leads but not Viewers", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/evidence");
    expect(await screen.findByRole("link", { name: /Add Evidence/ })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/new",
    );
  });

  it("hides Add Evidence from Viewers", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/evidence");
    await screen.findByRole("link", { name: "fs-fin-01 Sysmon EVTX export" });
    expect(screen.queryByRole("link", { name: /Add Evidence/ })).toBeNull();
  });

  it("explains an empty list", async () => {
    serve("analyst", []);
    renderAt("/incidents/INC-0031/evidence");
    expect(await screen.findByText("No Evidence yet")).toBeVisible();
  });
});
