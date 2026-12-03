import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import type { Schemas } from "../../app/http";
import { evidence, fakeApi, type Handler, incident, renderAt, reply } from "../../test/harness";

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
  item = evidence(),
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
