import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { fakeApi, type Handler, incident, renderAt, reply } from "../../test/harness";

const NAMES = ["open", "contained", "eradicated", "recovered", "closed"] as const;

function status(
  current: (typeof NAMES)[number],
  overrides: Partial<Schemas["IncidentStatusOut"]> = {},
): Schemas["IncidentStatusOut"] {
  const at = NAMES.indexOf(current);
  const times = ["2026-11-28T09:20:00Z", "2026-11-30T11:05:00Z", "2026-12-01T10:00:00Z"];
  return {
    status: current,
    since: times[Math.min(at, 1)] ?? times[0] ?? "",
    next: NAMES[at + 1] ?? null,
    read_only: current === "closed",
    close_blocked:
      current === "recovered"
        ? null
        : "An Incident must pass through recovered before it can close.",
    phases: NAMES.map((name, i) => ({
      status: name,
      state: i < at ? "done" : i === at ? "current" : "next",
      reached_at: i === 0 ? (times[0] ?? null) : i <= at ? (times[1] ?? null) : null,
    })),
    changes: [
      ...(at === 0
        ? []
        : [
            {
              event: "EVT-118",
              at: "2026-11-30T11:05:00Z",
              from_status: "open" as const,
              to_status: "contained" as const,
              kind: "advance" as const,
              note: "VPN account svc_backup disabled.",
              by: "j.okafor",
            },
          ]),
      {
        event: "EVT-115",
        at: "2026-11-28T09:20:00Z",
        from_status: null,
        to_status: "open" as const,
        kind: "advance" as const,
        note: "Incident opened",
        by: "j.okafor",
      },
    ],
    retention:
      current === "closed"
        ? {
            years: 2,
            closed_at: "2026-12-01T10:00:00Z",
            expires_at: "2028-12-01T10:00:00Z",
            set_by: "j.okafor",
          }
        : null,
    default_retention_years: 2,
    ...overrides,
  };
}

function serve(
  current: (typeof NAMES)[number],
  role: Schemas["Role"] = "lead",
  extra: Record<string, Handler> = {},
) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role, status: current })],
    "GET /incidents/INC-0031": () => incident({ your_role: role, status: current }),
    "GET /incidents/INC-0031/status": () => status(current),
    ...extra,
  });
}

describe("SCR-INC-STATUS Incident Status controls", () => {
  it("shows the phases, the Events for each change and the audit", async () => {
    serve("contained");
    renderAt("/incidents/INC-0031/status");

    expect(
      await screen.findByRole("heading", {
        name: "Contained since 2026-11-30 11:05 UTC",
        level: 1,
      }),
    ).toBeVisible();
    const steps = within(screen.getByRole("navigation", { name: "Incident Status phases" }));
    expect(steps.getByText("contained").closest("li")).toHaveAttribute("aria-current", "step");
    expect(steps.getByText("(done)")).toBeVisible();
    expect(steps.getAllByText("not yet")).toHaveLength(3);

    const events = within(screen.getByRole("region", { name: "Status changes as Events" }));
    expect(events.getByText("EVT-118")).toBeVisible();
    expect(events.getByText("VPN account svc_backup disabled.")).toBeVisible();
    expect(events.getByText("EVT-115")).toBeVisible();
    const audit = within(screen.getByRole("region", { name: "Audit" }));
    expect(audit.getByText("Incident opened")).toBeVisible();
    expect(audit.getByText("none")).toBeVisible();
    expect(screen.getByText("2 status changes · read-write")).toBeVisible();
    expect(screen.getByText("next: eradicated")).toBeVisible();
    expect(screen.getByRole("navigation", { name: "Breadcrumb" })).toHaveTextContent(
      "Incidents/INC-0031/Incident Status",
    );
  });

  it("lets a Lead move to the next phase with a note", async () => {
    const api = serve("contained", "lead", {
      "POST /incidents/INC-0031/status": () => status("eradicated"),
    });
    renderAt("/incidents/INC-0031/status");

    const note = await screen.findByLabelText("Note for the Event");
    await userEvent.type(note, "Malware removed");
    await userEvent.click(screen.getByRole("button", { name: "Move to eradicated" }));

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/incidents/INC-0031/status",
        body: { to: "eradicated", note: "Malware removed" },
      }),
    );
  });

  it("explains why Close Incident is unavailable before recovered", async () => {
    serve("contained");
    renderAt("/incidents/INC-0031/status");

    const close = await screen.findByRole("button", { name: "Close Incident" });
    expect(close).toBeDisabled();
    expect(close).toHaveAccessibleDescription(
      "Not available: an Incident must pass through recovered before it can close.",
    );
  });

  it("closes from recovered using the note", async () => {
    const api = serve("recovered", "lead", {
      "POST /incidents/INC-0031/status": () => status("closed"),
    });
    renderAt("/incidents/INC-0031/status");

    expect(screen.queryByRole("button", { name: /^Move to/ })).not.toBeInTheDocument();
    await userEvent.type(await screen.findByLabelText("Note for the Event"), "Handed back");
    await userEvent.click(screen.getByRole("button", { name: "Close Incident" }));

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/incidents/INC-0031/status",
        body: { to: "closed", note: "Handed back", retention_years: 2 },
      }),
    );
  });

  it("lets a Lead pick the Retention Period when closing", async () => {
    const api = serve("recovered", "lead", {
      "POST /incidents/INC-0031/status": () => status("closed"),
    });
    renderAt("/incidents/INC-0031/status");

    await userEvent.type(await screen.findByLabelText("Note for the Event"), "Handed back");
    const period = screen.getByLabelText("Retention Period");
    expect(period).toHaveValue("2");
    await userEvent.selectOptions(period, "5 years");
    await userEvent.click(screen.getByRole("button", { name: "Close Incident" }));

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/incidents/INC-0031/status",
        body: { to: "closed", note: "Handed back", retention_years: 5 },
      }),
    );
  });

  it("offers no Retention Period before the Incident can close, and shows it once closed", async () => {
    serve("contained");
    renderAt("/incidents/INC-0031/status");
    await screen.findByLabelText("Note for the Event");
    expect(screen.queryByLabelText("Retention Period")).not.toBeInTheDocument();
  });

  it("shows a closed Incident's Retention Period", async () => {
    serve("closed");
    renderAt("/incidents/INC-0031/status");
    expect(
      await screen.findByText("Retention Period: 2 years, set by j.okafor, expires 2028-12-01."),
    ).toBeVisible();
  });

  it("shows the API's refusal", async () => {
    serve("contained", "lead", {
      "POST /incidents/INC-0031/status": () => reply(422, { detail: "Not the next phase" }),
    });
    renderAt("/incidents/INC-0031/status");

    await userEvent.type(await screen.findByLabelText("Note for the Event"), "x");
    await userEvent.click(screen.getByRole("button", { name: "Move to eradicated" }));

    expect(await screen.findByRole("alert")).toHaveTextContent("Not the next phase");
  });

  it("offers a closed Incident's Lead a reopen with a note, and says it is read-only", async () => {
    const api = serve("closed", "lead", {
      "POST /incidents/INC-0031/status/reopen": () => status("open"),
    });
    renderAt("/incidents/INC-0031/status");

    expect(await screen.findByText(/2 status changes · read-only/)).toBeVisible();
    expect(screen.queryByRole("button", { name: "Close Incident" })).not.toBeInTheDocument();
    await userEvent.type(screen.getByLabelText("Why reopen"), "Beaconing resumed");
    await userEvent.click(screen.getByRole("button", { name: "Reopen Incident" }));

    await waitFor(() =>
      expect(api.calls).toContainEqual({
        method: "POST",
        path: "/incidents/INC-0031/status/reopen",
        body: { note: "Beaconing resumed" },
      }),
    );
  });

  it("marks a closed Incident read-only on every page and hides write controls", async () => {
    serve("closed", "lead", {
      "GET /incidents/INC-0031/members": () => [],
      "GET /incidents/INC-0031/audit": () => [],
    });
    renderAt("/incidents/INC-0031/members");

    const note = await screen.findByRole("note");
    expect(note).toHaveTextContent("This Incident is closed and read-only.");
    expect(within(note).getByRole("link", { name: "Incident Status" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/status",
    );
    expect(screen.queryByRole("button", { name: "Add member" })).not.toBeInTheDocument();
  });

  it("tells a closed Incident's non-Lead that a Lead can reopen it", async () => {
    serve("closed", "analyst", {
      "GET /incidents/INC-0031/members": () => [],
      "GET /incidents/INC-0031/audit": () => [],
    });
    renderAt("/incidents/INC-0031/members");

    expect(await screen.findByRole("note")).toHaveTextContent("A Lead can reopen it.");
  });

  it("gives non-Leads the history without the controls", async () => {
    serve("contained", "analyst");
    renderAt("/incidents/INC-0031/status");

    await screen.findByText("EVT-118");
    expect(screen.queryByLabelText("Note for the Event")).not.toBeInTheDocument();
    expect(screen.queryByRole("button", { name: "Close Incident" })).not.toBeInTheDocument();
    expect(screen.getAllByText("Only a Lead can change Incident Status.")).not.toHaveLength(0);
  });
});
