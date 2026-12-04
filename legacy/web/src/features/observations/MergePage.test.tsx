import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import {
  evidence,
  fakeApi,
  incident,
  observation,
  relationship,
  renderAt,
  reply,
} from "../../test/harness";

const SURVIVOR = observation({
  code: "IP-014",
  kind: "ip_address",
  name: "10.20.4.11",
  attributes: { address: "10.20.4.11" },
});
const ABSORBED = observation({
  code: "IP-019",
  kind: "ip_address",
  name: "10.20.4.12",
  attributes: { address: "10.20.4.12" },
});
const HOST = observation({
  code: "HO-001",
  attributes: { name: "fs-fin-01", os: "Windows 2019", host_type: "virtual" },
});
const HOST_B = observation({
  code: "HO-002",
  name: "fs-fin-02",
  attributes: { name: "fs-fin-01", os: "Windows 2022", host_type: null },
});

const PREVIEW: Schemas["MergePreviewOut"] = {
  survivor: SURVIVOR,
  absorbed: ABSORBED,
  fields: [{ field: "address", survivor: "10.20.4.11", absorbed: "10.20.4.12", state: "conflict" }],
  moves: [
    { name: "relationships", label: "Relationships", count: 4, collisions: [] },
    { name: "verdicts", label: "Verdicts", count: 1, collisions: [] },
    { name: "citations", label: "Citations", count: 2, collisions: [] },
  ],
  proposed: [],
};

const DETAIL_S: Schemas["ObservationDetail"] = {
  ...SURVIVOR,
  outgoing: [relationship({ code: "RL-034", type: "assigned-to" })],
  incoming: [],
  citations: [],
};
const DETAIL_A: Schemas["ObservationDetail"] = {
  ...ABSORBED,
  citations: [],
  outgoing: [],
  incoming: [
    relationship({
      code: "RL-042",
      type: "resolves-to",
      source: { code: "DN-001", kind: "domain_name", name: "files.example.com" },
      target: { code: "IP-019", kind: "ip_address", name: "10.20.4.12" },
    }),
  ],
};

const MERGED: Schemas["MergeOut"] = {
  id: "m1",
  absorbed: "IP-019",
  survivor: SURVIVOR,
  duplicate_of: relationship({
    code: "RL-046",
    type: "duplicate-of",
    source: { code: "IP-019", kind: "ip_address", name: "10.20.4.12" },
    target: { code: "IP-014", kind: "ip_address", name: "10.20.4.11" },
  }),
  moves: PREVIEW.moves,
};

function serve(extra: Parameters<typeof fakeApi>[0] = {}) {
  return fakeApi({
    "GET /incidents": () => [incident()],
    "GET /incidents/INC-0031": () => incident(),
    "GET /incidents/INC-0031/observations": () => [SURVIVOR, ABSORBED, observation()],
    "GET /incidents/INC-0031/timeline": ({ url }) => ({
      events: (url.searchParams.get("observation") === "IP-019"
        ? ["EVT-104", "EVT-107"]
        : ["EVT-101", "EVT-102", "EVT-103"]
      ).map((code) => ({ code })),
    }),
    "GET /incidents/INC-0031/observations/IP-019/merge-preview": () => PREVIEW,
    "GET /incidents/INC-0031/observations/IP-014": () => DETAIL_S,
    "GET /incidents/INC-0031/observations/IP-019": () => DETAIL_A,
    "GET /incidents/INC-0031/verdicts": ({ url }) =>
      url.searchParams.get("observation") === "IP-019" ? [{ code: "VD-006" }] : [],
    "GET /incidents/INC-0031/evidence": () => [
      evidence({ code: "EV-031", title: "fs-fin-01 Sysmon EVTX export" }),
      evidence({ code: "EV-014", title: "vpn-auth.log" }),
    ],
    ...extra,
  });
}

const URL = "/incidents/INC-0031/observations/IP-019/merge?into=IP-014";

describe("SCR-MERGE Merge flow", () => {
  it("asks which Observation survives when none is chosen, offering only the same kind", async () => {
    serve();
    const router = renderAt("/incidents/INC-0031/observations/IP-019/merge");
    const pick = await screen.findByRole("combobox", { name: "Observation that survives" });
    const options = within(pick)
      .getAllByRole("option")
      .map((o) => o.textContent);
    expect(options).toEqual(["Choose an Observation", "IP-014 10.20.4.11"]);
    await userEvent.selectOptions(pick, "IP-014");
    await userEvent.click(screen.getByRole("button", { name: "Compare" }));
    expect(router.state.location.search).toBe("?into=IP-014");
  });

  it("shows the Source Import of both records", async () => {
    serve({
      "GET /incidents/INC-0031/observations/IP-019/merge-preview": () => ({
        ...PREVIEW,
        survivor: {
          ...SURVIVOR,
          source_import: {
            code: "IM-007",
            author: "s.patel",
            author_kind: "human",
            review_state: "accepted",
          },
        },
        absorbed: {
          ...ABSORBED,
          source_import: {
            code: "IM-009",
            author: "agent:edr-import",
            author_kind: "agent",
            review_state: "proposed",
          },
        },
      }),
    });
    renderAt(URL);

    const row = (await screen.findByRole("rowheader", { name: "Source Import" })).closest("tr");
    if (!row) throw new Error("no row");
    const cells = within(row).getAllByRole("cell");
    expect(cells[0]).toHaveTextContent("IM-007 by s.patel accepted");
    expect(cells[1]).toHaveTextContent("IM-009 by agent:edr-import proposed");
  });

  it("says none for records no Import created", async () => {
    serve();
    renderAt(URL);

    const row = (await screen.findByRole("rowheader", { name: "Source Import" })).closest("tr");
    if (!row) throw new Error("no row");
    expect(within(row).getAllByText("none")).toHaveLength(2);
  });

  it("warns that moved claims stay proposed, naming them and their Authors", async () => {
    serve({
      "GET /incidents/INC-0031/observations/IP-019/merge-preview": () => ({
        ...PREVIEW,
        proposed: [
          { code: "RL-042", author: "agent:edr-import", author_kind: "agent" },
          { code: "RL-043", author: "agent:edr-import", author_kind: "agent" },
        ],
      }),
    });
    renderAt(URL);
    const aside = await screen.findByRole("complementary", { name: "What moves" });
    expect(within(aside).getByText("Moved claims stay proposed.")).toBeVisible();
    expect(within(aside).getByText(/RL-042, RL-043/)).toBeVisible();
    expect(within(aside).getByText(/agent:edr-import/)).toBeVisible();
  });

  it("says which children already exist on the survivor and merge into it", async () => {
    serve({
      "GET /incidents/INC-0031/observations/IP-019/merge-preview": () => ({
        ...PREVIEW,
        moves: [
          {
            name: "references",
            label: "Services and Files on the Host",
            count: 2,
            collisions: [{ absorbed: "SV-001", survivor: "SV-003" }],
          },
        ],
      }),
    });
    renderAt(URL);
    const aside = await screen.findByRole("complementary", { name: "What moves" });
    expect(
      within(aside).getByText(/SV-001 already exists on IP-014 as SV-003 and merges into it/),
    ).toBeVisible();
  });

  it("shows no proposed warning when nothing proposed moves", async () => {
    serve();
    renderAt(URL);
    const aside = await screen.findByRole("complementary", { name: "What moves" });
    expect(within(aside).queryByText("Moved claims stay proposed.")).toBeNull();
  });

  it("compares the two records, the conflicts and what moves", async () => {
    serve();
    renderAt(URL);
    expect(
      await screen.findByRole("heading", { name: "IP-019 is the same as IP-014", level: 1 }),
    ).toBeVisible();
    const steps = within(screen.getByRole("navigation", { name: "Merge steps" }));
    expect(steps.getByText(/1 Compare/)).toBeVisible();
    expect(steps.getByText("(current)")).toBeVisible();

    const table = screen.getByRole("table", { name: "Compare IP-014 and IP-019" });
    expect(within(table).getByText("IP-014 survives")).toBeVisible();
    expect(within(table).getByText("IP-019 absorbed")).toBeVisible();
    expect(within(table).getByText(/RL-034/)).toBeVisible();
    expect(within(table).getByText(/RL-042/)).toBeVisible();
    const verdicts = within(table).getByRole("row", { name: /Verdicts/ });
    expect(await within(verdicts).findByText("VD-006")).toBeVisible();
    expect(within(verdicts).getByText("none")).toBeVisible();
    const events = within(await within(table).findByRole("row", { name: /^Events/ }));
    expect(await events.findByText("3")).toBeVisible();
    expect(events.getByText(/2 linked to IP-019/)).toBeVisible();
    expect(events.getByText("EVT-104")).toBeVisible();

    const group = screen.getByRole("radiogroup", { name: "Keep Address" });
    expect(within(group).getByRole("radio", { name: "IP-014 value" })).toBeChecked();
    expect(within(group).queryByRole("radio", { name: "Keep both" })).toBeNull();

    const aside = screen.getByRole("complementary", { name: "What moves" });
    expect(
      within(aside).getByText(/4 Relationships, 1 Verdict and 2 Citations move to IP-014/),
    ).toBeVisible();
    expect(within(aside).getByText(/IP-019 becomes a tombstone/)).toBeVisible();
    expect(within(aside).getByText("Merge is reversible and audited.")).toBeVisible();
  });

  it("offers Keep both for free text only", async () => {
    serve({
      "GET /incidents/INC-0031/observations/HO-002/merge-preview": () => ({
        survivor: HOST,
        absorbed: HOST_B,
        fields: [
          { field: "name", survivor: "fs-fin-01", absorbed: "fs-fin-01", state: "identical" },
          { field: "os", survivor: "Windows 2019", absorbed: "Windows 2022", state: "conflict" },
        ],
        moves: [],
        proposed: [],
      }),
      "GET /incidents/INC-0031/observations/HO-001": () => ({
        ...HOST,
        outgoing: [],
        incoming: [],
        citations: [],
      }),
      "GET /incidents/INC-0031/observations/HO-002": () => ({
        ...HOST_B,
        outgoing: [],
        incoming: [],
        citations: [],
      }),
    });
    renderAt("/incidents/INC-0031/observations/HO-002/merge?into=HO-001");
    const group = await screen.findByRole("radiogroup", { name: "Keep Os" });
    expect(within(group).getByRole("radio", { name: "Keep both" })).toBeVisible();
  });

  it("cites Evidence, then merges and reports the outcome", async () => {
    const api = serve({
      "POST /incidents/INC-0031/observations/IP-019/merge": () => reply(201, MERGED),
    });
    renderAt(URL);
    await screen.findByRole("heading", { name: "IP-019 is the same as IP-014" });
    await userEvent.click(screen.getByRole("radio", { name: "IP-019 value" }));
    await userEvent.click(screen.getByRole("button", { name: "Continue to Cite" }));

    expect(
      await screen.findByRole("heading", { name: "Cite the duplicate-of Relationship" }),
    ).toBeVisible();
    expect(screen.getByText("supports")).toBeVisible();
    await userEvent.selectOptions(screen.getByLabelText("Evidence"), "EV-031");
    await userEvent.type(screen.getByLabelText("Locator"), "record 40218");
    await userEvent.type(screen.getByLabelText("Excerpt"), "NetworkConnect SourceIp=10.20.4.11");
    await userEvent.click(screen.getByRole("button", { name: "Merge into IP-014" }));

    await waitFor(() =>
      expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
        into: "IP-014",
        resolutions: { address: "absorbed" },
        citations: [
          {
            evidence: "EV-031",
            stance: "supports",
            locator: "record 40218",
            excerpt: "NetworkConnect SourceIp=10.20.4.11",
          },
        ],
      }),
    );
    expect(await screen.findByText(/RL-046/)).toBeVisible();
    expect(screen.getByRole("link", { name: "IP-014" })).toBeVisible();
  });

  it("can go back to Compare and adds more Citations", async () => {
    serve();
    renderAt(URL);
    await userEvent.click(await screen.findByRole("button", { name: "Continue to Cite" }));
    await userEvent.click(screen.getByRole("button", { name: "Add Citation" }));
    expect(screen.getAllByLabelText("Evidence")).toHaveLength(2);
    await userEvent.click(screen.getByRole("button", { name: "Back to Compare" }));
    expect(
      screen.queryByRole("heading", { name: "Cite the duplicate-of Relationship" }),
    ).toBeNull();
  });

  it("will not merge without Evidence and shows the API's refusal", async () => {
    serve({
      "POST /incidents/INC-0031/observations/IP-019/merge": () =>
        reply(409, { detail: "Already recorded in this Incident as IP-014" }),
    });
    renderAt(URL);
    await userEvent.click(await screen.findByRole("button", { name: "Continue to Cite" }));
    const merge = screen.getByRole("button", { name: "Merge into IP-014" });
    expect(merge).toBeDisabled();
    await userEvent.selectOptions(screen.getByLabelText("Evidence"), "EV-014");
    await userEvent.click(merge);
    expect(await screen.findByRole("alert")).toHaveTextContent("Already recorded");
  });
});
