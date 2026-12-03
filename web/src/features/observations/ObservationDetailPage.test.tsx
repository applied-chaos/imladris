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
    "GET /incidents/INC-0031/observations": () => [
      observation(),
      observation(IP),
      observation(FILE),
    ],
    "GET /incidents/INC-0031/relationship-types": () => TYPES,
    "GET /incidents/INC-0031/clock-skews": () => [],
    "GET /incidents/INC-0031/observations/HO-003/merges": () => [],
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
    const row = within(table).getByText("RL-038").closest("tr") as HTMLElement;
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

  it("shows this record's history from the audit log", async () => {
    serve("analyst", {
      "GET /incidents/INC-0031/audit": () => [
        {
          occurred_at: "2026-12-02T17:08:00Z",
          author: "m.arden",
          entity_type: "observation",
          action: "update",
          before: null,
          after: { code: "HO-003" },
        },
        {
          occurred_at: "2026-12-02T17:09:00Z",
          author: "j.okafor",
          entity_type: "observation",
          action: "update",
          before: null,
          after: { code: "IP-014" },
        },
      ],
    });
    renderAt("/incidents/INC-0031/observations/HO-003");
    await userEvent.click(await screen.findByRole("link", { name: /History/ }));
    const table = await screen.findByRole("table", { name: "History of HO-003" });
    expect(within(table).getAllByRole("row")).toHaveLength(2);
    expect(within(table).getByText("m.arden")).toBeVisible();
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
      "GET /incidents/INC-0031/audit": () => [],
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
