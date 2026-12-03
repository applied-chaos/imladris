import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { afterEach, describe, expect, it, vi } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, incident, renderAt, reply } from "../../test/harness";

type Report = Schemas["ReportOut"];

function report(overrides: Partial<Report> = {}): Report {
  return {
    incident_code: "INC-0031",
    incident_title: "Finance file-server intrusion",
    incident_status: "contained",
    opened_at: "2026-11-28T09:20:00Z",
    opened_by: "j.okafor",
    contained_at: "2026-11-30T11:05:00Z",
    summary: "Three Findings are accepted and supported by Evidence.",
    version: { label: "draft 3", approved: false, approved_by: null, approved_at: null },
    findings: [
      {
        code: "FD-007",
        statement: "Initial access was via the VPN account svc_backup after a password spray.",
        footnotes: [1, 2],
        refuting: [3],
      },
      {
        code: "FD-006",
        statement: "The Threat Actor opened an RDP session to fs-fin-01.",
        footnotes: [4],
        refuting: [],
      },
    ],
    events: [
      {
        code: "EVT-104",
        time: "2026-11-28T02:13:00Z",
        end_time: null,
        duration_minutes: null,
        description: "VPN sign-in as svc_backup",
        hosts: ["vpn-gw-01"],
        skew: null,
        footnotes: [1, 2],
        uncited: false,
      },
      {
        code: "EVT-107",
        time: "2026-11-28T02:31:00Z",
        end_time: null,
        duration_minutes: null,
        description: "RDP svc_backup to fs-fin-01",
        hosts: ["fs-fin-01"],
        skew: "+3m12s",
        footnotes: [4],
        uncited: false,
      },
      {
        code: "EVT-113",
        time: "2026-11-28T03:05:00Z",
        end_time: "2026-11-28T03:52:00Z",
        duration_minutes: 47,
        description: "4.2 GB outbound to 185.220.101.47",
        hosts: ["fs-fin-01"],
        skew: null,
        footnotes: [],
        uncited: true,
      },
    ],
    footnotes: [
      note(1, "EV-014", "vpn-auth.log", "lines 2211–2240", "9f3c4b1122334455e21a", ["FD-007"]),
      note(2, "EV-019", "entra-signins.json", "record 7f3a91", "c71d021122334455" + "08b4", [
        "FD-007",
      ]),
      {
        ...note(3, "EV-022", "helpdesk-export.csv", "row 88", "4be0191122334455" + "77c2", []),
        refutes: ["FD-007"],
        excerpt: "password rotated 2026-11-26 16:40",
      },
      {
        ...note(4, "EV-031", "", "", "a7e2d91122334455" + "3c10", ["FD-006"]),
        restricted: true,
      },
    ],
    excluded: [
      {
        code: "FD-009",
        reason: "unsupported",
        detail: "no Evidence: EVT-113 cites none that supports it",
      },
      { code: "FD-004", reason: "proposed", detail: "Left out until a human accepts it." },
    ],
    refuting: [{ code: "FD-007", count: 1, footnotes: [3] }],
    uncited_events: ["EVT-113"],
    counts: { findings: 2, excluded: 2, events: 3, citations: 4 },
    content_sha256: "0".repeat(64),
    ...overrides,
  };
}

function note(
  number: number,
  evidence: string,
  title: string,
  locator: string,
  sha256: string,
  supports: string[],
): Schemas["Footnote"] {
  return {
    number,
    evidence,
    title,
    locator,
    excerpt: "",
    sha256,
    restricted: false,
    supports,
    refutes: [],
  };
}

function serve(current: Report = report(), role: Schemas["Role"] = "lead") {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/report": () => current,
    "POST /incidents/INC-0031/report/export": () => reply(200, new Blob(["file"])),
    "POST /incidents/INC-0031/report/approve": () => ({
      label: "approved v3",
      approved: true,
      approved_by: "j.okafor",
      approved_at: "x",
    }),
  });
}

afterEach(() => {
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

describe("SCR-REPORT Incident Report preview, print and export", () => {
  it("shows the paper with metadata, Findings, Timeline excerpt and footnotes", async () => {
    serve();
    renderAt("/incidents/INC-0031/report");

    const paper = await screen.findByRole("article", { name: "Incident Report, draft 3" });
    const p = within(paper);
    expect(p.getByRole("heading", { level: 1 })).toHaveTextContent(
      "Incident Report: Finance file-server intrusion",
    );
    expect(p.getByText("2026-11-28 09:20 UTC by j.okafor")).toBeVisible();
    expect(p.getByText("2026-11-30 11:05 UTC")).toBeVisible();
    expect(p.getByText("pending Lead")).toBeVisible();
    expect(p.getByRole("heading", { name: "Executive summary" })).toBeVisible();

    const findings = within(p.getByRole("list", { name: "Findings" }));
    expect(findings.getAllByRole("listitem")).toHaveLength(2);
    expect(findings.getByText("FD-007")).toBeVisible();
    expect(findings.getByRole("link", { name: "Footnote 3, refutes" })).toHaveAttribute(
      "href",
      "#fn3",
    );

    const table = within(p.getByRole("table"));
    const row = table.getByText("EVT-113").closest("tr");
    expect(row).toHaveTextContent("2026-11-28 03:05–03:52");
    expect(row).toHaveTextContent("(47 min)");
    expect(row).toHaveTextContent("no Evidence");
    expect(table.getByText("EVT-107").closest("tr")).toHaveTextContent("Clock Skew +3m12s applied");

    const foot = within(p.getByRole("region", { name: "Footnotes" }));
    expect(foot.getByText("sha256 9f3c4b…e21a")).toBeVisible();
    expect(foot.getByText("refutes FD-007:")).toBeVisible();
    expect(foot.getByText("Restricted Evidence")).toBeVisible();
  });

  it("adds the version to the breadcrumb", async () => {
    serve();
    renderAt("/incidents/INC-0031/report");

    await screen.findByRole("article");
    expect(screen.getByRole("navigation", { name: "Breadcrumb" })).toHaveTextContent(
      "Incidents/INC-0031/Report/draft 3",
    );
    expect(screen.getByText("draft 3", { selector: "[aria-current=page]" })).toBeVisible();
  });

  it("numbers the pages of the paper from its height", async () => {
    vi.spyOn(HTMLElement.prototype, "scrollHeight", "get").mockReturnValue(1800);
    serve();
    renderAt("/incidents/INC-0031/report");

    expect(await screen.findByText("Page 1 of 2")).toBeVisible();
  });

  it("lists the report checks and what was left out", async () => {
    serve();
    renderAt("/incidents/INC-0031/report");

    const checks = within(await screen.findByRole("complementary", { name: "Report checks" }));
    expect(checks.getByText("excluded: Unsupported.")).toBeVisible();
    expect(checks.getByText(/EVT-113 cites none that supports it/)).toBeVisible();
    expect(checks.getByRole("link", { name: "Open FD-009" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/findings/FD-009",
    );
    expect(checks.getByText("has 1 refuting Citation.")).toBeVisible();
    expect(checks.getByText("1 Event without Evidence.")).toBeVisible();
    expect(checks.getByText("excluded: proposed.")).toBeVisible();
    expect(checks.getByRole("link", { name: "Open Review queue" })).toBeVisible();
    expect(checks.getByText("2 Findings, 3 Events, 4 Citations")).toBeVisible();
    expect(screen.getByText("2 Findings included · 2 excluded")).toBeVisible();
    expect(screen.getByText("approval pending Lead")).toBeVisible();
  });

  it.each([
    ["Export PDF", "pdf"],
    ["Export Markdown", "markdown"],
    ["Export JSON", "json"],
  ])("%s downloads the file", async (button, format) => {
    const api = serve();
    const created = vi.fn(() => "blob:x");
    vi.stubGlobal(
      "URL",
      Object.assign(URL, { createObjectURL: created, revokeObjectURL: vi.fn() }),
    );
    renderAt("/incidents/INC-0031/report");

    await userEvent.click(await screen.findByRole("button", { name: button }));

    await waitFor(() => expect(created).toHaveBeenCalled());
    expect(api.calls).toContainEqual({
      method: "POST",
      path: "/incidents/INC-0031/report/export",
      body: { format },
    });
  });

  it("prints the paper", async () => {
    serve();
    const print = vi.fn();
    vi.stubGlobal("print", print);
    renderAt("/incidents/INC-0031/report");

    await userEvent.click(await screen.findByRole("button", { name: "Print" }));

    expect(print).toHaveBeenCalled();
  });

  it("lets a Lead approve the report", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/report");

    await userEvent.click(await screen.findByRole("button", { name: "Approve Report" }));

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/incidents/INC-0031/report/approve",
        body: undefined,
      }),
    );
  });

  it("disables Approve Report for an Analyst and once approved", async () => {
    serve(report(), "analyst");
    renderAt("/incidents/INC-0031/report");
    const button = await screen.findByRole("button", { name: "Approve Report" });
    expect(button).toBeDisabled();
    expect(button).toHaveAttribute("title", "Lead only");
  });

  it("shows who approved an approved report", async () => {
    serve(
      report({
        version: {
          label: "approved v2",
          approved: true,
          approved_by: "j.okafor",
          approved_at: "2026-12-01T10:00:00Z",
        },
      }),
    );
    renderAt("/incidents/INC-0031/report");

    const paper = await screen.findByRole("article", { name: "Incident Report, approved v2" });
    expect(within(paper).getByText("j.okafor", { selector: "dd" })).toBeVisible();
    expect(screen.getByRole("button", { name: "Approved" })).toBeDisabled();
  });

  it("shows the API's reason when the report cannot load", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/report": () => reply(404, { detail: "Incident not found" }),
    });
    renderAt("/incidents/INC-0031/report");

    expect(await screen.findByText("Incident not found")).toBeVisible();
  });
});
