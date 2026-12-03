import { useMemo, useState } from "react";
import { Link, useParams } from "react-router";
import { Icon } from "../../app/icon";
import { Loading, Work } from "../../app/shell";
import { useCurrentIncident } from "../incidents/IncidentLayout";
import { kindLabel } from "../observations/format";
import { type GraphEdge, type GraphNode, type GraphQuery, useGraph } from "./api";
import { GraphCanvas, SHAPE_DEFS } from "./GraphCanvas";
import { type LayoutName, layout } from "./layout";
import "../observations/observations.css";
import { AddCitation } from "./AddCitation";
import "./graph.css";

const DEPTHS = [1, 2, 3] as const;
const LAYOUTS: { id: LayoutName; label: string }[] = [
  { id: "force", label: "Force-directed" },
  { id: "layered", label: "Layered" },
  { id: "radial", label: "Radial from selected" },
];
const KEY_KINDS = [
  { kind: "host", shape: "n-host" },
  { kind: "ip_address", shape: "n-ip" },
  { kind: "domain_name", shape: "n-domain-name" },
  { kind: "network", shape: "n-network" },
  { kind: "service", shape: "n-ip" },
  { kind: "file", shape: "n-file" },
  { kind: "user_account", shape: "n-user-account" },
  { kind: "identity", shape: "n-identity" },
  { kind: "threat_actor", shape: "n-threat-actor" },
  { kind: "exposure", shape: "n-exposure" },
] as const;

function endpointText(n: GraphNode): string {
  const words = [
    ...new Set(n.verdicts.filter((v) => v.review_state !== "rejected").map((v) => v.verdict)),
  ];
  return words.length > 0 ? `${kindLabel(n.kind)}, ${words.join(", ")} Verdict` : kindLabel(n.kind);
}

const day = (ms: number) => new Date(ms).toISOString().slice(0, 10);

function Confidence(props: { edge: GraphEdge }) {
  const level = props.edge.confidence_label;
  if (!level) return <span className="muted">not stated</span>;
  return (
    <span className="confidence" data-level={level}>
      <i aria-hidden="true">
        <b />
      </i>
      {level}
    </span>
  );
}

export function GraphPage() {
  const { obsCode = "" } = useParams();
  const incident = useCurrentIncident();
  const [depth, setDepth] = useState<GraphQuery["depth"]>(2);
  const [expand, setExpand] = useState<string[]>([]);
  const [type, setType] = useState<string | null>(null);
  const [reviewState, setReviewState] = useState<GraphQuery["reviewState"]>("include_proposed");
  const [from, setFrom] = useState(0);
  const [to, setTo] = useState(100);
  const [arrangement, setArrangement] = useState<LayoutName>("force");
  const [zoom, setZoom] = useState(1);
  const [showVerdicts, setShowVerdicts] = useState(true);
  const [edgeCode, setEdgeCode] = useState<string | null>(null);
  const [nodeCode, setNodeCode] = useState<string | null>(null);
  const [now] = useState(() => Date.now());

  const start = Date.parse(incident.created_at);
  const at = (pct: number) => start + ((now - start) * pct) / 100;
  const query: GraphQuery = {
    root: obsCode,
    depth,
    expand,
    type,
    since: from > 0 ? new Date(at(from)).toISOString() : null,
    until: to < 100 ? new Date(at(to)).toISOString() : null,
    reviewState,
  };
  const { data: graph, error } = useGraph(incident.code, query);

  const centre = nodeCode && graph?.nodes.some((n) => n.code === nodeCode) ? nodeCode : obsCode;
  const positions = useMemo(
    () =>
      graph
        ? layout(
            arrangement,
            arrangement === "radial" ? centre : obsCode,
            graph.nodes.map((n) => n.code),
            graph.edges,
          )
        : new Map(),
    [graph, arrangement, centre, obsCode],
  );

  if (error && !graph) {
    return (
      <Work status={<span>Graph unavailable</span>}>
        <p role="alert" className="error">
          {error.message}
        </p>
      </Work>
    );
  }
  if (!graph) {
    return (
      <Work status={<span>Loading graph</span>}>
        <Loading what="graph" />
      </Work>
    );
  }

  const edge = graph.edges.find((e) => e.code === edgeCode) ?? null;
  const node = graph.nodes.find((n) => n.code === nodeCode) ?? null;
  const nameOf = (code: string) => graph.nodes.find((n) => n.code === code);
  const base = `/incidents/${incident.code}`;
  const change = (apply: () => void) => {
    apply();
    setEdgeCode(null);
  };
  const verdicts = graph.nodes.flatMap((n) =>
    n.verdicts.map((v) => ({ ...v, observation: n.code })),
  );
  const description = `Relationship graph for ${incident.code}: ${graph.nodes.length} Observations and ${graph.edges.length} Relationships around ${graph.root}.`;

  const aside = (
    <aside className="aside" aria-labelledby="sel-h">
      {edge ? (
        <>
          <div className="section-head">
            <h2 id="sel-h">Selected Relationship</h2>
            <span className="muted" style={{ marginLeft: "auto" }}>
              {graph.edges.findIndex((e) => e.code === edge.code) + 1} of {graph.edges.length}
            </span>
          </div>
          <div className="panel">
            <div className="panel-head">
              <span className="code">{edge.code}</span>
              <strong className="mono">{edge.type}</strong>
              <span
                className={edge.review_state === "proposed" ? "review review--proposed" : "review"}
                style={{ marginLeft: "auto" }}
              >
                {edge.review_state}
              </span>
            </div>
            <div className="panel-body section">
              <p style={{ margin: 0, color: "var(--text-strong)" }}>
                <Link className="code" to={`${base}/observations/${edge.source}`}>
                  {edge.source}
                </Link>{" "}
                {nameOf(edge.source)?.name} &rarr;{" "}
                <Link className="code" to={`${base}/observations/${edge.target}`}>
                  {edge.target}
                </Link>{" "}
                {nameOf(edge.target)?.name}
              </p>
              <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
                <dt>Review State</dt>
                <dd>
                  <span
                    className={
                      edge.review_state === "proposed" ? "review review--proposed" : "review"
                    }
                  >
                    {edge.review_state}
                  </span>
                  {edge.review_state === "proposed" && (
                    <>
                      {" "}
                      <span className="muted">not counted until accepted</span>
                    </>
                  )}
                </dd>
                <dt>Confidence</dt>
                <dd>
                  <Confidence edge={edge} />
                </dd>
                <dt>Author</dt>
                <dd>
                  {edge.author_kind === "agent" ? (
                    <span className="mark">
                      <Icon name="i-agent" />
                      {edge.created_by}
                    </span>
                  ) : (
                    edge.created_by
                  )}
                </dd>
              </dl>
              <div className="chips">
                {edge.review_state === "proposed" && (
                  <Link className="btn btn--sm" to={`${base}/review?claim=${edge.code}`}>
                    Review {edge.code}
                  </Link>
                )}
                {incident.your_role !== "viewer" && (
                  <AddCitation incident={incident.code} relationship={edge.code} />
                )}
              </div>
            </div>
          </div>
          <section className="section" aria-labelledby="cit-h">
            <div className="section-head">
              <h2 id="cit-h">Citations</h2>
              <span className="muted" style={{ marginLeft: "auto" }}>
                {edge.citations.length}
              </span>
            </div>
            {edge.citations.length === 0 ? (
              <p className="hint">No Citations yet.</p>
            ) : (
              <table className="table cites" aria-label={`Citations of ${edge.code}`}>
                <thead>
                  <tr>
                    <th scope="col">Stance</th>
                    <th scope="col">Evidence</th>
                    <th scope="col">Locator</th>
                  </tr>
                </thead>
                <tbody>
                  {edge.citations.map((c) => (
                    <tr key={c.id}>
                      <td>
                        <span className={`mark mark--${c.stance}`}>
                          <Icon name={c.stance === "supports" ? "supports" : "refutes"} />
                          {c.stance}
                        </span>
                      </td>
                      <td>
                        <Link className="code" to={`${base}/evidence/${c.evidence}`}>
                          {c.evidence}
                        </Link>
                        <span className="excerpt">
                          {c.restricted ? "Restricted Evidence" : c.evidence_title}
                        </span>
                      </td>
                      <td className="mono">
                        {c.locator}
                        {c.excerpt && <span className="excerpt">{c.excerpt}</span>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </section>
          <section className="section" aria-labelledby="ends-h">
            <div className="section-head">
              <h2 id="ends-h">Endpoints</h2>
            </div>
            <p className="muted" style={{ margin: 0, fontSize: "var(--t-sm)" }}>
              {[edge.source, edge.target].map((c, i) => {
                const n = nameOf(c);
                return (
                  <span key={c}>
                    {i > 0 && " · "}
                    <Link className="code" to={`${base}/observations/${c}`}>
                      {c}
                    </Link>{" "}
                    {n ? endpointText(n) : ""}
                  </span>
                );
              })}
            </p>
          </section>
        </>
      ) : (
        <>
          <div className="section-head">
            <h2 id="sel-h">Selected Relationship</h2>
          </div>
          <p className="hint">Select a Relationship in the graph to see its Citations.</p>
        </>
      )}
      {node && (
        <section className="section" aria-labelledby="node-h">
          <div className="section-head">
            <h2 id="node-h">Selected Observation</h2>
          </div>
          <p className="muted" style={{ margin: 0, fontSize: "var(--t-sm)" }}>
            <Link className="code" to={`${base}/observations/${node.code}`}>
              {node.code}
            </Link>{" "}
            {kindLabel(node.kind)} · {node.name}
          </p>
        </section>
      )}
      {showVerdicts && (
        <section className="section" aria-labelledby="vv-h">
          <div className="section-head">
            <h2 id="vv-h">Verdicts in view</h2>
            <span className="muted" style={{ marginLeft: "auto" }}>
              {verdicts.length}
            </span>
          </div>
          {verdicts.length === 0 ? (
            <p className="muted">No Verdicts on these Observations.</p>
          ) : (
            <ul className="rel">
              {verdicts.map((v) => (
                <li key={v.code} className={v.review_state === "proposed" ? "is-proposed" : ""}>
                  <div className="line">
                    <span className="code">{v.observation}</span>
                    <span
                      className={`mark mark--${v.review_state === "proposed" ? "proposed" : v.verdict === "malicious" ? "refuted" : "supported"}`}
                    >
                      <Icon name="i-warn" />
                      {v.verdict}
                    </span>
                    <span
                      className={
                        v.review_state === "accepted"
                          ? "review"
                          : `review review--${v.review_state}`
                      }
                    >
                      {v.review_state}
                    </span>
                    {v.confidence_label && (
                      <span className="confidence" data-level={v.confidence_label}>
                        <i aria-hidden="true">
                          <b />
                        </i>
                        {v.confidence_label}
                      </span>
                    )}
                  </div>
                  {v.created_by_agent && (
                    <span className="muted">
                      <Icon name="i-agent" style={{ width: 12, height: 12, verticalAlign: -2 }} />{" "}
                      {v.created_by}
                    </span>
                  )}
                </li>
              ))}
            </ul>
          )}
        </section>
      )}
      <section className="section" aria-labelledby="key-h">
        <div className="section-head">
          <h2 id="key-h">Key</h2>
        </div>
        <div className="keybox" role="group" aria-label="Node types">
          {KEY_KINDS.map((k) => (
            <span key={k.kind}>
              <svg viewBox="-20 -16 40 32" aria-hidden="true">
                <defs>{SHAPE_DEFS}</defs>
                <use href={`#${k.shape}`} />
              </svg>
              {kindLabel(k.kind)}
            </span>
          ))}
        </div>
      </section>
    </aside>
  );

  const nextHops = depth < 3 ? ` · ${depth + 1} hops adds ${graph.next_hop_adds}` : "";
  const proposedCount = graph.edges.filter((e) => e.review_state === "proposed").length;

  return (
    <Work
      aside={aside}
      mainClassName="main--canvas"
      status={
        edge ? (
          <>
            <b>{edge.code}</b>
            <span>
              Relationship · {edge.source} {edge.type} {edge.target}
            </span>
            <span>
              {edge.citations.length} {edge.citations.length === 1 ? "Citation" : "Citations"}
            </span>
            <span className="end">graph view is read-only · layout not saved</span>
          </>
        ) : (
          <>
            <b>{graph.root}</b>
            <span>Graph root</span>
            <span className="end">graph view is read-only · layout not saved</span>
          </>
        )
      }
    >
      <div className="tool" role="toolbar" aria-label="Graph controls">
        <div className="tool-row">
          <div className="field">
            <label htmlFor="f-type">Relationship type</label>
            <select
              className="select"
              id="f-type"
              value={type ?? ""}
              onChange={(e) => change(() => setType(e.target.value || null))}
            >
              <option value="">All types ({graph.available_types.length})</option>
              {graph.available_types.map((t) => (
                <option key={t} value={t}>
                  {t}
                </option>
              ))}
            </select>
          </div>
          <button
            className="chip"
            type="button"
            aria-pressed={showVerdicts}
            onClick={() => setShowVerdicts(!showVerdicts)}
          >
            <Icon name="i-check" style={{ width: 12, height: 12 }} />
            Show Verdicts
          </button>
          <div className="grp" role="group" aria-label="Review State">
            <span className="label">Review State</span>
            <button
              className="chip"
              type="button"
              aria-pressed={reviewState === "accepted"}
              onClick={() => change(() => setReviewState("accepted"))}
            >
              Accepted only
            </button>
            <button
              className="chip"
              type="button"
              aria-pressed={reviewState === "include_proposed"}
              onClick={() => change(() => setReviewState("include_proposed"))}
            >
              Include proposed
            </button>
          </div>
        </div>
        <div className="tool-row">
          <div className="grp" role="group" aria-label="Time range">
            <span className="label">Time range</span>
            <input
              type="range"
              aria-label="From"
              min="0"
              max="100"
              value={from}
              onChange={(e) => change(() => setFrom(Math.min(Number(e.target.value), to)))}
            />
            <span className="mono muted">{from === 0 ? day(start) : day(at(from))}</span>
            <input
              type="range"
              aria-label="To"
              min="0"
              max="100"
              value={to}
              onChange={(e) => change(() => setTo(Math.max(Number(e.target.value), from)))}
            />
            <span className="mono muted">{to === 100 ? "now" : day(at(to))}</span>
          </div>
          <div className="field">
            <label htmlFor="f-lay">Layout</label>
            <select
              className="select"
              id="f-lay"
              value={arrangement}
              onChange={(e) => {
                const next = LAYOUTS.find((l) => l.id === e.target.value);
                if (next) setArrangement(next.id);
              }}
            >
              {LAYOUTS.map((l) => (
                <option key={l.id} value={l.id}>
                  {l.label}
                </option>
              ))}
            </select>
          </div>
        </div>
        <div className="tool-row">
          <div className="depth" role="group" aria-label="Neighbourhood depth">
            <span className="label">Depth</span>
            <div className="chips">
              {DEPTHS.map((d) => (
                <button
                  key={d}
                  className="chip"
                  type="button"
                  aria-pressed={depth === d}
                  onClick={() => change(() => setDepth(d))}
                >
                  {d} {d === 1 ? "hop" : "hops"}
                </button>
              ))}
            </div>
            <span className="count-line">
              {graph.nodes.length} nodes{nextHops} · + expands a node
            </span>
          </div>
        </div>
      </div>
      <div className="canvas">
        <GraphCanvas
          nodes={graph.nodes}
          edges={graph.edges}
          positions={positions}
          selectedEdge={edgeCode}
          selectedNode={nodeCode}
          zoom={zoom}
          showVerdicts={showVerdicts}
          description={description}
          onEdge={(code) => setEdgeCode(code === edgeCode ? null : code)}
          onNode={(code) => setNodeCode(code === nodeCode ? null : code)}
          onExpand={(code) => change(() => setExpand((list) => [...list, code]))}
        />
        <div className="zoom" role="group" aria-label="Zoom">
          <button
            className="btn btn--sm"
            type="button"
            onClick={() => setZoom((z) => Math.max(0.5, z / 1.25))}
          >
            Out
          </button>
          <span className="mono">{Math.round(zoom * 100)}%</span>
          <button
            className="btn btn--sm"
            type="button"
            onClick={() => setZoom((z) => Math.min(3, z * 1.25))}
          >
            In
          </button>
          <button className="btn btn--sm" type="button" onClick={() => setZoom(1)}>
            Fit
          </button>
        </div>
        <span className="sum">
          {graph.nodes.length} of {graph.total_observations} Observations · {graph.edges.length}{" "}
          Relationships
          {proposedCount > 0 && ` · ${proposedCount} proposed`}
        </span>
      </div>
    </Work>
  );
}
