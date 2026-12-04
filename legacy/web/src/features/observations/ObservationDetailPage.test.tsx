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

const IP = { code: "IP-014", kind: "ip_address", name: "10.20.4.11" } as const;
const FILE = { code: "FI-021", kind: "file", name: "rclone.exe" } as const;

const DETAIL: Schemas["ObservationDetail"] = {
  ...observation({ relationships: 3 }),
  citations: [],
  outgoing: [
    relationship({
      code: "RL-040",
      type: "found-on",
      source: { code: "HO-003", kind: "host", name: "fs-fin-01" },
      target: FILE,
      confidence: 20,
      confidence_label: "low",
      stop_time: "2026-11-28T03:52:00Z",
      start_time: "2026-11-28T03:05:00Z",
    }),
  ],
  incoming: [
    relationship({
      citations: [
        {
          id: "c1",
          evidence: "EV-031",
          evidence_title: "Sysmon export",
          stance: "supports",
          locator: "record 18842",
          excerpt: "",
          cited_by: "m.arden",
          cited_at: "2026-11-28T02:50:00Z",
          restricted: false,
        },
      ],
    }),
  ],
};

const TYPES = [
  { name: "found-on", description: "", pairs: [["file", "host"]] },
  { name: "related-to", description: "", pairs: null },
];

function serve(role: Schemas["Role"] = "analyst", extra: Parameters<typeof fakeApi>[0] = {}) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/observations/HO-003": () => DETAIL,
    "GET /incidents/INC-0031/verdicts": () => [],
    "GET /incidents/INC-0031/observations": () => [
      observation(),
      observation(IP),
      observation(FILE),
    ],
    "GET /incidents/INC-0031/relationship-types": () => TYPES,
    "GET /incidents/INC-0031/clock-skews": () => [],
    "GET /incidents/INC-0031/observations/HO-003/merges": () => [],
    "GET /incidents/INC-0031/observations/HO-003/history": () => ({
      total: 0,
      entries: [],
      next_cursor: null,
    }),
    "GET /incidents/INC-0031/timeline": () => ({ events: [] }),
    "GET /incidents/INC-0031/evidence": () => [
      evidence({ code: "EV-031", title: "Sysmon export" }),
    ],
    ...extra,
  });
}

describe("SCR-OBS-DETAIL Observation record", () => {
  it("shows the record, its attributes and Relationships grouped by direction", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003");

    expect(
      await screen.findByRole("heading", { name: "HO-003 fs-fin-01", level: 1 }),
    ).toBeVisible();
    expect(screen.getByText("Windows Server 2019")).toBeVisible();
    const table = screen.getByRole("table", { name: "Relationships of HO-003" });
    const rows = within(table).getAllByRole("row");
    expect(rows.map((r) => r.textContent)).toEqual([
      "CodeTypeOther recordTime range (UTC)ConfidenceReview StateCitations",
      "Outgoing from HO-0031",
      "RL-040found-onFI-021 rclone.exe2026-11-28 03:05 → 03:52lowaccepted0",
      "Incoming to HO-0031",
      "RL-034assigned-toIP-014 10.20.4.112026-11-01 00:00 → nowhighaccepted1",
    ]);
    expect(within(table).getByRole("link", { name: "FI-021" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/FI-021",
    );
  });

  it("marks a proposed Relationship, names its agent Author and links to Review", async () => {
    const proposed = relationship({
      code: "RL-038",
      type: "communicates-with",
      source: { code: "HO-003", kind: "host", name: "fs-fin-01" },
      target: { code: "IP-012", kind: "ip_address", name: "185.220.101.47" },
      created_by: "agent:triage-bot",
      author_kind: "agent",
      review_state: "proposed",
    });
    serve("analyst", {
      "GET /incidents/INC-0031/observations/HO-003": () => ({
        ...DETAIL,
        outgoing: [proposed],
      }),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");

    const table = await screen.findByRole("table", { name: "Relationships of HO-003" });
    const row = within(table).getByRole("row", { name: /RL-038/ });
    expect(row).toHaveClass("is-proposed");
    expect(within(row).getByText("proposed")).toHaveClass("review--proposed");
    expect(within(row).getByText("agent:triage-bot")).toBeVisible();
    expect(screen.getByText("1 Relationship is proposed.")).toBeVisible();
    expect(screen.getByRole("link", { name: "Review RL-038" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/review",
    );
    const graph = screen.getByRole("img", { name: /One-hop graph around HO-003/ });
    expect(graph.querySelector(".g-edge.proposed")).not.toBeNull();
  });

  it("shows no proposed callout when every Relationship is accepted", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003");
    await screen.findByRole("table", { name: "Relationships of HO-003" });
    expect(screen.queryByText(/is proposed\./)).toBeNull();
  });

  it("draws the one-hop local graph with each neighbour and edge label", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003");
    const graph = await screen.findByRole("img", { name: /One-hop graph around HO-003/ });
    expect(graph).toHaveTextContent("IP-014");
    expect(graph).toHaveTextContent("FI-021");
    expect(graph).toHaveTextContent("found-on");
  });

  it("lists Citations of its Relationships with Stance and locator", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("link", { name: /Citations/ }));
    const table = screen.getByRole("table", { name: /Citations for the Relationships/ });
    expect(within(table).getByRole("link", { name: "EV-031" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-031",
    );
    expect(within(table).getByText("record 18842")).toBeVisible();
    expect(within(table).getByText("supports")).toBeVisible();
  });

  it("shows this record's history with readable actions, changed fields and load more", async () => {
    const pages = [
      {
        total: 3,
        next_cursor: 7,
        entries: [
          {
            id: 9,
            occurred_at: "2026-12-02T17:09:00Z",
            author: "j.okafor",
            subject: "Observation HO-003",
            action: "edited",
            changes: [{ field: "os", before: "Windows 2019", after: "Windows 2022" }],
          },
          {
            id: 8,
            occurred_at: "2026-12-02T17:08:00Z",
            author: "m.arden",
            subject: "Relationship RL-040",
            action: "created",
            changes: [],
          },
        ],
      },
      {
        total: 3,
        next_cursor: null,
        entries: [
          {
            id: 7,
            occurred_at: "2026-12-02T17:00:00Z",
            author: "m.arden",
            subject: "Observation HO-003",
            action: "created",
            changes: [],
          },
        ],
      },
    ];
    const api = serve("analyst", {
      "GET /incidents/INC-0031/observations/HO-003/history": ({ url }) =>
        url.searchParams.get("cursor") === "7" ? pages[1] : pages[0],
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    const tab = await screen.findByRole("link", { name: /History/ });
    expect(await within(tab).findByText("3")).toBeVisible();
    await userEvent.click(tab);
    const table = await screen.findByRole("table", { name: "History of HO-003" });
    expect(within(table).getByText("Relationship RL-040")).toBeVisible();
    expect(within(table).getByText(/Windows 2019/)).toBeVisible();
    expect(within(table).getByText(/Windows 2022/)).toBeVisible();
    expect(within(table).getAllByRole("row")).toHaveLength(3);
    await userEvent.click(screen.getByRole("button", { name: "Load more" }));
    await waitFor(() => expect(within(table).getAllByRole("row")).toHaveLength(4));
    expect(screen.queryByRole("button", { name: "Load more" })).toBeNull();
    expect(api.calls.some((c) => c.path.endsWith("/history"))).toBe(true);
  });

  it("lists the Events linked to this record on an Events tab", async () => {
    serve("analyst", {
      "GET /incidents/INC-0031/timeline": ({ url }) => {
        expect(url.searchParams.get("observation")).toBe("HO-003");
        return {
          events: [
            {
              code: "EVT-104",
              kind: "observed",
              description: "rclone started",
              time: "2026-11-28T02:48:00Z",
              review_state: "proposed",
              citation_count: 2,
            },
            {
              code: "EVT-105",
              kind: "observed",
              description: "Share enumerated",
              time: "2026-11-28T02:50:00Z",
              review_state: "accepted",
              citation_count: 0,
            },
          ],
        };
      },
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    const tab = await screen.findByRole("link", { name: /Events/ });
    expect(await within(tab).findByText("2")).toBeVisible();
    await userEvent.click(tab);
    const table = await screen.findByRole("table", { name: "Events of HO-003" });
    expect(within(table).getByText("EVT-104")).toBeVisible();
    expect(within(table).getByText("rclone started")).toBeVisible();
    expect(within(table).getByText("proposed")).toHaveClass("review--proposed");
  });

  it("adds a Relationship pointing the right way and with a confidence", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/relationships": () => reply(201, relationship()),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("button", { name: "Add Relationship" }));
    const form = screen.getByRole("form", { name: "Add Relationship" });
    await userEvent.type(within(form).getByLabelText("Other record"), "FI-021");
    await userEvent.selectOptions(within(form).getByLabelText("Type"), "found-on");
    await userEvent.click(within(form).getByRole("radio", { name: "med" }));
    await userEvent.click(within(form).getByRole("button", { name: "Add Relationship" }));

    await waitFor(() =>
      expect(api.calls.find((c) => c.method === "POST")?.body).toMatchObject({
        type: "found-on",
        source: "FI-021",
        target: "HO-003",
        confidence: 50,
      }),
    );
  });

  it("edits attributes, sending only what changed", async () => {
    const api = serve("analyst", {
      "PATCH /incidents/INC-0031/observations/HO-003": () => observation(),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("button", { name: "Edit" }));
    const os = screen.getByLabelText("Operating system");
    await userEvent.clear(os);
    await userEvent.type(os, "Windows Server 2022");
    await userEvent.click(screen.getByRole("button", { name: "Save changes" }));
    await waitFor(() =>
      expect(api.calls.find((c) => c.method === "PATCH")?.body).toEqual({
        os: "Windows Server 2022",
      }),
    );
  });

  it("gives Viewers no Edit or Add Relationship", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/observations/HO-003");
    await screen.findByRole("heading", { name: /fs-fin-01/ });
    expect(screen.queryByRole("button", { name: "Edit" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Add Relationship" })).toBeNull();
  });

  it("explains an Observation that is not found", async () => {
    serve("analyst", {
      "GET /incidents/INC-0031/observations/HO-003": () =>
        reply(404, { detail: "Observation not found" }),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    expect(await screen.findByRole("alert")).toHaveTextContent("Observation not found");
  });

  it("links to the Merge flow for Analysts only", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/observations/HO-003");
    expect(await screen.findByRole("link", { name: "Merge" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/HO-003/merge",
    );
  });

  it("gives Viewers no Merge link", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/observations/HO-003");
    await screen.findByRole("heading", { name: /fs-fin-01/ });
    expect(screen.queryByRole("link", { name: "Merge" })).toBeNull();
  });

  it("shows a Merge tombstone with a pointer to the survivor and no editing", async () => {
    serve("analyst", {
      "GET /incidents/INC-0031/observations/HO-003": () => ({
        ...DETAIL,
        merged_into: "HO-009",
      }),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    const note = await screen.findByRole("status", { name: "Merged" });
    expect(within(note).getByRole("link", { name: "HO-009" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/HO-009",
    );
    expect(screen.queryByRole("button", { name: "Edit" })).toBeNull();
    expect(screen.queryByRole("link", { name: "Merge" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Add Relationship" })).toBeNull();
  });

  it("lists Merges in History and unmerges an active one", async () => {
    const record = {
      id: "m1",
      survivor: "HO-003",
      absorbed: "HO-009",
      duplicate_of: "RL-046",
      merged_by: "m.arden",
      merged_at: "2026-12-02T18:00:00Z",
      reversed: false,
      reversed_by: null,
      reversed_at: null,
    };
    const api = serve("analyst", {
      "GET /incidents/INC-0031/observations/HO-003/merges": () => [record],
      "POST /incidents/INC-0031/merges/m1/reverse": () => ({ ...record, reversed: true }),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("link", { name: /History/ }));
    const table = await screen.findByRole("table", { name: "Merges of HO-003" });
    expect(within(table).getByText(/HO-009 into HO-003/)).toBeVisible();
    await userEvent.click(within(table).getByRole("button", { name: "Unmerge HO-009" }));
    await waitFor(() =>
      expect(api.calls.some((c) => c.method === "POST" && c.path.endsWith("/m1/reverse"))).toBe(
        true,
      ),
    );
  });
});

const VERDICT: Schemas["VerdictOut"] = {
  code: "VD-006",
  observation: "HO-003",
  observation_name: "fs-fin-01",
  verdict: "malicious",
  confidence: 85,
  confidence_label: "high",
  review_state: "proposed",
  created_by: "agent:triage-bot",
  created_by_agent: true,
  created_at: "2026-12-02T10:00:00Z",
  citations: [
    {
      id: "c9",
      evidence: "EV-030",
      evidence_title: "rclone.exe collected copy",
      stance: "supports",
      locator: "sha256 5e2b9c",
      excerpt: "",
      cited_by: "agent:triage-bot",
      cited_at: "2026-12-02T10:00:00Z",
      restricted: false,
    },
  ],
};

describe("SCR-OBS-DETAIL Verdict", () => {
  it("says when there is no Verdict yet", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003");
    expect(await screen.findByText("No Verdict on this Host yet.")).toBeVisible();
    expect(screen.getByRole("button", { name: "Add Verdict" })).toBeVisible();
  });

  it("lists Verdicts with Review State, Confidence and Author", async () => {
    serve("analyst", { "GET /incidents/INC-0031/verdicts": () => [VERDICT] });
    renderAt("/incidents/INC-0031/observations/HO-003");
    const view = within(await screen.findByRole("region", { name: "Verdict" }));
    expect(await view.findByText("VD-006")).toBeVisible();
    expect(view.getByText("malicious")).toBeVisible();
    expect(view.getByText("proposed")).toBeVisible();
    expect(view.getByText("high")).toBeVisible();
    expect(view.getByText(/agent:triage-bot/)).toBeVisible();
    expect(view.getByRole("link", { name: "EV-030" })).toBeVisible();
  });

  it("hides Add Verdict from a Viewer", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/observations/HO-003");
    await screen.findByText("No Verdict on this Host yet.");
    expect(screen.queryByRole("button", { name: "Add Verdict" })).toBeNull();
  });

  it("adds a Verdict with a supporting Citation", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/observations/HO-003/verdicts": () => reply(201, VERDICT),
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("button", { name: "Add Verdict" }));
    const form = await screen.findByRole("form", { name: "Add Verdict" });
    const view = within(form);
    await userEvent.click(view.getByRole("button", { name: "Add Verdict" }));
    expect(await view.findByRole("alert")).toHaveTextContent("at least one supporting Citation");

    await userEvent.click(view.getByRole("radio", { name: "suspicious" }));
    await userEvent.click(view.getByRole("radio", { name: "med" }));
    await userEvent.selectOptions(view.getByLabelText("Evidence"), "EV-031");
    await userEvent.type(view.getByLabelText("Locator"), "record 18842");
    expect(view.getByText(/1 added/)).toBeVisible();
    await userEvent.click(view.getByRole("button", { name: "Add Verdict" }));

    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      verdict: "suspicious",
      confidence: 50,
      citations: [{ evidence: "EV-031", stance: "supports", locator: "record 18842", excerpt: "" }],
    });
  });

  it("mentions an agent's proposed Verdict in the form", async () => {
    serve("analyst", { "GET /incidents/INC-0031/verdicts": () => [VERDICT] });
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("button", { name: "Add Verdict" }));
    expect(await screen.findByText(/has a/)).toHaveTextContent(
      "agent:triage-bot has a proposed malicious Verdict on HO-003.",
    );
  });
});

describe("SCR-OBS-DETAIL Threat Actor", () => {
  it("shows its attributed-to links and the new kind's attributes", async () => {
    const ta = observation({
      code: "TA-001",
      kind: "threat_actor",
      name: "Unidentified Threat Actor",
      attributes: { name: "Unidentified Threat Actor", threat_actor_types: ["criminal", "spy"] },
    });
    serve("analyst", {
      "GET /incidents/INC-0031/observations/TA-001": () => ({
        ...ta,
        citations: [],
        outgoing: [],
        incoming: [],
      }),
      "GET /incidents/INC-0031/reference-links": () => [
        {
          code: "RL-045",
          type: "attributed-to",
          source_type: "observation",
          source: "TA-001",
          source_name: "x",
          reference: {
            code: "REF-IS-03",
            kind: "intrusion_set",
            name: "Grey Heron",
            external_id: null,
          },
          confidence: 15,
          confidence_label: "low",
          description: "",
          review_state: "proposed",
          created_by: "m.arden",
          created_at: "2026-12-02T10:00:00Z",
          citations: [],
        },
      ],
    });
    renderAt("/incidents/INC-0031/observations/TA-001");
    expect(await screen.findByText("criminal, spy")).toBeVisible();
    const view = within(screen.getByRole("region", { name: "Attribution" }));
    expect(await view.findByText("RL-045")).toBeVisible();
    expect(view.getByText("Grey Heron")).toBeVisible();
    expect(view.getByText("proposed")).toBeVisible();
  });
});
