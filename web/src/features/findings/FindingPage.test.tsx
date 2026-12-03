import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import type { Schemas } from "../../app/http";
import {
  closestOf,
  eventOut,
  evidence,
  fakeApi,
  finding,
  incident,
  nth,
  relationship,
  renderAt,
  reply,
  restrictedEvidence,
} from "../../test/harness";
import type { FindingDetail } from "./api";

type Node = Schemas["SupportNode"];
const ev = (code: string, label: string, end: Node["end"] = "evidence"): Node => ({
  code,
  kind: "evidence",
  label,
  counted: true,
  end,
  children: [],
});

const citation = (over: Partial<Schemas["FindingCitationOut"]>): Schemas["FindingCitationOut"] => ({
  id: "c1",
  target: "EV-014",
  kind: "evidence",
  stance: "supports",
  label: "vpn-auth.log",
  note: "vpn-auth.log",
  locator: "lines 2211–2240",
  excerpt: "2026-11-28T02:13:07Z ACCEPT user=svc_backup src=185.220.101.47",
  sha256: `9f3c4b${"0".repeat(54)}e21a`,
  restricted: false,
  cited_by: "j.okafor",
  cited_at: "2026-12-02T10:00:00Z",
  review_state: "accepted",
  author: "j.okafor",
  author_kind: "human",
  ...over,
});

const SUPPORTED: FindingDetail = finding({
  narrative: "The Threat Actor authenticated to the VPN as svc_backup.",
  citations: [
    citation({}),
    citation({
      id: "c3",
      target: "RL-033",
      kind: "relationship",
      label: "185.220.101.47 authenticated-as svc_backup",
      note: "cites EV-014, EV-019",
      locator: "",
      excerpt: "",
      sha256: null,
      cited_by: "m.arden",
    }),
    citation({
      id: "c5",
      target: "EV-022",
      stance: "refutes",
      label: "helpdesk-export.csv",
      locator: "row 88",
      excerpt: "svc_backup · password rotated",
      sha256: `4be019${"0".repeat(54)}77c2`,
      cited_by: "m.arden",
    }),
  ],
  cited_by: [{ code: "FD-020", statement: "Lateral movement followed", stance: "supports" }],
  history: [
    {
      occurred_at: "2026-12-02T23:41:00Z",
      author: "j.okafor",
      action: "update",
      entity: "Finding",
    },
    {
      occurred_at: "2026-12-02T10:00:00Z",
      author: "j.okafor",
      action: "create",
      entity: "Citation",
    },
  ],
  support: {
    state: "supported",
    supported: true,
    refuted: false,
    counted_links: 2,
    problems: [],
    refuted_by: [{ code: "EV-022", kind: "evidence", label: "helpdesk-export.csv" }],
    tree: {
      code: "FD-007",
      kind: "finding",
      label: "Initial access via svc_backup after a spray",
      counted: true,
      end: null,
      children: [
        ev("EV-014", "vpn-auth.log"),
        {
          code: "RL-033",
          kind: "relationship",
          label: "IP authenticated-as UA",
          counted: true,
          end: null,
          children: [ev("EV-014", "vpn-auth.log"), ev("EV-019", "entra-signins.json")],
        },
      ],
    },
  },
});

const UNSUPPORTED: FindingDetail = finding({
  code: "FD-009",
  statement: "Data was exfiltrated with rclone",
  confidence: 50,
  confidence_label: "med",
  state: "unsupported",
  supported: false,
  problems: ["no_evidence", "cycle"],
  citations: [
    citation({
      id: "u1",
      target: "RL-038",
      kind: "relationship",
      label: "fs-fin-01 communicates-with 185.220.101.47",
      note: "cites no Evidence",
      locator: "",
      excerpt: "",
      sha256: null,
    }),
  ],
  support: {
    state: "unsupported",
    supported: false,
    refuted: false,
    counted_links: 1,
    problems: [
      {
        kind: "no_evidence",
        path: ["FD-009", "RL-038"],
        detail: "no Evidence: RL-038 cites none that supports it",
      },
      {
        kind: "cycle",
        path: ["FD-009", "FD-012", "FD-009"],
        detail: "cycle: FD-009 → FD-012 → FD-009",
      },
    ],
    refuted_by: [],
    tree: {
      code: "FD-009",
      kind: "finding",
      label: "Data was exfiltrated",
      counted: true,
      end: null,
      children: [
        {
          code: "RL-038",
          kind: "relationship",
          label: "fs-fin-01 communicates-with 185.220.101.47",
          counted: true,
          end: "no_evidence",
          children: [],
        },
      ],
    },
  },
});

const WITH_PROPOSED: FindingDetail = finding({
  ...UNSUPPORTED,
  support: {
    ...UNSUPPORTED.support,
    problems: [
      {
        kind: "no_evidence",
        path: ["FD-009", "EVT-113"],
        detail: "no Evidence: EVT-113 cites none",
      },
      {
        kind: "proposed",
        path: ["FD-009", "RL-038"],
        detail: "proposed link: RL-038, not counted until accepted",
      },
    ],
    tree: {
      ...UNSUPPORTED.support.tree,
      children: [
        {
          code: "EVT-113",
          kind: "event",
          label: "4.2 GB outbound",
          counted: true,
          end: "no_evidence",
          children: [],
        },
        {
          code: "RL-038",
          kind: "relationship",
          label: "HO-003 communicates-with IP-012",
          counted: false,
          end: "proposed",
          children: [],
        },
      ],
    },
  },
});

const REFUTED: FindingDetail = finding({
  code: "FD-011",
  statement: "Initial access exploited CVE-2024-3400",
  state: "refuted",
  citations: [
    citation({ id: "r1", target: "EV-033", stance: "refutes", label: "patch history" }),
    citation({ id: "r2", target: "EV-014" }),
  ],
  support: {
    state: "refuted",
    supported: true,
    refuted: true,
    counted_links: 1,
    problems: [],
    refuted_by: [{ code: "EV-033", kind: "evidence", label: "patch history" }],
    tree: {
      code: "FD-011",
      kind: "finding",
      label: "CVE",
      counted: true,
      end: null,
      children: [ev("EV-014", "vpn-auth.log")],
    },
  },
});

function serve(
  detail: FindingDetail,
  role: Schemas["Role"] = "analyst",
  extra: Record<string, () => unknown> = {},
) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    [`GET /incidents/INC-0031/findings/${detail.code}`]: () => detail,
    "GET /incidents/INC-0031/evidence/EV-014": () =>
      evidence({ source_system: "fw-edge-02 syslog export", custody_entries: 3 }),
    ...extra,
  });
}

const at = (code: string) => `/incidents/INC-0031/findings/${code}`;

describe("SCR-FD-SUPPORTED Finding: Supported, with support chain", () => {
  it("shows the statement, facts, narrative and the refuting Citation callout", async () => {
    serve(SUPPORTED);
    renderAt(at("FD-007"));

    expect(
      await screen.findByRole("heading", {
        level: 1,
        name: /FD-007 Initial access was via the VPN account svc_backup/,
      }),
    ).toBeVisible();
    const facts = closestOf(screen.getByText("Support"), "dl");
    expect(within(facts).getByText("Supported")).toBeVisible();
    expect(within(facts).getByText("high")).toBeVisible();
    expect(within(facts).getByText("j.okafor")).toBeVisible();
    expect(within(facts).getByText("accepted")).toBeVisible();
    expect(within(facts).getByText("2026-12-02 23:41 UTC")).toBeVisible();
    expect(screen.getByText(/The Threat Actor authenticated/)).toBeVisible();
    expect(screen.getByText("1 Citation refutes this Finding.")).toBeVisible();
    expect(screen.getByText(/Supported still holds/)).toBeVisible();
  });

  it("lists Citations of Evidence and Relationships with stance, locator, excerpt and hash", async () => {
    serve(SUPPORTED);
    renderAt(at("FD-007"));

    await screen.findByRole("heading", { level: 1 });
    expect(screen.getByRole("link", { name: /^Citations/ })).toHaveTextContent("3");
    const rows = within(screen.getByRole("table", { name: "Citations" })).getAllByRole("row");
    const [evidenceRow, relRow, refuteRow] = rows
      .slice(1)
      .map((r) => within(r).getAllByRole("cell"));
    expect(evidenceRow?.[0]).toHaveTextContent("EV-014");
    expect(evidenceRow?.[1]).toHaveTextContent("supports");
    expect(evidenceRow?.[2]).toHaveTextContent("vpn-auth.log lines 2211–2240");
    expect(evidenceRow?.[2]).toHaveTextContent("ACCEPT user=svc_backup");
    expect(within(nth(evidenceRow, 2)).getByRole("link", { name: "vpn-auth.log" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-014",
    );
    expect(evidenceRow?.[3]).toHaveTextContent("accepted");
    expect(evidenceRow?.[4]).toHaveTextContent("j.okafor");
    expect(evidenceRow?.[5]).toHaveTextContent("9f3c4b…e21a");
    expect(relRow?.[0]).toHaveTextContent("RL-033");
    expect(relRow?.[2]).toHaveTextContent("185.220.101.47 authenticated-as svc_backup");
    expect(relRow?.[2]).toHaveTextContent("cites EV-014, EV-019");
    expect(relRow?.[5]).toHaveTextContent("via Evidence");
    expect(refuteRow?.[1]).toHaveTextContent("refutes");
  });

  it("draws the support chain and the refutes group beside it", async () => {
    serve(SUPPORTED);
    renderAt(at("FD-007"));

    const aside = closestOf(await screen.findByRole("heading", { name: "Support chain" }), "aside");
    expect(
      within(aside).getByText("Supported: 2 counted chains, all end in Evidence"),
    ).toBeVisible();
    expect(within(aside).getAllByText("ends in Evidence")).toHaveLength(3);
    expect(within(aside).getByText("refutes: helpdesk-export.csv")).toBeVisible();
    expect(within(aside).getByText("How support works", { selector: "summary" })).toBeVisible();
  });

  it("shows the selected Evidence with its custody in the panel", async () => {
    serve(SUPPORTED);
    renderAt(at("FD-007"));

    const panel = closestOf(await screen.findByText("selected"), ".panel");
    expect(await within(panel).findByText(/3 entries/)).toBeVisible();
    expect(within(panel).getByText("fw-edge-02 syslog export")).toBeVisible();
    expect(within(panel).getByRole("link", { name: "view Chain of Custody" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-014",
    );
  });

  it("switches to Cited by and History", async () => {
    serve(SUPPORTED);
    renderAt(at("FD-007"));
    await screen.findByRole("heading", { level: 1 });

    await userEvent.click(screen.getByRole("link", { name: /^Cited by/ }));
    expect(screen.getByRole("link", { name: "FD-020" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/findings/FD-020",
    );
    await userEvent.click(screen.getByRole("link", { name: /^History/ }));
    const rows = screen.getAllByRole("row");
    expect(rows[1]).toHaveTextContent("2026-12-02 23:41 UTC");
    expect(rows[2]).toHaveTextContent("Citation");
  });
});

describe("SCR-FD-UNSUPPORTED Finding: Unsupported, with broken chains listed", () => {
  it("lists every broken chain with its reason", async () => {
    serve(UNSUPPORTED);
    renderAt(at("FD-009"));

    expect(await screen.findByText("Unsupported: 2 chains do not end in Evidence.")).toBeVisible();
    const [first, second] = screen.getAllByRole("listitem").filter((li) => li.closest("ol.chain"));
    expect(first).toHaveTextContent("FD-009 → RL-038 → no Evidence");
    expect(first).toHaveTextContent("no Evidence: RL-038 cites none that supports it");
    expect(second).toHaveTextContent("Cycle: FD-009 → FD-012 → FD-009");
    const aside = closestOf(screen.getByRole("heading", { name: "Support chain" }), "aside");
    expect(within(aside).getByText("Unsupported: 0 of 1 chains end in Evidence")).toBeVisible();
    expect(within(aside).getByText("no Evidence")).toBeVisible();
    expect(within(aside).getByText("No Citation refutes FD-009.")).toBeVisible();
    const rows = within(screen.getByRole("table", { name: "Citations" })).getAllByRole("row");
    expect(rows[1]).toHaveTextContent("cites no Evidence");
  });
});

describe("SCR-FD-UNSUPPORTED proposed chains", () => {
  it("counts proposed chains in the panel and offers a Review button for them", async () => {
    const api = serve(WITH_PROPOSED);
    renderAt(at("FD-009"));

    const aside = closestOf(await screen.findByRole("heading", { name: "Support chain" }), "aside");
    expect(within(aside).getByText("Unsupported: 0 of 2 chains end in Evidence")).toBeVisible();
    expect(screen.getByRole("link", { name: "Review RL-038" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/review?claim=RL-038",
    );
    await userEvent.click(within(aside).getByRole("button", { name: /RL-038/ }));
    expect(await screen.findByText("selected")).toBeVisible();
    expect(api.calls.filter((c) => c.path.includes("/evidence"))).toEqual([]);
  });
});

describe("SCR-FD-REFUTED Finding: refuted by a Citation", () => {
  it("names the refuting Evidence and still lists the supporting Citation", async () => {
    serve(REFUTED);
    renderAt(at("FD-011"));

    expect(await screen.findByText("EV-033 refutes this Finding.")).toBeVisible();
    const facts = closestOf(screen.getByText("Support"), "dl");
    expect(within(facts).getByText("Refuted")).toBeVisible();
    expect(screen.getByRole("link", { name: /^Citations/ })).toHaveTextContent("2");
  });
});

describe("Finding actions", () => {
  it("adds a Citation to an Event", async () => {
    const api = serve(UNSUPPORTED, "analyst", {
      "GET /incidents/INC-0031/evidence": () => [],
      "GET /incidents/INC-0031/relationships": () => [],
      "GET /incidents/INC-0031/findings": () => ({
        items: [],
        counts: { all: 0, supported: 0, unsupported: 0, refuted: 0, cycle: 0 },
      }),
      "GET /incidents/INC-0031/timeline": () => ({
        total: 1,
        matched: 1,
        uncited: 0,
        columns: [],
        available_columns: [],
        events: [eventOut({ code: "EVT-007", description: "svc_backup logs on over SMB" })],
      }),
      "POST /incidents/INC-0031/findings/FD-009/citations": () =>
        reply(201, citation({ target: "EVT-007", kind: "event" })),
    });
    renderAt(at("FD-009"));

    await userEvent.click(await screen.findByRole("button", { name: "Add Citation" }));
    await userEvent.selectOptions(
      screen.getByLabelText("Cite"),
      await screen.findByRole("option", { name: "EVT-007 svc_backup logs on over SMB" }),
    );
    await userEvent.click(screen.getByRole("button", { name: "Save Citation" }));

    await screen.findByRole("button", { name: "Add Citation" });
    expect(api.calls.find((c) => c.method === "POST")?.body).toMatchObject({ target: "EVT-007" });
  });

  it("adds a Citation to Evidence, a Relationship or a Finding", async () => {
    const api = serve(UNSUPPORTED, "analyst", {
      "GET /incidents/INC-0031/evidence": () => [
        evidence({ code: "EV-031", title: "Sysmon export" }),
        restrictedEvidence({ code: "EV-027" }),
      ],
      "GET /incidents/INC-0031/relationships": () => [relationship()],
      "GET /incidents/INC-0031/findings": () => ({
        items: [],
        counts: { all: 0, supported: 0, unsupported: 0, refuted: 0, cycle: 0 },
      }),
      "POST /incidents/INC-0031/findings/FD-009/citations": () => reply(201, citation({})),
    });
    renderAt(at("FD-009"));

    await userEvent.click(await screen.findByRole("button", { name: "Add Citation" }));
    await userEvent.selectOptions(screen.getByLabelText("Cite"), "EV-031");
    await userEvent.click(screen.getByRole("radio", { name: "refutes" }));
    await userEvent.type(screen.getByLabelText("Locator"), "row 4");
    await userEvent.type(screen.getByLabelText("Excerpt"), "hotfix applied");
    expect(screen.getByRole("option", { name: "EV-027" })).toBeVisible();
    expect(screen.getByRole("option", { name: "RL-034 IP-014 assigned-to HO-003" })).toBeVisible();
    await userEvent.click(screen.getByRole("button", { name: "Save Citation" }));

    await screen.findByRole("button", { name: "Add Citation" });
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      target: "EV-031",
      stance: "refutes",
      locator: "row 4",
      excerpt: "hotfix applied",
    });
  });

  it("shows the API's reason when a Citation is refused", async () => {
    serve(UNSUPPORTED, "analyst", {
      "GET /incidents/INC-0031/evidence": () => [evidence({ code: "EV-031" })],
      "GET /incidents/INC-0031/relationships": () => [],
      "GET /incidents/INC-0031/findings": () => ({
        items: [],
        counts: { all: 0, supported: 0, unsupported: 0, refuted: 0, cycle: 0 },
      }),
      "POST /incidents/INC-0031/findings/FD-009/citations": () =>
        reply(409, { detail: "FD-009 already cites EV-031" }),
    });
    renderAt(at("FD-009"));
    await userEvent.click(await screen.findByRole("button", { name: "Add Citation" }));
    await userEvent.selectOptions(screen.getByLabelText("Cite"), "EV-031");
    await userEvent.click(screen.getByRole("button", { name: "Save Citation" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("FD-009 already cites EV-031");
  });

  it("withdraws a Citation", async () => {
    const api = serve(UNSUPPORTED, "analyst", {
      "DELETE /incidents/INC-0031/findings/FD-009/citations/u1": () => reply(204),
    });
    renderAt(at("FD-009"));
    await userEvent.click(await screen.findByRole("button", { name: "Withdraw RL-038" }));
    await screen.findByRole("heading", { level: 1 });
    expect(api.calls.some((c) => c.method === "DELETE")).toBe(true);
  });

  it("edits the statement, narrative and Confidence", async () => {
    const api = serve(UNSUPPORTED, "analyst", {
      "PATCH /incidents/INC-0031/findings/FD-009": () => UNSUPPORTED,
    });
    renderAt(at("FD-009"));
    await userEvent.click(await screen.findByRole("button", { name: "Edit statement" }));
    const box = screen.getByLabelText("Statement");
    await userEvent.clear(box);
    await userEvent.type(box, "Data left with rclone");
    await userEvent.click(screen.getByRole("radio", { name: "high" }));
    await userEvent.click(screen.getByRole("button", { name: "Save" }));
    await screen.findByRole("button", { name: "Edit statement" });
    expect(api.calls.find((c) => c.method === "PATCH")?.body).toEqual({
      statement: "Data left with rclone",
      narrative: "",
      confidence: 85,
    });
  });

  it("gives Viewers no way to change the Finding", async () => {
    serve(UNSUPPORTED, "viewer");
    renderAt(at("FD-009"));
    await screen.findByRole("heading", { level: 1 });
    expect(screen.queryByRole("button", { name: "Add Citation" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Edit statement" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Withdraw RL-038" })).toBeNull();
  });

  it("shows Restricted Evidence by code only", async () => {
    serve(
      finding({
        citations: [
          citation({
            target: "EV-027",
            label: "",
            note: "Restricted Evidence",
            locator: "",
            excerpt: "",
            restricted: true,
          }),
        ],
      }),
    );
    renderAt(at("FD-007"));
    const row = nth(await screen.findAllByRole("row"), 1);
    expect(within(row).getByText("Restricted Evidence")).toBeVisible();
    expect(within(row).queryByRole("link")).toBeNull();
  });

  it("explains a Finding that does not exist", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/findings/FD-099": () => reply(404, { detail: "Finding not found" }),
    });
    renderAt(at("FD-099"));
    expect(await screen.findByRole("alert")).toHaveTextContent("Finding not found");
  });
});

describe("Finding: Attack Patterns", () => {
  const LINK = {
    code: "RL-050",
    type: "uses",
    source_type: "finding",
    source: "FD-007",
    source_name: "x",
    reference: {
      code: "REF-AP-0001",
      kind: "attack_pattern",
      name: "Password Spraying",
      external_id: "T1110.003",
    },
    confidence: null,
    confidence_label: null,
    description: "",
    review_state: "proposed",
    created_by: "agent:triage-bot",
    created_at: "2026-12-02T10:00:00Z",
    citations: [],
  } satisfies Schemas["LinkOut"];
  const REF = {
    code: "REF-AP-0002",
    kind: "attack_pattern",
    name: "Exfiltration to Cloud Storage",
    external_id: "T1567.002",
    description: "",
    attributes: {},
    updated_at: "2026-12-02T10:00:00Z",
    created_by: "j.okafor",
    attack_patterns: 0,
    incidents: 0,
  };

  it("lists linked Attack Patterns with Review State and removes one", async () => {
    const api = serve(SUPPORTED, "analyst", {
      "GET /incidents/INC-0031/reference-links": () => [LINK],
      "DELETE /incidents/INC-0031/reference-links/RL-050": () => reply(204, null),
    });
    renderAt(at("FD-007"));
    const user = userEvent.setup();

    const table = await screen.findByRole("table", { name: "Attack Patterns" });
    expect(within(table).getByText("T1110.003")).toBeInTheDocument();
    expect(within(table).getByText("proposed")).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Remove Password Spraying" }));
    await vi.waitFor(() => expect(api.calls.some((c) => c.method === "DELETE")).toBe(true));
  });

  it("searches Reference Data and links an Attack Pattern with uses", async () => {
    const api = serve(SUPPORTED, "analyst", {
      "GET /incidents/INC-0031/reference-links": () => [],
      "GET /reference-data": () => ({ items: [REF], total: 1, counts: {}, last_sync: null }),
      "POST /incidents/INC-0031/reference-links": () => reply(201, LINK),
    });
    renderAt(at("FD-007"));
    const user = userEvent.setup();

    await user.type(await screen.findByLabelText("Relate an Attack Pattern"), "exfil");
    await user.click(await screen.findByRole("button", { name: "Link T1567.002" }));
    await vi.waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      type: "uses",
      source: "FD-007",
      reference: "REF-AP-0002",
    });
  });

  it("offers no linking to Viewers", async () => {
    serve(SUPPORTED, "viewer", { "GET /incidents/INC-0031/reference-links": () => [] });
    renderAt(at("FD-007"));
    await screen.findByRole("heading", { name: "Attack Patterns" });
    expect(screen.queryByLabelText("Relate an Attack Pattern")).toBeNull();
  });

  describe("SCR-FD proposed links and rejecting a Finding", () => {
    const proposedLink = citation({
      id: "p1",
      target: "FD-004",
      kind: "finding",
      label: "Password spray against VPN",
      note: "Finding · not counted until accepted",
      locator: "",
      excerpt: "",
      sha256: null,
      review_state: "proposed",
      author: "agent:triage-bot",
      author_kind: "agent",
    });
    const withProposed = finding({ ...SUPPORTED, citations: [citation({}), proposedLink] });

    it("marks a proposed link, names its agent Author and offers Review", async () => {
      serve(withProposed);
      renderAt(at("FD-007"));

      await screen.findByRole("heading", { level: 1 });
      const row = closestOf(
        within(screen.getByRole("table", { name: "Citations" })).getByRole("button", {
          name: "FD-004",
        }),
        "tr",
      );
      expect(row).toHaveClass("is-proposed");
      expect(within(row).getByText("proposed")).toHaveClass("review--proposed");
      expect(within(row).getByText("agent:triage-bot")).toBeVisible();
      expect(within(row).getByRole("link", { name: "Review" })).toHaveAttribute(
        "href",
        "/incidents/INC-0031/review?claim=FD-004",
      );
    });

    it("shows who relies on a Finding and rejects it with a reason", async () => {
      let state: "accepted" | "rejected" = "accepted";
      const api = serve(SUPPORTED, "analyst", {
        "GET /incidents/INC-0031/findings/FD-007": () => ({ ...SUPPORTED, review_state: state }),
        "GET /incidents/INC-0031/review/FD-007": () => ({
          code: "FD-007",
          relied_on_by: [{ code: "FD-012", statement: "Foothold for lateral movement" }],
        }),
        "POST /incidents/INC-0031/review/FD-007/reject": () => {
          state = "rejected";
          return reply(200, {});
        },
      });
      renderAt(at("FD-007"));

      expect(await screen.findByRole("heading", { name: "If you reject FD-007" })).toBeVisible();
      await userEvent.click(screen.getByRole("button", { name: "Reject Finding" }));
      expect(screen.getByLabelText("Reason (required to reject)")).toHaveFocus();
      expect(await screen.findByText("Foothold for lateral movement")).toBeVisible();
      expect(screen.getByText("1 Finding relies on FD-007.")).toBeVisible();
      const confirm = screen.getByRole("button", { name: "Confirm rejection" });
      expect(confirm).toBeDisabled();
      await userEvent.type(screen.getByLabelText("Reason (required to reject)"), "Wrong host");
      await userEvent.click(confirm);

      await waitFor(() =>
        expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({ reason: "Wrong host" }),
      );
      const facts = closestOf(await screen.findByText("Support"), "dl");
      await waitFor(() => expect(within(facts).getByText("rejected")).toBeVisible());
    });

    it("shows the Author the outcome and reason of a rejection", async () => {
      serve({ ...SUPPORTED, review_state: "rejected" }, "viewer", {
        "GET /incidents/INC-0031/review/FD-007": () => ({
          code: "FD-007",
          relied_on_by: [],
          reviewed_by: "m.arden",
          reason: "Wrong host",
        }),
      });
      renderAt(at("FD-007"));

      expect(await screen.findByText("by m.arden: Wrong host")).toBeVisible();
    });

    it("gives Viewers no Reject Finding button but still shows what relies on it", async () => {
      serve(SUPPORTED, "viewer");
      renderAt(at("FD-007"));
      expect(await screen.findByRole("heading", { name: "If you reject FD-007" })).toBeVisible();
      expect(screen.queryByRole("button", { name: "Reject Finding" })).toBeNull();
      expect(screen.queryByLabelText("Reason (required to reject)")).toBeNull();
    });
  });
});
