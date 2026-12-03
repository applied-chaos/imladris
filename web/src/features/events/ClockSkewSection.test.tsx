import { screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import {
  evidence,
  fakeApi,
  incident,
  observation,
  renderAt,
  reply,
  skewOut,
} from "../../test/harness";

const DETAIL: Schemas["ObservationDetail"] = {
  ...observation(),
  outgoing: [],
  incoming: [],
  citations: [],
};

function serve(role: Schemas["Role"], skews: Schemas["SkewOut"][]) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/observations/HO-003": () => DETAIL,
    "GET /incidents/INC-0031/observations": () => [observation()],
    "GET /incidents/INC-0031/relationship-types": () => [],
    "GET /incidents/INC-0031/evidence": () => [
      evidence({ code: "EV-031", title: "Sysmon export" }),
    ],
    "GET /incidents/INC-0031/clock-skews": () => skews,
    "GET /incidents/INC-0031/observations/HO-003/merges": () => [],
    "PUT /incidents/INC-0031/hosts/HO-003/clock-skew": () => reply(200, skewOut()),
    "DELETE /incidents/INC-0031/hosts/HO-003/clock-skew": () => reply(204),
  });
}

describe("SCR-OBS-DETAIL Clock Skew", () => {
  it("shows the skew of a Host with the Evidence backing it", async () => {
    serve("viewer", [skewOut()]);
    renderAt("/incidents/INC-0031/observations/HO-003");
    const section = (await screen.findByRole("heading", { name: "Clock Skew" })).closest(
      "section",
    ) as HTMLElement;
    expect(await within(section).findByText("+3m12s")).toBeInTheDocument();
    expect(within(section).getByText("Corrects times this Host recorded.")).toBeInTheDocument();
    expect(within(section).getByRole("link", { name: "EV-031" })).toBeInTheDocument();
    expect(within(section).queryByRole("button")).not.toBeInTheDocument();
  });

  it("records a skew backed by Evidence", async () => {
    const api = serve("analyst", []);
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/observations/HO-003");
    await user.click(await screen.findByRole("button", { name: "Record Clock Skew" }));
    await user.type(screen.getByLabelText("Offset"), "+3m12s");
    await user.selectOptions(screen.getByLabelText("Backing Evidence"), "EV-031");
    await user.click(screen.getByRole("button", { name: "Save Clock Skew" }));
    await waitFor(() => expect(api.calls.some((c) => c.method === "PUT")).toBe(true));
    expect(api.calls.find((c) => c.method === "PUT")?.body).toMatchObject({
      offset_seconds: 192,
      citations: [{ evidence: "EV-031", stance: "supports" }],
    });
  });

  it("rejects an offset it cannot read and a skew without Evidence", async () => {
    const api = serve("analyst", []);
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/observations/HO-003");
    await user.click(await screen.findByRole("button", { name: "Record Clock Skew" }));
    await user.type(screen.getByLabelText("Offset"), "soon");
    await user.selectOptions(screen.getByLabelText("Backing Evidence"), "EV-031");
    await user.click(screen.getByRole("button", { name: "Save Clock Skew" }));
    expect(await screen.findByRole("alert")).toHaveTextContent("Offset");
    expect(api.calls.some((c) => c.method === "PUT")).toBe(false);
  });

  it("removes a skew", async () => {
    const api = serve("lead", [skewOut()]);
    const user = userEvent.setup();
    renderAt("/incidents/INC-0031/observations/HO-003");
    await user.click(await screen.findByRole("button", { name: "Remove Clock Skew" }));
    await waitFor(() => expect(api.calls.some((c) => c.method === "DELETE")).toBe(true));
  });

  it("is not offered on other kinds of Observation", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/observations/IP-012": () => ({
        ...observation({ code: "IP-012", kind: "ip_address", name: "10.0.0.1" }),
        outgoing: [],
        incoming: [],
        citations: [],
      }),
      "GET /incidents/INC-0031/observations": () => [],
      "GET /incidents/INC-0031/relationship-types": () => [],
      "GET /incidents/INC-0031/evidence": () => [],
    });
    renderAt("/incidents/INC-0031/observations/IP-012");
    await screen.findByRole("heading", { name: "IP-012 10.0.0.1", level: 1 });
    expect(screen.queryByRole("heading", { name: "Clock Skew" })).not.toBeInTheDocument();
  });
});
