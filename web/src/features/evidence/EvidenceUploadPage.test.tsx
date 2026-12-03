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

const ABC_SHA = "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad";

function serve(role: Schemas["Role"] = "analyst", extra: Record<string, Handler> = {}) {
  return fakeApi({
    "GET /incidents": () => [incident({ your_role: role })],
    "GET /incidents/INC-0031": () => incident({ your_role: role }),
    "GET /incidents/INC-0031/members": () => [
      member({ username: "j.okafor", role: "lead" }),
      member({ username: "m.arden" }),
    ],
    "GET /incidents/INC-0031/evidence": () => [
      evidence({ code: "EV-031", title: "fs-fin-01 Sysmon EVTX export", sha256: ABC_SHA }),
      evidence({ code: "EV-017", title: "Partial extract", superseded_by: ["EV-031"] }),
    ],
    "GET /incidents/INC-0031/evidence/EV-032": () => evidence({ code: "EV-032" }),
    "GET /incidents/INC-0031/evidence/EV-032/custody": () => [],
    "GET /incidents/INC-0031/evidence/EV-032/preview": () => reply(415, { detail: "binary" }),
    ...extra,
  });
}

async function fillProvenance() {
  await userEvent.type(screen.getByLabelText("Title"), "Sysmon export");
  await userEvent.type(screen.getByLabelText("Source system"), "fs-fin-01");
  await userEvent.clear(screen.getByLabelText("Date"));
  await userEvent.type(screen.getByLabelText("Date"), "2026-11-30");
  await userEvent.clear(screen.getByLabelText("Time"));
  await userEvent.type(screen.getByLabelText("Time"), "19:45");
}

const chooseFile = (content = "abc", name = "export.evtx") =>
  userEvent.upload(screen.getByLabelText("File to upload"), new File([content], name));

describe("SCR-EV-UPLOAD Add Evidence", () => {
  it("hashes the chosen file in the browser and shows the hash before saving", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/new");
    expect(await screen.findByRole("heading", { name: "Add Evidence", level: 1 })).toBeVisible();
    expect(screen.getByText("Evidence is immutable after saving.")).toBeVisible();

    await chooseFile();

    expect(await screen.findByText(ABC_SHA)).toBeVisible();
    expect(screen.getByText(/SHA-256 computed in your browser/)).toBeVisible();
    expect(screen.getByText("export.evtx")).toBeVisible();
    expect(screen.getByRole("progressbar", { name: "SHA-256 progress" })).toHaveAttribute(
      "aria-valuenow",
      "100",
    );
  });

  it("uploads the file with its provenance and the browser's hash, then opens the new item", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence": () => reply(201, evidence({ code: "EV-032" })),
    });
    const router = renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });
    await chooseFile();
    await screen.findByText(ABC_SHA);
    await fillProvenance();
    await userEvent.selectOptions(screen.getByLabelText("Type"), "log_extract");
    await userEvent.selectOptions(screen.getByLabelText("Collected by"), "j.okafor");

    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    await waitFor(() =>
      expect(router.state.location.pathname).toBe("/incidents/INC-0031/evidence/EV-032"),
    );
    const post = api.calls.find((c) => c.method === "POST");
    expect(post?.body).toMatchObject({
      title: "Sysmon export",
      type: "log_extract",
      source_system: "fs-fin-01",
      collection_method: "Exported with wevtutil epl",
      collected_at: "2026-11-30T19:45:00.000Z",
      collected_by: "j.okafor",
      sha256: ABC_SHA,
    });
    expect(post?.body).toMatchObject({ file: expect.objectContaining({ name: "export.evtx" }) });
  });

  it("shows hashing progress, and says so when the file cannot be read", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });
    const unreadable = new File(["abc"], "locked.evtx");
    Object.defineProperty(unreadable, "slice", {
      value: () => ({ arrayBuffer: () => Promise.reject(new Error("read failed")) }),
    });

    await userEvent.upload(screen.getByLabelText("File to upload"), unreadable);

    expect(await screen.findByRole("alert")).toHaveTextContent(
      "Could not compute the SHA-256: read failed",
    );
    expect(screen.queryByText(/Computing SHA-256/)).toBeNull();
    expect(screen.getByRole("progressbar", { name: "SHA-256 progress" })).toHaveAttribute(
      "aria-valuenow",
      "0",
    );
  });

  it("ignores the result for a file you replaced while it was still hashing", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });
    let release: (bytes: ArrayBuffer) => void = () => undefined;
    const slow = new File(["zzz"], "slow.evtx");
    Object.defineProperty(slow, "slice", {
      value: () => ({
        arrayBuffer: () => new Promise<ArrayBuffer>((resolve) => (release = resolve)),
      }),
    });
    const input = screen.getByLabelText("File to upload");

    await userEvent.upload(input, slow);
    await userEvent.upload(input, new File(["abc"], "fast.evtx"));
    await screen.findByText(ABC_SHA);
    release(new TextEncoder().encode("zzz").buffer);
    await new Promise((resolve) => setTimeout(resolve, 0));

    expect(screen.getByText(ABC_SHA)).toBeVisible();
    expect(screen.getByText("fast.evtx")).toBeVisible();
    expect(screen.queryByText("slow.evtx")).toBeNull();
  });

  it("will not save without a source system", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });
    await chooseFile();
    await screen.findByText(ABC_SHA);
    await userEvent.type(screen.getByLabelText("Title"), "Sysmon export");

    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    expect(await screen.findByText("Enter the source system.")).toBeVisible();
    expect(api.calls.some((c) => c.method === "POST")).toBe(false);
  });

  it("reads the collection time in the chosen timezone and says what will be stored", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence": () => reply(201, evidence({ code: "EV-032" })),
    });
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });
    await chooseFile();
    await screen.findByText(ABC_SHA);
    await fillProvenance();

    await userEvent.selectOptions(screen.getByLabelText("Timezone"), "America/New_York");

    expect(screen.getByText("Stored as 2026-12-01 00:45 UTC.")).toBeVisible();
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));
    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toMatchObject({
      collected_at: "2026-12-01T00:45:00.000Z",
    });
  });

  it("warns when the hash is already in the Incident, naming the item", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    await chooseFile();

    const warning = await screen.findByRole("alert");
    expect(warning).toHaveTextContent("Same sha256 as EV-031 already in this Incident.");
    expect(warning).toHaveTextContent("Saving adds a second copy");
    expect(screen.getByRole("link", { name: "EV-031" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-031",
    );
  });

  it("registers a large item by hash and external location without a file", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence/register": () => reply(201, evidence({ code: "EV-032" })),
    });
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    await userEvent.click(screen.getByRole("radio", { name: /Register by hash/ }));
    await userEvent.type(screen.getByLabelText("SHA-256"), ABC_SHA.toUpperCase());
    await userEvent.type(screen.getByLabelText("Size"), "16 GB");
    await userEvent.type(screen.getByLabelText("External location"), "sealed drive 7");
    await fillProvenance();
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    await waitFor(() => expect(api.calls.some((c) => c.path.endsWith("/register"))).toBe(true));
    expect(api.calls.find((c) => c.path.endsWith("/register"))?.body).toMatchObject({
      sha256: ABC_SHA,
      size_bytes: 17_179_869_184,
      external_location: "sealed drive 7",
      title: "Sysmon export",
      collected_at: "2026-11-30T19:45:00.000Z",
    });
  });

  it("does not offer the register fields until Register by hash is chosen", async () => {
    serve();
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    expect(screen.getByLabelText("SHA-256")).toBeDisabled();
    await userEvent.click(screen.getByRole("radio", { name: /Register by hash/ }));
    expect(screen.getByLabelText("SHA-256")).toBeEnabled();
  });

  it("pre-selects the item being superseded and sends it", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence": () => reply(201, evidence({ code: "EV-032" })),
    });
    renderAt("/incidents/INC-0031/evidence/new?supersedes=EV-017");
    await screen.findByRole("heading", { name: "Add Evidence" });

    expect(await screen.findByLabelText(/Supersedes/)).toHaveValue("EV-017");
    expect(
      screen.getByRole("option", { name: "EV-017 Partial extract (already superseded)" }),
    ).toBeVisible();
    await chooseFile();
    await screen.findByText(ABC_SHA);
    await fillProvenance();
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toMatchObject({
      supersedes: "EV-017",
    });
  });

  it("shows the API's reason when saving fails and stays on the form", async () => {
    serve("analyst", {
      "POST /incidents/INC-0031/evidence": () =>
        reply(422, { detail: "sha256 does not match the uploaded bytes" }),
    });
    const router = renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });
    await chooseFile("different", "other.bin");
    await screen.findByText(/SHA-256 computed in your browser/);
    await fillProvenance();
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    expect(await screen.findByText("sha256 does not match the uploaded bytes")).toBeVisible();
    expect(router.state.location.pathname).toBe("/incidents/INC-0031/evidence/new");
  });

  it("will not save without a file or a title", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    expect(await screen.findByText("Choose a file to upload.")).toBeVisible();
    expect(api.calls.some((c) => c.method === "POST")).toBe(false);
  });

  it("tells Viewers they cannot add Evidence", async () => {
    serve("viewer");
    renderAt("/incidents/INC-0031/evidence/new");

    expect(await screen.findByText("Viewers cannot add Evidence")).toBeVisible();
    expect(screen.queryByRole("button", { name: "Save Evidence" })).toBeNull();
  });

  it("is not restricted unless the Restricted switch is on", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence": () => reply(201, evidence({ code: "EV-032" })),
    });
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    expect(screen.getByRole("switch", { name: /Restricted/ })).not.toBeChecked();
    expect(screen.queryByLabelText("Add named member")).toBeNull();
    await chooseFile();
    await screen.findByText(ABC_SHA);
    await fillProvenance();
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).not.toHaveProperty("restricted_to");
  });

  it("restricts to named members, always including you, and lets you remove others", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence": () => reply(201, evidence({ code: "EV-032" })),
    });
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    await userEvent.click(screen.getByRole("switch", { name: /Restricted/ }));
    expect(screen.getByText("you")).toBeVisible();
    await userEvent.selectOptions(screen.getByLabelText("Add named member"), "m.arden");
    const chip = screen.getByRole("button", { name: /m.arden/ });
    expect(chip).toHaveAttribute("aria-pressed", "true");
    await userEvent.click(chip);
    expect(screen.queryByRole("button", { name: /m.arden/ })).toBeNull();
    await userEvent.selectOptions(screen.getByLabelText("Add named member"), "m.arden");

    await chooseFile();
    await screen.findByText(ABC_SHA);
    await fillProvenance();
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    await waitFor(() => expect(api.calls.some((c) => c.method === "POST")).toBe(true));
    expect(api.calls.find((c) => c.method === "POST")?.body).toMatchObject({
      restricted_to: "m.arden",
    });
  });

  it("sends restricted_to as a list when registering by hash", async () => {
    const api = serve("analyst", {
      "POST /incidents/INC-0031/evidence/register": () => reply(201, evidence({ code: "EV-032" })),
    });
    renderAt("/incidents/INC-0031/evidence/new");
    await screen.findByRole("heading", { name: "Add Evidence" });

    await userEvent.click(screen.getByRole("radio", { name: /Register by hash/ }));
    await userEvent.type(screen.getByLabelText("SHA-256"), ABC_SHA);
    await userEvent.type(screen.getByLabelText("Size"), "16 GB");
    await userEvent.type(screen.getByLabelText("External location"), "sealed drive 7");
    await fillProvenance();
    await userEvent.click(screen.getByRole("switch", { name: /Restricted/ }));
    await userEvent.selectOptions(screen.getByLabelText("Add named member"), "m.arden");
    await userEvent.click(screen.getByRole("button", { name: "Save Evidence" }));

    await waitFor(() => expect(api.calls.some((c) => c.path.endsWith("/register"))).toBe(true));
    expect(api.calls.find((c) => c.path.endsWith("/register"))?.body).toMatchObject({
      restricted_to: ["j.okafor", "m.arden"],
    });
  });
});
