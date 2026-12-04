import { fireEvent, screen, waitFor, within } from "@testing-library/react";
import userEvent from "@testing-library/user-event";
import { describe, expect, it } from "vitest";
import type { Schemas } from "../../app/http";
import { closestOf, evidence, fakeApi, incident, renderAt, reply } from "../../test/harness";

const GRAPH: Schemas["GraphOut"] = {
  root: "HO-003",
  depth: 2,
  total_observations: 88,
  next_hop_adds: 6,
  available_types: ["assigned-to", "communicates-with"],
  nodes: [
    {
      code: "HO-003",
      kind: "host",
      name: "fs-fin-01",
      author_kind: "human",
      review_state: "accepted",
      depth: 0,
      hidden_neighbours: 0,
      verdicts: [],
    },
    {
      code: "IP-012",
      kind: "ip_address",
      name: "185.220.101.47",
      author_kind: "human",
      review_state: "accepted",
      depth: 1,
      hidden_neighbours: 0,
      verdicts: [
        {
          code: "VD-001",
          verdict: "malicious",
          review_state: "accepted",
          confidence: 85,
          confidence_label: "high",
          created_by: "m.arden",
          created_by_agent: false,
        },
      ],
    },
    {
      code: "IP-014",
      kind: "ip_address",
      name: "10.20.4.11",
      author_kind: "human",
      review_state: "accepted",
      depth: 1,
      hidden_neighbours: 3,
      verdicts: [
        {
          code: "VD-006",
          verdict: "suspicious",
          review_state: "proposed",
          confidence: null,
          confidence_label: null,
          created_by: "agent:triage-bot",
          created_by_agent: true,
        },
      ],
    },
  ],
  edges: [
    {
      code: "RL-038",
      type: "communicates-with",
      source: "HO-003",
      target: "IP-012",
      start_time: null,
      stop_time: null,
      confidence: 50,
      confidence_label: "med",
      description: "",
      created_by: "agent:triage-bot",
      author_kind: "agent",
      review_state: "proposed",
      citations: [
        {
          id: "c1",
          evidence: "EV-031",
          evidence_title: "Sysmon EVTX export",
          restricted: false,
          stance: "supports",
          locator: "record 21377",
          excerpt: "NetworkConnect to 185.220.101.47:443",
        },
        {
          id: "c2",
          evidence: "EV-027",
          evidence_title: null,
          restricted: true,
          stance: "supports",
          locator: "",
          excerpt: "",
        },
      ],
    },
    {
      code: "RL-034",
      type: "assigned-to",
      source: "IP-014",
      target: "HO-003",
      start_time: null,
      stop_time: null,
      confidence: null,
      confidence_label: null,
      description: "",
      created_by: "m.arden",
      author_kind: "human",
      review_state: "accepted",
      citations: [],
    },
  ],
};

function serve() {
  return fakeApi({
    "GET /incidents": () => [incident()],
    "GET /incidents/INC-0031": () => incident(),
    "GET /incidents/INC-0031/graph": () => GRAPH,
  });
}

const queries = (api: ReturnType<typeof fakeApi>) =>
  api.calls.filter((c) => c.path.endsWith("/graph"));

describe("SCR-GRAPH proposed Observations", () => {
  it("draws a proposed Observation node dashed", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/graph": () => ({
        ...GRAPH,
        nodes: GRAPH.nodes.map((n) =>
          n.code === "IP-012" ? { ...n, review_state: "proposed" as const } : n,
        ),
      }),
    });
    renderAt("/incidents/INC-0031/observations/HO-003/graph");

    const proposed = await screen.findByRole("button", { name: "IP-012 185.220.101.47" });
    expect(proposed).toHaveClass("proposed");
    expect(screen.getByRole("button", { name: "HO-003 fs-fin-01" })).not.toHaveClass("proposed");
  });
});

describe("SCR-GRAPH", () => {
  it("draws the neighbourhood with the node and relationship counts", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    expect(await screen.findByRole("button", { name: "HO-003 fs-fin-01" })).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "IP-012 185.220.101.47" })).toBeInTheDocument();
    expect(screen.getByText(/3 of 88 Observations · 2 Relationships/)).toBeInTheDocument();
    expect(screen.getByText(/3 nodes · 3 hops adds 6/)).toBeInTheDocument();
    expect(screen.getByRole("button", { name: "2 hops" })).toHaveAttribute("aria-pressed", "true");
  });

  it("marks nodes with Verdicts and lists them, and the toggle hides both", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await screen.findByRole("button", { name: "HO-003 fs-fin-01" });
    const toggle = screen.getByRole("button", { name: "Show Verdicts" });
    expect(toggle).toHaveAttribute("aria-pressed", "true");
    expect(screen.getByTestId("verdict-mark-IP-012")).toHaveClass("bad");
    expect(screen.getByTestId("verdict-mark-IP-014")).toHaveClass("proposed");
    expect(screen.queryByTestId("verdict-mark-HO-003")).toBeNull();
    expect(within(screen.getByTestId("verdict-mark-IP-012")).getByText("malicious")).toBeVisible();
    expect(
      within(screen.getByTestId("verdict-mark-IP-014")).getByText("suspicious · proposed"),
    ).toBeVisible();
    const panel = screen.getByRole("heading", { name: "Verdicts in view" }).closest("section");
    expect(panel).not.toBeNull();
    expect(within(panel as HTMLElement).getByText("malicious")).toBeInTheDocument();
    expect(within(panel as HTMLElement).getByText("proposed")).toBeInTheDocument();
    expect(within(panel as HTMLElement).getByText("agent:triage-bot")).toBeInTheDocument();
    await userEvent.click(toggle);
    expect(toggle).toHaveAttribute("aria-pressed", "false");
    expect(screen.queryByTestId("verdict-mark-IP-012")).toBeNull();
    expect(screen.queryByRole("heading", { name: "Verdicts in view" })).toBeNull();
  });

  it("asks for another depth when a hop chip is chosen", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await screen.findByRole("button", { name: "HO-003 fs-fin-01" });
    await userEvent.click(screen.getByRole("button", { name: "3 hops" }));
    await waitFor(() => expect(queries(api).length).toBe(2));
    expect(screen.getByRole("button", { name: "3 hops" })).toHaveAttribute("aria-pressed", "true");
  });

  it("expands one node with its plus badge", async () => {
    const api = serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await userEvent.click(
      await screen.findByRole("button", { name: "Expand IP-014 by one hop, adds 3 nodes" }),
    );
    await waitFor(() => expect(queries(api).length).toBe(2));
  });

  it("filters by Relationship type and time range", async () => {
    const urls: string[] = [];
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/graph": ({ url }) => {
        urls.push(url.search);
        return GRAPH;
      },
    });
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await screen.findByRole("button", { name: "HO-003 fs-fin-01" });
    await userEvent.selectOptions(screen.getByLabelText("Relationship type"), "assigned-to");
    await waitFor(() => expect(urls.some((u) => u.includes("type=assigned-to"))).toBe(true));
    fireEvent.change(screen.getByLabelText("From"), { target: { value: "40" } });
    await waitFor(() => expect(urls.some((u) => u.includes("since="))).toBe(true));
  });

  it("shows the Citations of a selected Relationship, linking Evidence and hiding Restricted detail", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await userEvent.click(
      await screen.findByRole("button", { name: "RL-038 HO-003 communicates-with IP-012" }),
    );
    const table = await screen.findByRole("table", { name: "Citations of RL-038" });
    expect(within(table).getByRole("link", { name: "EV-031" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/evidence/EV-031",
    );
    expect(within(table).getByText("Sysmon EVTX export")).toBeInTheDocument();
    expect(within(table).getByText("Restricted Evidence")).toBeInTheDocument();
    expect(screen.getByText(/2 Citations/)).toBeInTheDocument();
  });

  it("explains an unreachable record", async () => {
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/graph": () => reply(404, { detail: "Observation not found" }),
    });
    renderAt("/incidents/INC-0031/observations/HO-099/graph");
    expect(await screen.findByRole("alert")).toBeInTheDocument();
  });

  it("draws proposed Relationships dashed and counts them", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    const proposed = await screen.findByRole("button", {
      name: "RL-038 HO-003 communicates-with IP-012",
    });
    expect(proposed.querySelector(".g-edge")).toHaveClass("proposed");
    expect(proposed.querySelector(".g-el")).toHaveClass("proposed");
    expect(
      screen
        .getByRole("button", { name: "RL-034 IP-014 assigned-to HO-003" })
        .querySelector(".g-edge"),
    ).not.toHaveClass("proposed");
    expect(screen.getByText(/2 Relationships · 1 proposed/)).toBeInTheDocument();
  });

  it("filters to accepted Relationships only", async () => {
    const urls: string[] = [];
    fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/graph": ({ url }) => {
        urls.push(url.search);
        return GRAPH;
      },
    });
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    const include = await screen.findByRole("button", { name: "Include proposed" });
    expect(include).toHaveAttribute("aria-pressed", "true");
    await userEvent.click(screen.getByRole("button", { name: "Accepted only" }));
    await waitFor(() => expect(urls.some((u) => u.includes("review_state=accepted"))).toBe(true));
    expect(screen.getByRole("button", { name: "Accepted only" })).toHaveAttribute(
      "aria-pressed",
      "true",
    );
  });

  it("shows Review State, agent Author and a Review link for a proposed Relationship", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await userEvent.click(
      await screen.findByRole("button", { name: "RL-038 HO-003 communicates-with IP-012" }),
    );
    expect(await screen.findByText("not counted until accepted")).toBeInTheDocument();
    expect(screen.getAllByText("agent:triage-bot").length).toBeGreaterThan(0);
    expect(screen.getByRole("link", { name: "Review RL-038" })).toHaveAttribute(
      "href",
      "/incidents/INC-0031/review?claim=RL-038",
    );
  });

  it("names the endpoints of the selected Relationship with their Verdicts", async () => {
    serve();
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await userEvent.click(
      await screen.findByRole("button", { name: "RL-038 HO-003 communicates-with IP-012" }),
    );
    const section = closestOf(await screen.findByRole("heading", { name: "Endpoints" }), "section");
    expect(within(section).getByText(/Host/)).toBeVisible();
    expect(within(section).getByText(/IP Address, malicious Verdict/)).toBeVisible();
  });

  it("adds a Citation to the selected Relationship", async () => {
    const api = fakeApi({
      "GET /incidents": () => [incident()],
      "GET /incidents/INC-0031": () => incident(),
      "GET /incidents/INC-0031/graph": () => GRAPH,
      "GET /incidents/INC-0031/evidence": () => [evidence({ code: "EV-031", title: "Sysmon" })],
      "POST /incidents/INC-0031/relationships/RL-038/citations": () => reply(201, {}),
    });
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await userEvent.click(
      await screen.findByRole("button", { name: "RL-038 HO-003 communicates-with IP-012" }),
    );
    await userEvent.click(await screen.findByRole("button", { name: "Add Citation" }));
    await userEvent.selectOptions(await screen.findByLabelText("Evidence"), "EV-031");
    await userEvent.type(screen.getByLabelText("Locator"), "record 5");
    await userEvent.click(screen.getByRole("button", { name: "Save Citation" }));
    await waitFor(() =>
      expect(api.calls.find((c) => c.method === "POST")?.body).toEqual({
        evidence: "EV-031",
        stance: "supports",
        locator: "record 5",
        excerpt: "",
      }),
    );
  });

  it("offers no Add Citation to a Viewer", async () => {
    fakeApi({
      "GET /incidents": () => [incident({ your_role: "viewer" })],
      "GET /incidents/INC-0031": () => incident({ your_role: "viewer" }),
      "GET /incidents/INC-0031/graph": () => GRAPH,
    });
    renderAt("/incidents/INC-0031/observations/HO-003/graph");
    await userEvent.click(
      await screen.findByRole("button", { name: "RL-038 HO-003 communicates-with IP-012" }),
    );
    await screen.findByRole("heading", { name: "Endpoints" });
    expect(screen.queryByRole("button", { name: "Add Citation" })).toBeNull();
  });
});
