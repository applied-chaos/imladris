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
  it("offers the ten kinds", async () => {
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
      "User AccountUA",
      "IdentityID",
      "Threat ActorTA",
      "ExposureEX",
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

const SERVICE = observation({ code: "SV-006", kind: "service", name: "445/tcp" });
const VULN = {
  items: [
    {
      code: "REF-VU-0796",
      kind: "vulnerability",
      name: "CVE-2020-0796",
      external_id: "CVE-2020-0796",
      description: "SMBv3 compression remote code execution",
      attributes: {},
      updated_at: "2026-11-30T00:00:00Z",
      created_by: "j.okafor",
      attack_patterns: 0,
      incidents: 0,
    },
  ],
  total: 1,
  counts: { threat_actor: 0, intrusion_set: 0, attack_pattern: 0, vulnerability: 1 },
  last_sync: null,
};

describe("SCR-RECORD-FORM Exposure", () => {
  function serveExposure(extra: Parameters<typeof fakeApi>[0] = {}) {
    return serve({
      "GET /incidents/INC-0031/observations": () => [observation(), SERVICE],
      "GET /reference-data": () => VULN,
      ...extra,
    });
  }

  it("shows the Reference Data hit for a CVE and posts the Exposure with its Citation", async () => {
    const api = serveExposure({
      "POST /incidents/INC-0031/observations": () =>
        reply(201, observation({ code: "EX-003", kind: "exposure", name: "x" })),
      "POST /incidents/INC-0031/observations/EX-003/citations": () => reply(201, {}),
      "GET /incidents/INC-0031/observations/EX-003": () => ({
        ...observation({ code: "EX-003", kind: "exposure", name: "x" }),
        outgoing: [],
        incoming: [],
        citations: [],
      }),
      "GET /incidents/INC-0031/verdicts": () => [],
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Exposure/ }));
    await userEvent.selectOptions(screen.getByLabelText("Affected Host or Service"), "SV-006");
    await userEvent.type(screen.getByLabelText("Vulnerability"), "CVE-2020-0796");
    expect(await screen.findByText("REF-VU-0796")).toBeVisible();
    await userEvent.click(screen.getByRole("radio", { name: "confirmed" }));
    await userEvent.click(
      within(screen.getAllByRole("radiogroup", { name: "Confidence" })[0] as HTMLElement).getByRole(
        "radio",
        {
          name: "high",
        },
      ),
    );
    await userEvent.click(
      screen.getAllByRole("button", { name: "Add Citation" })[0] as HTMLElement,
    );
    await userEvent.selectOptions(screen.getByLabelText("Evidence"), "EV-031");
    await userEvent.type(screen.getByLabelText("Locator"), "record 18842, EventID 3");
    await userEvent.click(screen.getByRole("button", { name: "Create Exposure" }));

    await waitFor(() => expect(api.calls.some((c) => c.path.endsWith("/EX-003"))).toBe(true));
    const posts = api.calls.filter((c) => c.method === "POST");
    expect(posts[0]?.body).toEqual({
      kind: "exposure",
      target: "SV-006",
      status: "confirmed",
      confidence: 85,
      vulnerability: "CVE-2020-0796",
    });
    expect(posts[1]?.body).toEqual({
      evidence: "EV-031",
      stance: "supports",
      locator: "record 18842, EventID 3",
      excerpt: "",
    });
  });

  it("sends a described weakness instead of the Vulnerability", async () => {
    const api = serveExposure({
      "POST /incidents/INC-0031/observations": () =>
        reply(201, observation({ code: "EX-004", kind: "exposure", name: "x" })),
      "GET /incidents/INC-0031/observations/EX-004": () => ({
        ...observation({ code: "EX-004", kind: "exposure", name: "x" }),
        outgoing: [],
        incoming: [],
        citations: [],
      }),
      "GET /incidents/INC-0031/verdicts": () => [],
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Exposure/ }));
    await userEvent.selectOptions(screen.getByLabelText("Affected Host or Service"), "HO-003");
    await userEvent.click(screen.getByRole("radio", { name: /Described weakness/ }));
    await userEvent.type(screen.getByLabelText("Described weakness"), "SMB signing is off");
    await userEvent.click(screen.getByRole("button", { name: "Create Exposure" }));
    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      kind: "exposure",
      target: "HO-003",
      status: "suspected",
      weakness: "SMB signing is off",
    });
  });

  it("names the existing Exposure when the API reports a duplicate", async () => {
    serveExposure({
      "POST /incidents/INC-0031/observations": () =>
        reply(409, { detail: "Already recorded in this Incident as EX-002" }),
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Exposure/ }));
    await userEvent.selectOptions(screen.getByLabelText("Affected Host or Service"), "SV-006");
    await userEvent.type(screen.getByLabelText("Vulnerability"), "CVE-2020-0796");
    await userEvent.click(screen.getByRole("button", { name: "Create Exposure" }));
    const alert = await screen.findByRole("alert");
    expect(within(alert).getByText(/already exists in this Incident/)).toBeVisible();
    expect(within(alert).getByRole("link", { name: "Open EX-002" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/EX-002",
    );
    expect(within(alert).getByRole("link", { name: /Merge/ })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/EX-002/merge",
    );
  });
});

describe("SCR-RECORD-FORM other new kinds", () => {
  it("creates a User Account", async () => {
    const api = serve({
      "POST /incidents/INC-0031/observations": () =>
        reply(201, observation({ code: "UA-001", kind: "user_account", name: "svc" })),
      "GET /incidents/INC-0031/observations/UA-001": () => ({
        ...observation({ code: "UA-001", kind: "user_account", name: "svc" }),
        outgoing: [],
        incoming: [],
        citations: [],
      }),
      "GET /incidents/INC-0031/verdicts": () => [],
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /User Account/ }));
    await userEvent.type(screen.getByLabelText("Account type"), "windows-domain");
    await userEvent.type(screen.getByLabelText("Login"), "CORP\\svc_backup");
    await userEvent.click(screen.getByRole("button", { name: "Create User Account" }));
    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      kind: "user_account",
      account_type: "windows-domain",
      login: "CORP\\svc_backup",
    });
  });

  it("creates a Threat Actor attributed to an Intrusion Set", async () => {
    const api = serve({
      "GET /reference-data": () => ({
        ...VULN,
        items: [{ ...VULN.items[0], code: "REF-IS-03", name: "Grey Heron", kind: "intrusion_set" }],
      }),
      "POST /incidents/INC-0031/observations": () =>
        reply(201, observation({ code: "TA-001", kind: "threat_actor", name: "x" })),
      "POST /incidents/INC-0031/reference-links": () => reply(201, {}),
      "GET /incidents/INC-0031/observations/TA-001": () => ({
        ...observation({ code: "TA-001", kind: "threat_actor", name: "x" }),
        outgoing: [],
        incoming: [],
        citations: [],
      }),
      "GET /incidents/INC-0031/verdicts": () => [],
      "GET /incidents/INC-0031/reference-links": () => [],
    });
    renderAt("/incidents/INC-0031/observations/new");
    await userEvent.click(await screen.findByRole("radio", { name: /Threat Actor/ }));
    await userEvent.type(screen.getByLabelText("Name"), "Unidentified Threat Actor");
    await userEvent.click(screen.getByRole("checkbox", { name: "criminal" }));
    await screen.findByRole("option", { name: "REF-IS-03 Grey Heron" });
    await userEvent.selectOptions(
      screen.getByLabelText("Attributed to Intrusion Set"),
      "REF-IS-03",
    );
    await userEvent.click(
      within(screen.getByRole("radiogroup", { name: "Attribution Confidence" })).getByRole(
        "radio",
        {
          name: "low",
        },
      ),
    );
    await userEvent.click(screen.getByRole("button", { name: "Create Threat Actor" }));
    await waitFor(() =>
      expect(api.calls.some((c) => c.path.endsWith("/reference-links"))).toBe(true),
    );
    const posts = api.calls.filter((c) => c.method === "POST");
    expect(posts[0]?.body).toEqual({
      kind: "threat_actor",
      name: "Unidentified Threat Actor",
      threat_actor_types: ["criminal"],
    });
    expect(posts[1]?.body).toEqual({
      type: "attributed-to",
      source: "TA-001",
      reference: "REF-IS-03",
      confidence: 15,
      citations: [],
    });
  });
});
