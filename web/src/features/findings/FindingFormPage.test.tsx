import { screen } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import { fakeApi, finding, incident, renderAt, reply } from "../../test/harness";

function serve(extra: Record<string, () => unknown> = {}) {
  return fakeApi({
    "GET /incidents": () => [incident()],
    "GET /incidents/INC-0031": () => incident(),
    "POST /incidents/INC-0031/findings": () => reply(201, finding({ code: "FD-010" })),
    "GET /incidents/INC-0031/findings/FD-010": () => finding({ code: "FD-010" }),
    ...extra,
  });
}

describe("New Finding", () => {
  it("states a Finding and opens it so Citations can be added", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/findings/new");

    await userEvent.type(await screen.findByLabelText("Statement"), "rclone was used");
    await userEvent.type(screen.getByLabelText("Narrative"), "Seen on fs-fin-01.");
    await userEvent.click(screen.getByRole("radio", { name: "med" }));
    await userEvent.click(screen.getByRole("button", { name: "Create Finding" }));

    expect(await screen.findByRole("heading", { level: 1, name: /FD-010/ })).toBeVisible();
    expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
      statement: "rclone was used",
      narrative: "Seen on fs-fin-01.",
      confidence: 50,
      citations: [],
    });
  });

  it("shows the API's reason when it is refused", async () => {
    serve({
      "POST /incidents/INC-0031/findings": () =>
        reply(403, { detail: "Requires the analyst role" }),
    });
    renderAt("/incidents/INC-0031/findings/new");
    await userEvent.type(await screen.findByLabelText("Statement"), "x");
    await userEvent.click(screen.getByRole("button", { name: "Create Finding" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("Requires the analyst role");
  });
});
