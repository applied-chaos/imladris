import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, ME, renderAt, reply } from "../../test/harness";

const ADMIN = { ...ME, username: "k.mensah", is_admin: true };

const HASH = "e5b20a7c4d3f19aa6b1c8e02f47d5a93c10be86d27f4a5319d4c680000000000";

function overview(): Schemas["RetentionOverviewOut"] {
  return {
    default_years: 2,
    allowed_years: [1, 2, 3, 5],
    closed: [
      {
        code: "INC-0030",
        title: "Payroll phishing wave",
        status: "closed",
        closed_at: "2026-11-20T10:00:00Z",
        set_by: "j.okafor",
        years: 2,
        expires_at: "2028-11-20T10:00:00Z",
        purge: "not_yet",
      },
      {
        code: "INC-0019",
        title: "Compromised build runner",
        status: "closed",
        closed_at: "2023-06-02T10:00:00Z",
        set_by: "a.vance",
        years: 3,
        expires_at: "2026-06-02T10:00:00Z",
        purge: "eligible",
      },
      {
        code: "INC-0012",
        title: "Contractor VPN credential theft",
        status: "closed",
        closed_at: "2023-03-01T16:30:00Z",
        set_by: "a.vance",
        years: 3,
        expires_at: "2026-03-01T16:30:00Z",
        purge: "purged",
      },
    ],
    tombstones: [
      {
        code: "INC-0012",
        title: "Contractor VPN credential theft",
        opened_at: "2023-02-06T10:41:00Z",
        closed_at: "2023-03-01T16:30:00Z",
        purged_at: "2026-09-14T14:02:00Z",
        purged_by: "k.mensah",
        retention_years: 3,
        retention_set_by: "a.vance",
        expires_at: "2026-03-01T16:30:00Z",
        manifest: [
          { code: "EV-001", sha256: "7d41c0e9".padEnd(64, "0"), size_bytes: 1, stored: true },
        ],
        manifest_sha256: "7d41c0e9".padEnd(64, "b"),
        bytes_removed: true,
      },
    ],
  };
}

function preview(overrides: Partial<Schemas["PurgePreviewOut"]> = {}): Schemas["PurgePreviewOut"] {
  return {
    code: "INC-0019",
    title: "Compromised build runner",
    closed_at: "2023-06-02T10:00:00Z",
    expires_at: "2026-06-02T10:00:00Z",
    eligible: true,
    evidence_items: 18,
    evidence_bytes: 1_300_000_000,
    case_data: [
      { label: "Observations", count: 54 },
      { label: "Findings", count: 7 },
    ],
    manifest_hashes: 18,
    manifest_sha256: HASH,
    ...overrides,
  };
}

function serve(extra: Parameters<typeof fakeApi>[0] = {}) {
  return fakeApi({
    "GET /admin/retention": overview,
    "GET /admin/retention/incidents/INC-0019/purge": () => preview(),
    "GET /admin/retention/incidents/INC-0030/purge": () =>
      preview({ code: "INC-0030", title: "Payroll phishing wave", eligible: false }),
    ...extra,
  });
}

describe("SCR-RETENTION Retention and Purge", () => {
  it("lists closed Incidents with their Purge state and keeps the tombstone", async () => {
    serve();
    renderAt("/admin/retention", { me: ADMIN });

    const table = within(await screen.findByRole("table"));
    const row = (code: string) => table.getByText(code).closest("tr") as HTMLElement;
    expect(within(row("INC-0030")).getByText("not yet")).toBeVisible();
    expect(within(row("INC-0019")).getByText("eligible")).toBeVisible();
    expect(within(row("INC-0012")).getByText("purged")).toBeVisible();
    expect(within(row("INC-0019")).getByText("a.vance")).toBeVisible();
    expect(within(row("INC-0019")).getByText("3 years")).toBeVisible();

    const tombs = within(screen.getByRole("region", { name: "Tombstones" }));
    expect(tombs.getByText("k.mensah, Admin")).toBeVisible();
    expect(tombs.getByText(/1 Evidence hash ·/)).toBeVisible();
    expect(screen.getByText("1 eligible · 1 not yet · 1 purged")).toBeVisible();
    expect(screen.getByText(/never its contents/)).toBeVisible();
  });

  it("shows what a Purge removes and keeps for the first eligible Incident", async () => {
    serve();
    renderAt("/admin/retention", { me: ADMIN });

    const panel = within(await screen.findByRole("complementary", { name: /Purge INC-0019/ }));
    expect(await panel.findByText(/18 items, 1\.2 GB/)).toBeVisible();
    expect(
      panel.getByText(/54 Observations, 7 Findings, Chain of Custody and audit entries/),
    ).toBeVisible();
    expect(panel.getByText(/18 Evidence hashes, manifest/)).toBeVisible();
  });

  it("keeps Purge disabled until the typed code matches exactly, then purges", async () => {
    const api = serve({
      "POST /admin/retention/incidents/INC-0019/purge": () => overview().tombstones[0],
    });
    renderAt("/admin/retention", { me: ADMIN });

    const button = await screen.findByRole("button", { name: "Purge INC-0019" });
    expect(button).toBeDisabled();
    const input = screen.getByLabelText("Type INC-0019 to confirm");
    await userEvent.type(input, "INC-001");
    expect(button).toBeDisabled();
    expect(screen.getByText("Does not match INC-0019 yet.")).toBeVisible();
    await userEvent.type(input, "9");
    expect(screen.getByText("Matches INC-0019.")).toBeVisible();
    expect(button).toBeEnabled();
    await userEvent.click(button);

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/admin/retention/incidents/INC-0019/purge",
        body: { confirm: "INC-0019" },
      }),
    );
  });

  it("will not purge an Incident whose Retention Period has not expired", async () => {
    serve();
    renderAt("/admin/retention", { me: ADMIN });

    await userEvent.click(await screen.findByRole("button", { name: "INC-0030" }));
    const button = await screen.findByRole("button", { name: "Purge INC-0030" });
    await userEvent.type(screen.getByLabelText("Type INC-0030 to confirm"), "INC-0030");
    expect(button).toBeDisabled();
    expect(button).toHaveAccessibleDescription(
      "Not available: the Retention Period has not expired.",
    );
  });

  it("shows the API's refusal", async () => {
    serve({
      "POST /admin/retention/incidents/INC-0019/purge": () =>
        reply(409, { detail: "Only a closed Incident can be purged" }),
    });
    renderAt("/admin/retention", { me: ADMIN });

    await userEvent.type(await screen.findByLabelText("Type INC-0019 to confirm"), "INC-0019");
    await userEvent.click(screen.getByRole("button", { name: "Purge INC-0019" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("Only a closed Incident");
  });

  it("saves the default Retention Period", async () => {
    const api = serve({
      "PUT /admin/retention/default": () => ({ ...overview(), default_years: 5 }),
    });
    renderAt("/admin/retention", { me: ADMIN });

    await userEvent.selectOptions(
      await screen.findByLabelText("Default for new Incidents"),
      "5 years",
    );
    await userEvent.click(screen.getByRole("button", { name: "Save default" }));
    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "PUT",
        path: "/admin/retention/default",
        body: { years: 5 },
      }),
    );
  });

  it("is for Admins only", async () => {
    const api = serve();
    renderAt("/admin/retention");

    expect(await screen.findByText("Only an Admin can manage retention.")).toBeVisible();
    expect(api.calls).toEqual([]);
  });

  it("is linked from the Incident list for an Admin", async () => {
    fakeApi({ "GET /incidents": () => [] });
    renderAt("/", { me: ADMIN });
    expect(await screen.findByRole("link", { name: "Retention and Purge" })).toHaveAttribute(
      "href",
      "/admin/retention",
    );
  });
});
