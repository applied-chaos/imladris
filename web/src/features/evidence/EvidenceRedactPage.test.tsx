import { screen, waitFor } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import {
  evidence,
  fakeApi,
  type Handler,
  incident,
  member,
  renderAt,
  reply,
} from "../../test/harness";

function serve(role: Schemas["Role"] = "analyst", extra: Record<string, Handler> = {}) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/members": () => [
      member({ username: "j.okafor", role: "lead" }),
      member({ username: "m.arden" }),
    ],
    "GET /incidents/INC-0031/evidence/EV-027": () =>
      evidence({ code: "EV-027", title: "Memory capture", restricted: true }),
    "GET /incidents/INC-0031/evidence/EV-028": () => evidence({ code: "EV-028" }),
    "GET /incidents/INC-0031/evidence/EV-028/custody": () => [],
    "GET /incidents/INC-0031/evidence/EV-028/preview": () => reply(415, { detail: "binary" }),
    ...extra,
  });
}

const PATH = "/incidents/INC-0031/evidence/EV-027/redact";

describe("Create Redaction", () => {
  it("uploads the redacted copy as a new item and opens it", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence/EV-027/redactions": () =>
        reply(201, evidence({ code: "EV-028", redacted_from: "EV-027" })),
    });
    const router = renderAt(PATH);

    expect(await screen.findByRole("heading", { name: "Create Redaction" })).toBeVisible();
    expect(
      screen.getByText(/Produces a new Evidence item linked redacted-from EV-027/),
    ).toBeVisible();
    expect(await screen.findByLabelText("Title")).toHaveValue("Memory capture, redacted");

    await userEvent.upload(
      screen.getByLabelText("Redacted file"),
      new File(["clean"], "mem-redacted.raw"),
    );
    await userEvent.click(screen.getByRole("button", { name: "Save redacted copy" }));

    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toMatchObject({
      title: "Memory capture, redacted",
      type: "log_extract",
    });
    await waitFor(() =>
      expect(router.state.location.pathname).toBe("/incidents/INC-0031/evidence/EV-028"),
    );
  });

  it("shows the API's reason and stays on the form", async () => {
    serve("analyst", {
      "POST /incidents/INC-0031/evidence/EV-027/redactions": () =>
        reply(422, { detail: "The redacted copy is identical to the original" }),
    });
    const router = renderAt(PATH);
    await userEvent.upload(
      await screen.findByLabelText("Redacted file"),
      new File(["same"], "x.raw"),
    );
    await userEvent.click(screen.getByRole("button", { name: "Save redacted copy" }));

    expect(await screen.findByText("The redacted copy is identical to the original")).toBeVisible();
    expect(router.state.location.pathname).toBe(PATH);
  });

  it("will not save without a file", async () => {
    const api = serve();
    renderAt(PATH);
    await userEvent.click(await screen.findByRole("button", { name: "Save redacted copy" }));

    expect(await screen.findByText("Choose the redacted file.")).toBeVisible();
    expect(api.calls.some((c) => c.method === "POST")).toBe(false);
  });

  it("tells Viewers they cannot create a Redaction", async () => {
    serve("viewer");
    renderAt(PATH);

    expect(await screen.findByText("Viewers cannot create a Redaction")).toBeVisible();
  });
});
