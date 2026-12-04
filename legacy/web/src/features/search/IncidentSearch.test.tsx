import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import { fakeApi, incident, renderAt } from "../../test/harness";

const results = () => within(screen.getByRole("listbox", { name: "Search results" }));

const HITS = [
  {
    kind: "observation",
    code: "HO-001",
    title: "fs-fin-01",
    path: "/incidents/INC-0031/observations/HO-001",
  },
  { kind: "evidence", code: "EV-001", title: null, path: "/incidents/INC-0031/evidence/EV-001" },
];

function stub(hits: unknown[] = HITS) {
  return fakeApi({
    "GET /incidents": () => [incident()],
    "GET /incidents/INC-0031": () => incident(),
    "GET /incidents/INC-0031/members": () => [],
    "GET /incidents/INC-0031/search": () => ({ hits }),
  });
}

describe("Top bar: Search this Incident", () => {
  it("is absent outside an Incident", async () => {
    fakeApi({ "GET /incidents": () => [] });
    renderAt("/");
    await screen.findByRole("heading", { name: "Incidents", level: 1 });
    expect(screen.queryByRole("combobox", { name: "Search this Incident" })).toBeNull();
  });

  it("debounces typing into one request and lists typed hits", async () => {
    const api = stub();
    renderAt("/incidents/INC-0031/members");
    const box = await screen.findByRole("combobox", { name: "Search this Incident" });

    await userEvent.type(box, "fs-f");

    await screen.findByRole("listbox", { name: "Search results" });
    const options = await results().findAllByRole("option");
    expect(options.map((o) => o.textContent)).toEqual([
      "ObservationHO-001fs-fin-01",
      "EvidenceEV-001",
    ]);
    expect(api.calls.filter((c) => c.path.endsWith("/search"))).toHaveLength(1);
  });

  it("moves with arrow keys, jumps on Enter", async () => {
    stub();
    const router = renderAt("/incidents/INC-0031/members");
    const box = await screen.findByRole("combobox", { name: "Search this Incident" });
    await userEvent.type(box, "fs");
    await screen.findByRole("listbox", { name: "Search results" });
    await results().findAllByRole("option");

    await userEvent.keyboard("{ArrowDown}");
    expect(results().getAllByRole("option")[1]).toHaveAttribute("aria-selected", "true");
    await userEvent.keyboard("{ArrowUp}{Enter}");
    await waitFor(() =>
      expect(router.state.location.pathname).toBe("/incidents/INC-0031/observations/HO-001"),
    );
  });

  it("closes the list on Escape", async () => {
    stub();
    renderAt("/incidents/INC-0031/members");
    const box = await screen.findByRole("combobox", { name: "Search this Incident" });
    await userEvent.type(box, "fs");
    await screen.findByRole("listbox", { name: "Search results" });

    await userEvent.keyboard("{Escape}");

    expect(screen.queryByRole("listbox")).toBeNull();
  });

  it("says when nothing matches", async () => {
    stub([]);
    renderAt("/incidents/INC-0031/members");
    await userEvent.type(
      await screen.findByRole("combobox", { name: "Search this Incident" }),
      "zz",
    );
    expect(await screen.findByText("No matches in this Incident")).toBeVisible();
  });
});
