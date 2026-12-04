import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import type { Schemas } from "../../app/http";
import {
  closestOf,
  evidence,
  fakeApi,
  type Handler,
  incident,
  member,
  nth,
  renderAt,
  reply,
  restrictedEvidence,
} from "../../test/harness";
import type { EvidenceView } from "./api";

const CUSTODY: Schemas["CustodyEntryOut"][] = [
  {
    number: 1,
    occurred_at: "2026-11-29T01:12:00Z",
    action: "collected",
    by: "j.okafor",
    detail: "Collected from fw-edge-02.",
    hash_verified: true,
  },
  {
    number: 2,
    occurred_at: "2026-11-29T08:40:00Z",
    action: "accessed",
    by: "m.arden",
    detail: "Opened content preview.",
    hash_verified: false,
  },
];

const PREVIEW: Schemas["Preview"] = {
  filename: "vpn-auth.log",
  start: 1,
  lines: ["2026-11-28T02:12:49Z REJECT user=admin", "2026-11-28T02:12:52Z ACCEPT user=svc_backup"],
  total_lines: 2,
};

function serve(
  role: Schemas["Role"] = "analyst",
  extra: Record<string, Handler> = {},
  item: EvidenceView = evidence(),
) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/evidence/EV-014": () => item,
    "GET /incidents/INC-0031/evidence/EV-014/custody": () => CUSTODY,
    "GET /incidents/INC-0031/evidence/EV-014/preview": () => PREVIEW,
    ...extra,
  });
}

describe("SCR-EV-DETAIL Evidence detail", () => {
  it("shows the item, its facts, immutability notice and metadata", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/EV-014");

    const heading = await screen.findByRole("heading", { level: 1 });
    expect(heading).toHaveTextContent("EV-014 fw-edge-02 VPN authentication log");
    expect(screen.getByText("Immutable.")).toBeVisible();

    const meta = screen.getByRole("complementary", { name: "Metadata" });
    const defs = Array.from(meta.querySelectorAll("dt")).map((dt) => [
      dt.textContent,
      dt.nextElementSibling?.textContent,
    ]);
    expect(defs).toEqual([
      ["sha256", "9f3c4b1d0e5a77c2b4d81f3662ac09e5d3187b4f5c2096aa3e4d1b8f5a07e21a"],
      ["Size", "2,517,304 bytes (2.4 MB)"],
      ["Type", "log extract"],
      ["Filename", "vpn-auth.log"],
      ["Source", "fw-edge-02 syslog export"],
      ["Method", "Exported from the appliance console"],
      ["Collected at", "2026-11-29 01:12 UTC"],
      ["Collected by", "j.okafor"],
      ["Saved by", "j.okafor (Author)"],
      ["Supersession", "Not superseded, supersedes nothing"],
    ]);
  });

  it("previews text content with line numbers", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/EV-014");

    const preview = await screen.findByRole("region", { name: "vpn-auth.log lines 1 to 2" });
    const rows = within(preview).getAllByRole("row");
    expect(rows.map((r) => r.textContent)).toEqual([
      "12026-11-28T02:12:49Z REJECT user=admin",
      "22026-11-28T02:12:52Z ACCEPT user=svc_backup",
    ]);
    expect(screen.getByText("vpn-auth.log, lines 1–2 of 2")).toBeVisible();
  });

  it("lists the Chain of Custody and says the hash was verified on upload", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/EV-014");

    const table = await screen.findByRole("table", { name: /Chain of Custody/ });
    const rows = within(table)
      .getAllByRole("row")
      .slice(1)
      .map((r) =>
        within(r)
          .getAllByRole("cell")
          .map((c) => c.textContent),
      );
    expect(rows).toEqual([
      [
        "1",
        "2026-11-29 01:12 UTC",
        "collected",
        "j.okafor",
        "Collected from fw-edge-02.hash verified on upload",
      ],
      ["2", "2026-11-29 08:40 UTC", "accessed", "m.arden", "Opened content preview."],
    ]);
    expect(screen.getByText("Append-only. Entries cannot be edited or removed.")).toBeVisible();
    expect(screen.getByText("Hash verified.")).toBeVisible();
  });

  it("says why there is no preview for binary content", async () => {
    serve("analyst", {
      "GET /incidents/INC-0031/evidence/EV-014/preview": () =>
        reply(415, { detail: "Binary content has no text preview; download it instead" }),
    });
    renderAt("/incidents/INC-0031/evidence/EV-014");

    expect(
      await screen.findByText("Binary content has no text preview; download it instead"),
    ).toBeVisible();
  });

  it("shows where an externally held item is and does not ask for a preview", async () => {
    const api = serve(
      "analyst",
      {},
      evidence({ storage: "external", external_location: "sealed drive 7" }),
    );
    renderAt("/incidents/INC-0031/evidence/EV-014");

    expect(await screen.findByText(/held outside imladris at sealed drive 7/)).toBeVisible();
    expect(screen.queryByRole("button", { name: /Download/ })).toBeNull();
    expect(api.calls.some((c) => c.path.endsWith("/preview"))).toBe(false);
  });

  it("downloads the content with the filename", async () => {
    const created = vi.fn(() => "blob:x");
    vi.stubGlobal(
      "URL",
      Object.assign(URL, { createObjectURL: created, revokeObjectURL: vi.fn() }),
    );
    const click = vi.spyOn(HTMLAnchorElement.prototype, "click").mockImplementation(() => {});
    const api = serve("viewer", {
      "GET /incidents/INC-0031/evidence/EV-014/content": () => new Blob(["bytes"]),
    });
    renderAt("/incidents/INC-0031/evidence/EV-014");

    await userEvent.click(await screen.findByRole("button", { name: /Download/ }));

    await vi.waitFor(() => expect(click).toHaveBeenCalled());
    expect(api.calls.some((c) => c.path.endsWith("/content"))).toBe(true);
    click.mockRestore();
  });

  it("offers Supersede to Analysts, pre-selecting this item, but not to Viewers", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/evidence/EV-014");
    expect(await screen.findByRole("link", { name: /Supersede/ })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/new?supersedes=EV-014",
    );
  });

  it("hides Supersede from Viewers", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/evidence/EV-014");
    await screen.findByRole("heading", { level: 1 });
    expect(screen.queryByRole("link", { name: /Supersede/ })).toBeNull();
  });

  it("links an item to what it supersedes and what supersedes it", async () => {
    serve("analyst", {}, evidence({ supersedes: "EV-009", superseded_by: ["EV-020"] }));
    renderAt("/incidents/INC-0031/evidence/EV-014");

    const meta = await screen.findByRole("complementary", { name: "Metadata" });
    expect(within(meta).getByRole("link", { name: "EV-009" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-009",
    );
    expect(within(meta).getByRole("link", { name: "EV-020" })).toBeVisible();
  });

  it("says when the Evidence does not exist", async () => {
    serve("analyst", {
      "GET /incidents/INC-0031/evidence/EV-014": () => reply(404, { detail: "Evidence not found" }),
    });
    renderAt("/incidents/INC-0031/evidence/EV-014");

    expect(await screen.findByText("Evidence not found")).toBeVisible();
  });
});

const HIDDEN_CUSTODY: Schemas["CustodyEntryOut"][] = [
  {
    number: 1,
    occurred_at: "2026-11-30T14:30:00Z",
    action: "collected",
    by: "j.okafor",
    detail: "Collected.",
    hash_verified: true,
  },
  {
    number: 2,
    occurred_at: "2026-11-30T15:48:00Z",
    action: "redaction_created",
    by: "j.okafor",
    detail: "Produced EV-028.",
    hash_verified: false,
  },
];

describe("SCR-EV-RESTRICTED Restricted Evidence you are not named on", () => {
  function serveRestricted(item = restrictedEvidence({ redacted_copies: ["EV-028"] })) {
    return fakeApi({
      "GET /incidents": () => [incident({ your_role: "analyst" })],
      "GET /incidents/INC-0031": () => incident({ your_role: "analyst" }),
      "GET /incidents/INC-0031/evidence/EV-027": () => item,
      "GET /incidents/INC-0031/evidence/EV-027/custody": () => HIDDEN_CUSTODY,
    });
  }

  it("says the content is hidden, keeps the hash visible and asks you to contact a Lead", async () => {
    const api = serveRestricted();
    renderAt("/incidents/INC-0031/evidence/EV-027");

    expect(await screen.findByRole("heading", { level: 1 })).toHaveTextContent(
      "EV-027 Restricted Evidence",
    );
    expect(
      screen.getByRole("heading", { name: "Content hidden: you are not a named member" }),
    ).toBeVisible();
    expect(screen.getByText(/To request access, ask a Lead:/)).toHaveTextContent("j.okafor");
    const download = screen.getByRole("button", { name: "Download" });
    expect(download).toBeDisabled();

    const meta = screen.getByRole("complementary", { name: "Metadata" });
    expect(meta).toHaveTextContent(
      "5b8e21f4c07a93d61e4b7a02d88f3c15a6290e7b43d1c5f892ab06e37fc90d4e",
    );
    expect(within(meta).getByText("Hash is public to members.")).toBeVisible();
    expect(api.calls.some((c) => c.path.endsWith("/preview"))).toBe(false);
    expect(api.calls.some((c) => c.path.endsWith("/content"))).toBe(false);
  });

  it("shows the cited-by count as the mockup does, in the facts and in the metadata", async () => {
    serveRestricted(restrictedEvidence({ cited_by: 2 }));
    renderAt("/incidents/INC-0031/evidence/EV-027");

    await screen.findByRole("heading", { name: "Content hidden: you are not a named member" });

    const [fact] = screen.getAllByText("Cited by", { selector: "dt" });
    expect(fact?.nextElementSibling).toHaveTextContent("2");
    const meta = screen.getByRole("complementary", { name: "Metadata" });
    expect(within(meta).getByText("2 records")).toBeVisible();
    expect(screen.getByText(/Visible to you: .*cited-by count/)).toBeVisible();
    expect(
      screen.getByText(/Hidden from you: which Findings and Relationships cite it/),
    ).toBeVisible();
  });

  it("offers the redacted copy", async () => {
    serveRestricted();
    renderAt("/incidents/INC-0031/evidence/EV-027");

    const open = await screen.findByRole("link", { name: "Open EV-028" });
    expect(open).toHaveAttribute("href", "/incidents/INC-0031/evidence/EV-028");
    expect(screen.getByText(/is the redacted copy of this item/)).toBeVisible();
  });

  it("shows the visible custody entries and a gap row for the hidden ones", async () => {
    serveRestricted();
    renderAt("/incidents/INC-0031/evidence/EV-027");

    const table = await screen.findByRole("table", { name: /Chain of Custody/ });
    const rows = within(table).getAllByRole("row");
    expect(rows).toHaveLength(4);
    expect(rows[1]).toHaveTextContent("collected");
    expect(rows[2]).toHaveTextContent("redaction created");
    expect(rows[2]).toHaveTextContent("Produced EV-028.");
    expect(rows[3]).toHaveTextContent("3 to 4");
    expect(rows[3]).toHaveTextContent("2 entries visible to named members only");
  });
});

describe("SCR-EV-DETAIL Restricted controls", () => {
  const MEMBERS = [
    member({ username: "j.okafor", role: "lead" }),
    member({ username: "m.arden", role: "analyst" }),
    member({ username: "r.lindqvist", role: "viewer" }),
  ];

  it("lets a named analyst Create Redaction and hides it from a Viewer", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/evidence/EV-014");
    expect(await screen.findByRole("link", { name: "Create Redaction" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-014/redact",
    );
  });

  it("does not offer Create Redaction to a Viewer", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/evidence/EV-014");
    await screen.findByRole("heading", { level: 1 });
    expect(screen.queryByRole("link", { name: "Create Redaction" })).toBeNull();
  });

  it("shows a Restricted mark and the named members on restricted full-view Evidence", async () => {
    serve("analyst", {}, evidence({ restricted: true, named_members: ["j.okafor", "m.arden"] }));
    renderAt("/incidents/INC-0031/evidence/EV-014");

    const access = (await screen.findByText("Access")).nextElementSibling;
    expect(access).toHaveTextContent("Restricted");
    expect(screen.getByText(/Named members: j.okafor, m.arden/)).toBeVisible();
  });

  it("lets a Lead restrict the content to chosen members", async () => {
    const api = serve("lead", {
      "GET /incidents/INC-0031/members": () => MEMBERS,
      "PUT /incidents/INC-0031/evidence/EV-014/restriction": () =>
        evidence({ restricted: true, named_members: ["j.okafor", "m.arden"] }),
    });
    renderAt("/incidents/INC-0031/evidence/EV-014");

    const group = await screen.findByRole("group", { name: "Named members" });
    await userEvent.click(within(group).getByRole("checkbox", { name: "m.arden" }));
    await userEvent.click(screen.getByRole("button", { name: "Restrict to named members" }));

    await vi.waitFor(() => expect(api.calls.some((c) => c.method === "PUT")).toBe(true));
    expect(api.calls.find((c) => c.method === "PUT")?.body).toEqual({
      named_members: ["j.okafor", "m.arden"],
    });
  });

  it("lets a Lead lift a restriction", async () => {
    const api = serve(
      "lead",
      {
        "GET /incidents/INC-0031/members": () => MEMBERS,
        "DELETE /incidents/INC-0031/evidence/EV-014/restriction": () => evidence(),
      },
      evidence({ restricted: true, named_members: ["j.okafor"] }),
    );
    renderAt("/incidents/INC-0031/evidence/EV-014");

    await userEvent.click(await screen.findByRole("button", { name: "Lift restriction" }));

    await vi.waitFor(() => expect(api.calls.some((c) => c.method === "DELETE")).toBe(true));
  });

  it("gives an Analyst no access controls", async () => {
    serve("analyst");
    renderAt("/incidents/INC-0031/evidence/EV-014");
    await screen.findByRole("heading", { level: 1 });
    expect(screen.queryByRole("group", { name: "Named members" })).toBeNull();
  });
});

describe("SCR-EV-DETAIL Cited by and Cite", () => {
  const ROWS: Schemas["CitedByOut"][] = [
    {
      citation_id: "c1",
      claim_type: "finding",
      claim: "FD-007",
      summary: "Initial access was via the VPN account svc_backup",
      stance: "supports",
      locator: "lines 2211–2240",
      review_state: "accepted",
      cited_by: "m.arden",
    },
    {
      citation_id: "c2",
      claim_type: "verdict",
      claim: "VD-002",
      summary: "rclone.exe is malicious",
      stance: "refutes",
      locator: "",
      review_state: "proposed",
      cited_by: "agent:triage-bot",
    },
  ];
  const path = "/incidents/INC-0031/evidence/EV-014";

  it("shows the count, the citing claims and links findings", async () => {
    serve("analyst", { [`GET ${path}/cited-by`]: () => ROWS }, evidence({ cited_by: 2 }));
    renderAt(path);

    const section = closestOf(await screen.findByRole("heading", { name: "Cited by" }), "section");
    const rows = within(section).getAllByRole("row").slice(1);
    expect(rows).toHaveLength(2);
    expect(within(nth(rows, 0)).getByRole("link", { name: "FD-007" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/findings/FD-007",
    );
    expect(rows[1]).toHaveTextContent("proposed");
    expect(screen.getByText("Cited by", { selector: "dt" }).nextSibling).toHaveTextContent("2");
  });

  it("cites the Evidence for a claim", async () => {
    const api = serve("analyst", {
      [`GET ${path}/cited-by`]: () => [],
      [`POST ${path}/cite`]: () => reply(201, ROWS[0]),
    });
    renderAt(path);
    const user = userEvent.setup();

    await user.click(await screen.findByRole("button", { name: "Cite" }));
    await user.type(screen.getByLabelText("Claim code"), "fd-007");
    await user.click(screen.getByRole("radio", { name: /refutes/ }));
    await user.type(screen.getByLabelText("Locator"), "lines 1-2");
    await user.click(screen.getByRole("button", { name: "Add Citation" }));

    await vi.waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      claim: "FD-007",
      stance: "refutes",
      locator: "lines 1-2",
      excerpt: "",
    });
  });

  it("hides Cite from Viewers", async () => {
    serve("viewer", { [`GET ${path}/cited-by`]: () => [] });
    renderAt(path);
    await screen.findByRole("heading", { name: "Cited by" });
    expect(screen.queryByRole("button", { name: "Cite" })).toBeNull();
  });

  it("shows only the count on Restricted Evidence", async () => {
    serve("analyst", {}, restrictedEvidence({ cited_by: 3 }));
    renderAt(path);
    expect(await screen.findAllByText("Cited by", { selector: "dt" })).not.toHaveLength(0);
    expect(screen.queryByRole("heading", { name: "Cited by" })).toBeNull();
  });
});
