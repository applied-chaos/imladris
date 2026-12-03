import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it, vi } from "vitest";
import { eventOut, fakeApi, incident, renderAt } from "../../test/harness";

const COLUMNS = [
  { key: "time", label: "Time" },
  { key: "event", label: "Event" },
  { key: "description", label: "Description" },
  { key: "host", label: "Host" },
  { key: "citations", label: "Citations" },
];

const LAST = {
  id: "x1",
  format: "csv",
  exported_by: "m.arden",
  exported_at: "2026-12-02T16:48:00Z",
  sha256: "d41f7a00000000000000000000000000000000000000000000000000000090bc",
  size_bytes: 1200,
  event_count: 12,
};

function serve(exports = [LAST]) {
  return fakeApi({
    "GET /incidents/INC-0031": () => incident(),
    "GET /incidents/INC-0031/timeline": () => ({
      events: [eventOut(), eventOut({ code: "EVT-113", uncited: true, citation_count: 0 })],
      matched: 2,
      total: 140,
      uncited: 1,
      columns: COLUMNS,
      available_columns: COLUMNS,
    }),
    "GET /incidents/INC-0031/timeline/exports": () => exports,
    "GET /incidents/INC-0031/observations": () => [],
    "POST /incidents/INC-0031/timeline/export": () => new Blob(["file"]),
  });
}

const URL_WITH_FILTER =
  "/incidents/INC-0031/timeline/export?rs=accepted&host=HO-003&cols=time,event,description,host,citations";

describe("SCR-TIMELINE-EXPORT", () => {
  it("shows the Timeline, the scope read-only, the restricted notice and the last export", async () => {
    serve();
    renderAt(URL_WITH_FILTER);
    expect(await screen.findByRole("heading", { name: "2 of 140 Events" })).toBeInTheDocument();
    expect(
      screen.getByText("Uses the current filter and columns: 2 of 140 Events, 5 columns"),
    ).toBeInTheDocument();
    const scope = screen.getByRole("list", { name: "Active filters, read only" });
    expect(within(scope).getByText("accepted")).toBeInTheDocument();
    expect(
      screen.getByText(/Excerpts from Restricted Evidence are never exported/),
    ).toBeInTheDocument();
    const last = await screen.findByLabelText("Last export");
    expect(within(last).getByText(/CSV by m.arden/)).toBeInTheDocument();
    expect(within(last).getByText("sha256 d41f7a…90bc")).toBeInTheDocument();
    expect(screen.getByRole("link", { name: "Change filter" })).toHaveAttribute(
      "href",
      expect.stringContaining("/timeline?rs=accepted"),
    );
  });

  it("has the same working filter bar as the Timeline", async () => {
    serve();
    const user = userEvent.setup();
    renderAt(URL_WITH_FILTER);
    await screen.findByRole("heading", { name: "2 of 140 Events" });
    const bar = screen.getByRole("form", { name: "Timeline filters" });
    expect(within(bar).getByRole("button", { name: "Remove Host HO-003" })).toBeInTheDocument();
    expect(within(bar).getByRole("button", { name: "User Account" })).toBeInTheDocument();
    expect(screen.getByRole("group", { name: "Saved filters" })).toBeInTheDocument();
    await user.type(within(bar).getByLabelText("Text"), "rclone");
    expect(
      await screen.findByRole("button", { name: "Remove filter Text: rclone" }),
    ).toBeInTheDocument();
  });

  it("previews the report from the first Events", async () => {
    serve();
    renderAt(URL_WITH_FILTER);
    const preview = await screen.findByRole("img", {
      name: /Preview of page 1 of the Timeline report/,
    });
    expect(within(preview).getByRole("heading", { name: "INC-0031 Timeline" })).toBeInTheDocument();
    expect(within(preview).getByText("EVT-113")).toBeInTheDocument();
  });

  it.each([
    ["Timeline report (PDF)", "Export PDF", "pdf"],
    ["CSV", "Export CSV", "csv"],
    ["JSON", "Export JSON", "json"],
    ["STIX 2.1 bundle", "Export STIX 2.1 bundle", "stix"],
  ])("exports %s with the current filter and columns", async (radio, button, format) => {
    const api = serve();
    const created = vi.fn(() => "blob:x");
    vi.stubGlobal(
      "URL",
      Object.assign(URL, { createObjectURL: created, revokeObjectURL: vi.fn() }),
    );
    const user = userEvent.setup();
    renderAt(URL_WITH_FILTER);
    await screen.findByRole("heading", { name: "2 of 140 Events" });
    await user.click(
      screen.getByRole("radio", { name: new RegExp(radio.replace(/[()]/g, "\\$&")) }),
    );
    await user.click(screen.getByRole("button", { name: button }));
    await waitFor(() => expect(created).toHaveBeenCalled());
    const post = api.calls.find((c) => c.method === "POST" && c.path.endsWith("/timeline/export"));
    expect(post?.body).toMatchObject({
      format,
      columns: ["time", "event", "description", "host", "citations"],
      filters: { review_state: ["accepted"], host: ["HO-003"] },
      include_original: false,
      include_citations: true,
    });
  });

  it("sends the options and disables proposed claims while the filter shows accepted only", async () => {
    const api = serve();
    vi.stubGlobal(
      "URL",
      Object.assign(URL, { createObjectURL: () => "blob:x", revokeObjectURL: vi.fn() }),
    );
    const user = userEvent.setup();
    renderAt(URL_WITH_FILTER);
    await screen.findByRole("heading", { name: "2 of 140 Events" });
    expect(screen.getByRole("checkbox", { name: /Include proposed claims/ })).toBeDisabled();
    await user.click(screen.getByRole("checkbox", { name: "Include original timestamps" }));
    await user.click(screen.getByRole("checkbox", { name: /Include Citations/ }));
    await user.click(screen.getByRole("button", { name: "Export PDF" }));
    await waitFor(() =>
      expect(api.calls.some((c) => c.method === "POST" && c.path.endsWith("/export"))).toBe(true),
    );
    const post = api.calls.find((c) => c.method === "POST" && c.path.endsWith("/export"));
    expect(post?.body).toMatchObject({ include_original: true, include_citations: false });
    expect(post?.body).toMatchObject({ include_proposed: false });
  });

  it("allows proposed claims when the filter does not limit to accepted", async () => {
    serve();
    renderAt("/incidents/INC-0031/timeline/export");
    await screen.findByRole("heading", { name: "2 of 140 Events" });
    expect(screen.getByRole("checkbox", { name: /Include proposed claims/ })).toBeEnabled();
  });
});
