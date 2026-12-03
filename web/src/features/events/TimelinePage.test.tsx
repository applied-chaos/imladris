import { screen, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { eventOut, fakeApi, incident, observation, renderAt, reply } from "../../test/harness";

const COLUMNS = [
  ["time", "Time"],
  ["precision", "Precision"],
  ["event", "Event"],
  ["description", "Description"],
  ["host", "Host"],
  ["user_account", "User Account"],
  ["threat_actor", "Threat Actor"],
  ["attack_pattern", "Attack Pattern"],
  ["author", "Author"],
  ["recorded_at", "Recorded at"],
  ["citations", "Citations"],
  ["review_state", "Review State"],
  ["import", "Import"],
].map(([key, label]) => ({ key, label }));
const DEFAULT = ["time", "precision", "event", "description", "host", "citations", "review_state"];

const EVENTS = [
  eventOut({ precision: "minute" }),
  eventOut({
    code: "EVT-113",
    description: "4.2 GB outbound to 185.220.101.47",
    time: "2026-11-28T03:05:00Z",
    end_time: "2026-11-28T03:52:00Z",
    precision: "minute",
    original_timestamp: "",
    recorded_time: "2026-11-28T03:01:48Z",
    author: "s.patel",
    citation_count: 0,
    uncited: true,
  }),
  eventOut({
    code: "EVT-118",
    description: "Nightly backup job fails on fs-fin-01",
    time: "2026-11-28T09:02:00Z",
    precision: "minute",
    original_timestamp: "2026-11-28 08:58:48",
    citation_count: 2,
    review_state: "proposed",
    author: "agent:triage-bot",
  }),
  eventOut({
    code: "EVT-125",
    description: "Memory image of fs-fin-01 captured",
    time: "2026-11-29T01:12:00Z",
    precision: "minute",
    skew: null,
    recorded_time: "2026-11-29T01:12:00Z",
  }),
];

function timeline(columns: string[], events = EVENTS) {
  return {
    events,
    matched: events.length,
    total: 140,
    uncited: events.filter((e) => e.uncited).length,
    columns: columns.map((k) => COLUMNS.find((c) => c.key === k)),
    available_columns: COLUMNS,
  };
}

const SAVED: Schemas["SavedFilterOut"] = {
  id: "f1",
  name: "Skewed Hosts",
  filters: {
    review_state: ["accepted"],
    host: ["HO-003"],
    user_account: [],
    kind: null,
    text: "",
    threat_actor: "",
    attack_pattern: "",
    author: "",
    citations: "all",
    time_from: null,
    time_to: null,
  },
  columns: ["time", "author", "description"],
  saved_by: "m.arden",
  saved_at: "2026-12-01T10:00:00Z",
};

const OBSERVATIONS = [
  observation(),
  observation({ code: "UA-002", kind: "user_account" as never, name: "CORP\\svc_backup" }),
];

function serve(role: Schemas["Role"] = "analyst", saved: Schemas["SavedFilterOut"][] = [SAVED]) {
  return fakeApi({
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/timeline": ({ url }) => {
      const cols = url.searchParams.getAll("columns");
      return timeline(cols.length ? cols : DEFAULT);
    },
    "GET /incidents/INC-0031/timeline/filters": () => saved,
    "POST /incidents/INC-0031/timeline/filters": ({ body }) =>
      reply(201, { ...SAVED, id: "f2", ...(body as object) }),
    "POST /incidents/INC-0031/events": () => reply(201, eventOut()),
    "GET /incidents/INC-0031/observations": () => OBSERVATIONS,
  });
}

const heads = () =>
  within(screen.getByRole("table", { name: /Timeline of/ }))
    .getAllByRole("columnheader")
    .map((h) => h.textContent);

describe("SCR-TIMELINE", () => {
  it("shows Events with Clock Skew applied, the recorded time muted and uncited Events flagged", async () => {
    serve();
    renderAt("/incidents/INC-0031/timeline");
    expect(await screen.findByRole("heading", { name: "4 of 140 Events" })).toBeInTheDocument();
    const table = screen.getByRole("table", { name: /Timeline of INC-0031/ });
    const row = within(table).getByText("EVT-106").closest("tr") as HTMLElement;
    expect(within(row).getByText("02:29")).toBeInTheDocument();
    expect(within(row).getByText("was 02:25:48")).toBeInTheDocument();
    expect(
      within(row).getByTitle("Clock Skew +3m12s on HO-003, backed by EV-031"),
    ).toBeInTheDocument();
    expect(within(row).getByText("1 Citation")).toBeInTheDocument();
    const span = within(table).getByText("EVT-113").closest("tr") as HTMLElement;
    expect(within(span).getByText("03:05–03:52")).toBeInTheDocument();
    expect(within(span).getByText("was 03:01:48")).toBeInTheDocument();
    expect(within(span).getByText("47 min")).toBeInTheDocument();
    expect(within(span).getByText("no Evidence")).toBeInTheDocument();
    const noSkew = within(table).getByText("EVT-125").closest("tr") as HTMLElement;
    expect(within(noSkew).queryByText(/^was /)).not.toBeInTheDocument();
    expect(screen.getByText("4 of 140 Events · 1 without Evidence")).toBeInTheDocument();
  });

  it("labels a status Event a system record, not an Event without Evidence", async () => {
    fakeApi({
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/timeline": () =>
        timeline(DEFAULT, [
          eventOut({
            code: "EVT-001",
            description: "Incident Status set: none → open. Incident opened",
            citation_count: 0,
            uncited: false,
            system: true,
          }),
        ]),
      "GET /incidents/INC-0031/timeline/filters": () => [],
      "GET /incidents/INC-0031/observations": () => OBSERVATIONS,
    });
    renderAt("/incidents/INC-0031/timeline");
    const row = (await screen.findByText("EVT-001")).closest("tr") as HTMLElement;
    expect(within(row).getByText("system record")).toBeInTheDocument();
    expect(within(row).queryByText("no Evidence")).not.toBeInTheDocument();
  });

  it("groups by day and compresses long gaps", async () => {
    serve();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    expect(screen.getByRole("columnheader", { name: "2026-11-28 UTC" })).toBeInTheDocument();
    expect(screen.getByRole("columnheader", { name: "2026-11-29 UTC" })).toBeInTheDocument();
    expect(screen.getByText("5h 10m compressed")).toBeInTheDocument();
    expect(screen.getByText("16h 10m compressed")).toBeInTheDocument();
  });

  it("filters by Review State and shows it as an active filter that can be removed", async () => {
    serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    await user.click(screen.getByRole("checkbox", { name: /Accepted only/ }));
    await user.click(
      await screen.findByRole("button", { name: "Remove filter Review State: accepted" }),
    );
    expect(screen.queryByText(/Active filters/)).not.toBeInTheDocument();
  });

  it("sends every filter to the API and clears them all", async () => {
    let seen = new URLSearchParams();
    fakeApi({
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/timeline": ({ url }) => {
        seen = url.searchParams;
        return timeline(DEFAULT);
      },
      "GET /incidents/INC-0031/timeline/filters": () => [],
      "GET /incidents/INC-0031/observations": () => OBSERVATIONS,
    });
    const user = userEvent.setup();
    renderAt(
      "/incidents/INC-0031/timeline?rs=accepted&host=HO-003&ua=UA-002&from=2026-11-27 22:00&to=2026-11-30 23:59&ta=TA-001&author=j.okafor&ap=T1021.001&cit=without&kind=network&text=rclone",
    );
    await screen.findByText("EVT-106");
    expect(seen.getAll("review_state")).toEqual(["accepted"]);
    expect(seen.getAll("host")).toEqual(["HO-003"]);
    expect(seen.getAll("user_account")).toEqual(["UA-002"]);
    expect(seen.get("from")).toBe("2026-11-27T22:00:00Z");
    expect(seen.get("to")).toBe("2026-11-30T23:59:00Z");
    expect(seen.get("threat_actor")).toBe("TA-001");
    expect(seen.get("author")).toBe("j.okafor");
    expect(seen.get("attack_pattern")).toBe("T1021.001");
    expect(seen.get("citations")).toBe("without");
    expect(seen.get("kind")).toBe("network");
    expect(seen.get("text")).toBe("rclone");
    expect(screen.getByText("Active filters (10)")).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Clear all" }));
    expect(screen.queryByText(/Active filters/)).not.toBeInTheDocument();
  });

  it("adds a Host filter from the Host picker", async () => {
    serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    const bar = screen.getByRole("form", { name: "Timeline filters" });
    await user.click(within(bar).getByRole("button", { name: "Host" }));
    await user.click(screen.getByRole("button", { name: /HO-003 fs-fin-01/ }));
    expect(
      await screen.findByRole("button", { name: "Remove filter Host: HO-003 fs-fin-01" }),
    ).toBeInTheDocument();
    expect(within(bar).getByRole("button", { name: "Remove Host HO-003" })).toBeInTheDocument();
    await user.click(within(bar).getByRole("button", { name: "Remove Host HO-003" }));
    expect(screen.queryByText(/Active filters/)).not.toBeInTheDocument();
  });

  it("offers + User Account like + Host, and says so when there is none to add", async () => {
    serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    const bar = screen.getByRole("form", { name: "Timeline filters" });
    await user.click(within(bar).getByRole("button", { name: "User Account" }));
    await user.click(screen.getByRole("button", { name: /UA-002/ }));
    expect(
      await screen.findByRole("button", { name: /Remove filter User Account: UA-002/ }),
    ).toBeInTheDocument();
    await user.click(within(bar).getByRole("button", { name: "User Account" }));
    expect(screen.getByText("None to add")).toBeInTheDocument();
  });

  it("shows, hides and reorders columns; Time is always first and cannot be hidden", async () => {
    serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    expect(screen.getByText("7 of 13 columns shown")).toBeInTheDocument();
    await user.click(screen.getByRole("button", { name: "Columns" }));
    const dialog = screen.getByRole("dialog", { name: "Columns" });
    expect(within(dialog).getByRole("checkbox", { name: "Time" })).toBeDisabled();
    expect(
      within(dialog)
        .getAllByRole("checkbox")
        .map((c) => c.id),
    ).toEqual(COLUMNS.map((c) => `c-${c.key}`));
    await user.click(within(dialog).getByRole("checkbox", { name: "Precision" }));
    await user.click(within(dialog).getByRole("checkbox", { name: "Author" }));
    await screen.findByRole("columnheader", { name: "Author" });
    expect(heads()).not.toContain("Precision");
    expect(heads()[1]).toMatch(/^Time/);
    within(dialog).getByRole("button", { name: "Drag to reorder Author" }).focus();
    for (let i = 0; i < 2; i++) await user.keyboard("{ArrowUp}");
    await screen.findByText("7 of 13 columns shown");
    expect(heads().slice(2, 5)).toEqual(["Event", "Author", "Description"]);
    expect(
      within(dialog)
        .getAllByRole("checkbox")
        .map((c) => c.id.slice(2)),
    ).toEqual([
      "time",
      "precision",
      "event",
      "author",
      "recorded_at",
      "description",
      "host",
      "user_account",
      "threat_actor",
      "attack_pattern",
      "citations",
      "review_state",
      "import",
    ]);
    await user.click(within(dialog).getByRole("button", { name: "Reset to default" }));
    await screen.findByRole("columnheader", { name: "Precision" });
    expect(heads()).not.toContain("Author");
  });

  it("saves the filter with its column set under a name", async () => {
    const api = serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline?rs=accepted&cols=time,author");
    await screen.findByRole("heading", { name: "4 of 140 Events" });
    await user.click(screen.getByRole("button", { name: /Save filter and columns/ }));
    await user.type(screen.getByLabelText("Name"), "Accepted by author");
    await user.click(screen.getByRole("button", { name: "Save" }));
    const post = api.calls.find((c) => c.method === "POST" && c.path.endsWith("/timeline/filters"));
    expect(post?.body).toMatchObject({
      name: "Accepted by author",
      columns: ["time", "author"],
      filters: { review_state: ["accepted"] },
    });
  });

  it("applies a saved filter, restoring its filters and columns", async () => {
    serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    await user.click(await screen.findByRole("button", { name: "Skewed Hosts" }));
    expect(
      await screen.findByRole("button", { name: "Remove filter Host: HO-003 fs-fin-01" }),
    ).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "Skewed Hosts" })).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    expect(await screen.findByText("3 of 13 columns shown")).toBeInTheDocument();
  });

  it("is read-only: a Viewer sees no write controls and rows have no editors", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    expect(screen.queryByRole("button", { name: /Add Event/ })).not.toBeInTheDocument();
    expect(
      screen.queryByRole("button", { name: /Save filter and columns/ }),
    ).not.toBeInTheDocument();
    const table = screen.getByRole("table", { name: /Timeline of/ });
    expect(within(table).queryAllByRole("textbox")).toHaveLength(0);
    expect(screen.getByRole("link", { name: "Export" })).toBeInTheDocument();
  });

  it("records an Event with its precision, original timestamp and zone", async () => {
    const api = serve();
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/timeline");
    await screen.findByText("EVT-106");
    await user.click(screen.getByRole("button", { name: "Add Event" }));
    const form = screen.getByRole("form", { name: "Add Event" });
    await user.type(within(form).getByLabelText("Description"), "Share enumerated");
    await user.type(within(form).getByLabelText("Original timestamp"), "2026-11-28 03:36:00");
    await user.type(within(form).getByLabelText("Time (UTC)"), "2026-11-28 03:36");
    await user.selectOptions(within(form).getByLabelText("Precision"), "minute");
    await user.selectOptions(within(form).getByLabelText("Event kind"), "network");
    await user.click(within(form).getByRole("button", { name: "Save Event" }));
    const post = api.calls.find((c) => c.method === "POST" && c.path.endsWith("/events"));
    expect(post?.body).toMatchObject({
      description: "Share enumerated",
      original_timestamp: "2026-11-28 03:36:00",
      time: "2026-11-28T03:36:00Z",
      precision: "minute",
      kind: "network",
      source_zone: "UTC",
    });
  });
});
