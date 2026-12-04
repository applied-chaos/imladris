import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, incident, observation, renderAt } from "../../test/harness";

const ITEMS = [
  observation({ relationships: 4 }),
  observation({
    code: "IP-012",
    kind: "ip_address",
    name: "185.220.101.47",
    attributes: { address: "185.220.101.47" },
    relationships: 1,
  }),
  observation({
    code: "SV-006",
    kind: "service",
    name: "445/tcp",
    attributes: { protocol: "tcp", port: 445, host: "HO-003" },
  }),
];

function serve(role: Schemas["Role"] = "analyst", items = ITEMS) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/observations": () => items,
  });
}

function bodyRows() {
  const [, ...rows] = screen.getAllByRole("row");
  return rows.map((r) => within(r).getAllByRole("cell"));
}

describe("Observations list review state", () => {
  it("flags an Observation that is not accepted", async () => {
    serve("analyst", [
      observation({ review_state: "proposed", author_kind: "agent" }),
      ...ITEMS.slice(1),
    ]);
    renderAt("/incidents/INC-0031/observations");

    await screen.findByRole("link", { name: "fs-fin-01" });
    const [first, second] = bodyRows();
    expect(first?.[0]?.textContent).toBe("HO-003 proposed");
    expect(second?.[0]?.textContent).toBe("IP-012");
  });
});

describe("Observations list", () => {
  it("lists Observations with code, kind, name and Relationship count", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations");

    expect(await screen.findByRole("heading", { name: "Observations", level: 1 })).toBeVisible();
    await screen.findByRole("link", { name: "fs-fin-01" });
    expect(bodyRows().map((r) => r.map((c) => c.textContent))).toEqual([
      ["HO-003", "Host", "fs-fin-01", "4"],
      ["IP-012", "IP Address", "185.220.101.47", "1"],
      ["SV-006", "Service", "445/tcp", "0"],
    ]);
    expect(screen.getByRole("link", { name: "fs-fin-01" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/HO-003",
    );
  });

  it("narrows by kind and by search text", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations");
    await screen.findByRole("link", { name: "fs-fin-01" });

    await userEvent.selectOptions(screen.getByLabelText("Kind"), "ip_address");
    expect(bodyRows().map((r) => r[0]?.textContent)).toEqual(["IP-012"]);

    await userEvent.selectOptions(screen.getByLabelText("Kind"), "");
    await userEvent.type(screen.getByRole("searchbox", { name: "Search Observations" }), "445");
    expect(bodyRows().map((r) => r[0]?.textContent)).toEqual(["SV-006"]);
    expect(screen.getByText("Showing 1 of 3")).toBeVisible();
  });

  it("offers New Observation to Analysts but not Viewers", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/observations");
    expect(await screen.findByRole("link", { name: /New Observation/ })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/new",
    );
  });

  it("hides New Observation from Viewers", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/observations");
    await screen.findByRole("link", { name: "fs-fin-01" });
    expect(screen.queryByRole("link", { name: /New Observation/ })).toBeNull();
  });

  it("explains an empty list", async () => {
    serve("analyst", []);
    renderAt("/incidents/INC-0031/observations");
    expect(await screen.findByText("No Observations yet")).toBeVisible();
  });
});
