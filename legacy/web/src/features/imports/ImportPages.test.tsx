import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, incident, renderAt, reply } from "../../test/harness";

const BATCH: Schemas["ImportDetail"] = {
  code: "IM-009",
  source: "EDR export",
  bundle_version: "1.0",
  sha256: "b41c7e0a92d35f68e1a7c04b93d5e2f81a6c07d94b3e5f20c8a1d7b6e49f0325",
  author: "agent:edr-import",
  author_kind: "agent",
  author_issuer: "s.patel",
  received_at: "2026-12-01T14:22:00Z",
  review_state: "proposed",
  records: 4,
  created: 4,
  matched: 0,
  warnings: 1,
  rolled_back_at: null,
  rolled_back_by: null,
  counts: [
    {
      type: "observation",
      records: 1,
      created: 1,
      matched: 0,
      review: { proposed: 1, accepted: 0, rejected: 0 },
    },
    {
      type: "event",
      records: 2,
      created: 2,
      matched: 0,
      review: { proposed: 2, accepted: 0, rejected: 0 },
    },
    {
      type: "relationship",
      records: 1,
      created: 1,
      matched: 0,
      review: { proposed: 1, accepted: 0, rejected: 0 },
    },
  ],
  validation_warnings: [{ message: "minute precision", count: 1, type: "event" }],
  duplicates: [{ code: "IP-019", of: "IP-014", value: "10.20.4.11" }],
};

const RECORDS: Schemas["ImportRecordsOut"] = {
  total: 4,
  items: [
    {
      code: "HO-008",
      type: "observation",
      record: "wks-fin-14",
      outcome: "created",
      warnings: [],
      review_state: "proposed",
      tombstoned: false,
    },
    {
      code: "EVT-121",
      type: "event",
      record: "Scheduled task created on fs-fin-01",
      outcome: "created",
      warnings: ["minute precision"],
      review_state: "proposed",
      tombstoned: false,
    },
  ],
};

const PREVIEW: Schemas["RollbackPreview"] = {
  code: "IM-009",
  counts: { observation: 1, event: 2, relationship: 1 },
  total: 4,
  dependents: [
    {
      claim: "FD-004",
      kind: "finding",
      author: "agent:triage-bot",
      author_kind: "agent",
      cites: "EVT-124",
      effect: "cited record tombstoned",
    },
    {
      claim: "RL-040",
      kind: "relationship",
      author: "m.arden",
      author_kind: "human",
      cites: "IP-019",
      effect: "cited record tombstoned",
    },
  ],
};

const PATH = "/incidents/INC-0031/imports";

function serve(role: Schemas["Role"] = "lead", batch = BATCH, extra = {}) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    [`GET ${PATH}/IM-009`]: () => batch,
    [`GET ${PATH}/IM-009/records`]: () => RECORDS,
    [`GET ${PATH}/IM-009/rollback-preview`]: () => PREVIEW,
    ...extra,
  });
}

describe("SCR-IMPORT Import detail", () => {
  it("shows the Author, source, version, hash, counts and warnings", async () => {
    serve();
    renderAt(`${PATH}/IM-009`);

    expect(
      await screen.findByRole("heading", {
        name: "IM-009 EDR export → Import Bundle v1.0",
        level: 1,
      }),
    ).toBeVisible();
    expect(screen.getByText("agent:edr-import")).toBeVisible();
    expect(screen.getByText("token issued by s.patel")).toBeVisible();
    expect(screen.getByText(BATCH.sha256)).toBeVisible();
    const counts = screen.getByRole("heading", { name: "Records by type" }).closest("section");
    if (!counts) throw new Error("no counts");
    expect(within(counts).getByText("2 proposed")).toBeVisible();
    const observations = within(counts).getByRole("row", { name: /Observations/ });
    expect(within(observations).getByText("1 proposed")).toBeVisible();
    expect(within(observations).getByText("0 accepted · 0 rejected")).toBeVisible();
    expect(screen.getByRole("button", { name: "Show 1 Event" })).toBeVisible();
    expect(screen.getByText(/Warnings do not block acceptance/)).toBeVisible();
  });

  it("suggests a Merge for a likely duplicate Observation", async () => {
    serve();
    renderAt(`${PATH}/IM-009`);

    const link = await screen.findByRole("link", { name: "Open Merge flow" });

    expect(link).toHaveAttribute(
      "href",
      "/incidents/INC-0031/observations/IP-019/merge?into=IP-014",
    );
    const callout = link.closest(".callout");
    expect(callout).toHaveTextContent("IP-019 duplicates IP-014 (10.20.4.11). Suggest Merge.");
  });

  it("lists records and filters them from a warning", async () => {
    const calls: string[] = [];
    serve("lead", BATCH, {
      [`GET ${PATH}/IM-009/records`]: ({ url }: { url: URL }) => {
        calls.push(url.search);
        return RECORDS;
      },
    });
    renderAt(`${PATH}/IM-009`);
    const table = await screen.findByRole("table", { name: "Records in IM-009" });

    expect(within(table).getByText("minute precision")).toBeVisible();
    expect(screen.getByText("Showing 2 of 4 records.")).toBeVisible();
    await userEvent.click(screen.getByRole("button", { name: "Show 1 Event" }));

    await waitFor(() => expect(calls.at(-1)).toContain("warning=minute+precision"));
    expect(calls.at(-1)).toContain("type=event");
    await userEvent.click(screen.getByRole("checkbox", { name: "Warnings only" }));
    await waitFor(() => expect(calls.at(-1)).toContain("warnings_only=true"));
  });

  it("keeps the rollback button disabled until the code is typed, then rolls back", async () => {
    const api = serve("lead", BATCH, {
      [`POST ${PATH}/IM-009/rollback`]: () => ({
        ...BATCH,
        rolled_back_at: "2026-12-03T10:00:00Z",
        rolled_back_by: "j.okafor",
      }),
    });
    renderAt(`${PATH}/IM-009`);
    const open = await screen.findByRole("button", { name: "Roll back Import" });
    expect(open).toHaveAttribute("aria-expanded", "false");

    await userEvent.click(open);

    const panel = await screen.findByRole("region", { name: "Roll back IM-009" });
    expect(
      await within(panel).findByText(
        "3 Citations by other Authors depend on these records and will be flagged".replace(
          "3",
          "2",
        ),
      ),
    ).toBeVisible();
    const deps = within(panel).getByRole("table", { name: "Dependent Citations" });
    expect(within(deps).getByText("FD-004")).toBeVisible();
    expect(within(deps).getAllByText("cited record tombstoned")).toHaveLength(2);
    const button = within(panel).getByRole("button", { name: "Roll back Import" });
    expect(button).toHaveAttribute("aria-disabled", "true");
    await userEvent.click(button);
    expect(api.calls.some((c) => c.method === "POST")).toBe(false);

    await userEvent.type(within(panel).getByLabelText("Type IM-009 to confirm"), "IM-009");
    expect(button).toHaveAttribute("aria-disabled", "false");
    await userEvent.click(button);

    await waitFor(() =>
      expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({ confirm: "IM-009" }),
    );
  });

  it("marks a rolled-back Import and restores a record on its own", async () => {
    const rolled = { ...BATCH, rolled_back_at: "2026-12-03T10:00:00Z", rolled_back_by: "j.okafor" };
    const api = serve("lead", rolled, {
      [`GET ${PATH}/IM-009/records`]: () => ({
        total: 1,
        items: [{ ...RECORDS.items[0], tombstoned: true }],
      }),
      [`POST ${PATH}/IM-009/records/HO-008/restore`]: () => ({
        ...RECORDS.items[0],
        tombstoned: false,
      }),
    });
    renderAt(`${PATH}/IM-009`);

    expect(await screen.findByText("IM-009 was rolled back")).toBeVisible();
    expect(screen.queryByRole("button", { name: "Roll back Import" })).toBeNull();
    await userEvent.click(await screen.findByRole("button", { name: "Restore HO-008" }));

    await waitFor(() => expect(api.calls.some((c) => c.path.endsWith("/restore"))).toBe(true));
  });

  it("accepts all valid claims and reports what stayed proposed", async () => {
    serve("lead", BATCH, {
      [`POST ${PATH}/IM-009/accept`]: () => ({
        accepted: ["RL-001"],
        skipped: [{ code: "EVT-003", reason: "no Evidence: EVT-003 cites nothing" }],
      }),
    });
    renderAt(`${PATH}/IM-009`);

    await userEvent.click(await screen.findByRole("button", { name: "Accept all valid" }));

    expect(await screen.findByText("Accepted 1 claim.")).toBeVisible();
    expect(screen.getByText(/stays proposed: no Evidence/)).toBeVisible();
  });

  it("hides write controls from a Viewer", async () => {
    serve("viewer");
    renderAt(`${PATH}/IM-009`);

    await screen.findByRole("table", { name: "Records in IM-009" });
    expect(screen.queryByRole("button", { name: "Roll back Import" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Accept all valid" })).toBeNull();
  });

  it("shows the API error when the rollback is refused", async () => {
    serve("lead", BATCH, {
      [`POST ${PATH}/IM-009/rollback`]: () =>
        reply(403, { detail: "Only a Lead or the Import's own Author can roll it back" }),
    });
    renderAt(`${PATH}/IM-009`);
    await userEvent.click(await screen.findByRole("button", { name: "Roll back Import" }));
    const panel = await screen.findByRole("region", { name: "Roll back IM-009" });
    await userEvent.type(within(panel).getByLabelText("Type IM-009 to confirm"), "IM-009");
    await userEvent.click(within(panel).getByRole("button", { name: "Roll back Import" }));

    expect(await screen.findByText(/Only a Lead or the Import's own Author/)).toBeVisible();
  });
});

describe("Imports list", () => {
  it("lists Imports with links to their detail", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      [`GET ${PATH}`]: () => [BATCH],
    });
    renderAt(PATH);

    const link = await screen.findByRole("link", { name: "IM-009" });
    expect(link).toHaveAttribute("href", `${PATH}/IM-009`);
    expect(screen.getByText("EDR export")).toBeVisible();
  });

  it("shows an empty state", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      [`GET ${PATH}`]: () => [],
    });
    renderAt(PATH);

    expect(await screen.findByText("No Imports yet.")).toBeVisible();
  });
});
