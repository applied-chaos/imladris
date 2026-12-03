import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import { evidence, fakeApi, incident, observation, renderAt, reply } from "../../test/harness";

const TYPES = [
  { name: "assigned-to", description: "", pairs: [["ip_address", "host"]] },
  { name: "related-to", description: "", pairs: null },
];

function serve(extra: Parameters<typeof fakeApi>[0] = {}) {
  return fakeApi({
    "GET /incidents": () => [incident()],
    "GET /incidents/INC-0031": () => incident(),
    "GET /incidents/INC-0031/observations": () => [observation()],
    "GET /incidents/INC-0031/relationship-types": () => TYPES,
    "GET /incidents/INC-0031/evidence": () => [
      evidence({ code: "EV-031", title: "Sysmon export" }),
    ],
    ...extra,
  });
}

describe("SCR-RECORD-FORM New Observation", () => {
  it("offers the six asset kinds", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/new");
    const group = await screen.findByRole("radiogroup", { name: "Observation type" });
    expect(Array.from(group.querySelectorAll("label")).map((l) => l.textContent)).toEqual([
      "HostHO",
      "IP AddressIP",
      "Domain NameDN",
      "NetworkNW",
      "ServiceSV",
      "FileFI",
    ]);
  });

  it("creates an IP Address, then its Relationship with a Citation, and opens the record", async () => {
    const api = serve({
      "POST /incidents/INC-0031/observations": () =>
        reply(201, observation({ code: "IP-014", kind: "ip_address", name: "10.20.4.11" })),
      "POST /incidents/INC-0031/relationships": () => reply(201, {}),
      "GET /incidents/INC-0031/observations/IP-014": () => ({
        ...observation({ code: "IP-014", kind: "ip_address", name: "10.20.4.11" }),
        outgoing: [],
        incoming: [],
      }),
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /IP Address/ }));
    await userEvent.type(screen.getByLabelText("Address"), "10.20.4.11");

    await userEvent.type(screen.getByLabelText("Other record"), "HO-003");
    await userEvent.selectOptions(screen.getByLabelText("Type"), "assigned-to");
    await userEvent.click(screen.getByRole("radio", { name: "high" }));
    await userEvent.click(screen.getByRole("button", { name: "Add Citation" }));
    await userEvent.selectOptions(screen.getByLabelText("Evidence"), "EV-031");
    await userEvent.type(screen.getByLabelText("Locator"), "record 18842");
    await userEvent.click(screen.getByRole("button", { name: "Add Relationship" }));
    expect(await screen.findByText(/assigned-to/, { selector: "li *, li" })).toBeVisible();

    await userEvent.click(screen.getByRole("button", { name: "Create IP Address" }));

    await waitFor(() => expect(api.calls.some((c) => c.path.endsWith("/IP-014"))).toBe(true));
    const posts = api.calls.filter((c) => c.method === "POST");
    expect(posts[0]?.body).toEqual({ kind: "ip_address", address: "10.20.4.11" });
    expect(posts[1]?.body).toMatchObject({
      type: "assigned-to",
      source: "IP-014",
      target: "HO-003",
      confidence: 85,
      citations: [{ evidence: "EV-031", stance: "supports", locator: "record 18842" }],
    });
  });

  it("sends a Service with its Host", async () => {
    const api = serve({
      "POST /incidents/INC-0031/observations": () => reply(201, observation({ code: "SV-001" })),
      "GET /incidents/INC-0031/observations/SV-001": () => ({
        ...observation({ code: "SV-001" }),
        outgoing: [],
        incoming: [],
      }),
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Service/ }));
    await userEvent.type(screen.getByLabelText("Port"), "445");
    await userEvent.selectOptions(screen.getByLabelText("Host"), "HO-003");
    await userEvent.click(screen.getByRole("button", { name: "Create Service" }));
    await waitFor(() =>
      expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
        kind: "service",
        protocol: "tcp",
        port: 445,
        host: "HO-003",
      }),
    );
  });

  it("shows the API's reason when the natural key is taken", async () => {
    serve({
      "POST /incidents/INC-0031/observations": () =>
        reply(409, { detail: "Already recorded in this Incident as HO-003" }),
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Host/ }));
    await userEvent.type(screen.getByLabelText("Name"), "fs-fin-01");
    await userEvent.click(screen.getByRole("button", { name: "Create Host" }));
    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Already recorded in this Incident as HO-003",
    );
  });

  it("refuses a type that cannot join the two kinds", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Network/ }));
    await userEvent.type(screen.getByLabelText("Other record"), "HO-003");
    const options = within(screen.getByLabelText("Type")).getAllByRole("option");
    expect(options.map((o) => o.textContent)).toEqual(["Choose a type", "related-to"]);
  });
});
