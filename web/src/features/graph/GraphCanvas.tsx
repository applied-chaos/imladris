import type { KeyboardEvent } from "react";
import type { GraphEdge, GraphNode } from "./api";
import { labelPoint } from "./labels";
import { HEIGHT, type Point, WIDTH } from "./layout";

const SHAPES: Record<GraphNode["kind"], string> = {
  host: "n-host",
  ip_address: "n-ip",
  domain_name: "n-domain-name",
  network: "n-network",
  service: "n-ip",
  file: "n-file",
  user_account: "n-user-account",
  identity: "n-identity",
  threat_actor: "n-threat-actor",
  exposure: "n-exposure",
};

export const SHAPE_DEFS = (
  <>
    <g id="n-host">
      <rect x="-16" y="-12" width="32" height="24" rx="2" />
      <path fill="none" d="M-16 -4H16" />
    </g>
    <g id="n-ip">
      <circle r="14" />
    </g>
    <g id="n-domain-name">
      <rect x="-20" y="-9" width="40" height="18" rx="9" />
    </g>
    <g id="n-file">
      <path d="M-11-15H4L11-8V15H-11Z" />
      <path fill="none" d="M4-15V-8H11" />
    </g>
    <g id="n-user-account">
      <path d="M-8-14H8L16 0 8 14H-8L-16 0Z" />
    </g>
    <g id="n-identity">
      <circle cy="-6" r="6" />
      <path d="M-12 14a12 10 0 0 1 24 0Z" />
    </g>
    <g id="n-threat-actor">
      <path d="M0-15 15 11H-15Z" />
    </g>
    <g id="n-exposure">
      <path d="M-14-6 0-14 14-6V6L0 14-14 6Z" />
    </g>
    <g id="n-network">
      <ellipse rx="20" ry="12" />
      <ellipse rx="10" ry="5" />
    </g>
  </>
);

function verdictClass(n: GraphNode): string {
  const counted = n.verdicts.filter((v) => v.review_state !== "rejected");
  const accepted = counted.some((v) => v.review_state === "accepted");
  const bad = counted.some((v) => v.verdict === "malicious" || v.verdict === "suspicious");
  return `g-verdict ${accepted ? (bad ? "bad" : "ok") : "proposed"}`;
}

const CHAR_WIDTH = 6.5;

function VerdictWord(props: { node: GraphNode }) {
  const { node } = props;
  const counted = node.verdicts.filter((v) => v.review_state !== "rejected");
  if (counted.length === 0) return null;
  const accepted = counted.some((v) => v.review_state === "accepted");
  const words = [...new Set(counted.map((v) => v.verdict))].join(", ");
  const word = accepted ? words : `${words} · proposed`;
  const x = -(18 + word.length * CHAR_WIDTH) / 2;
  return (
    <g className={verdictClass(node)} data-testid={`verdict-mark-${node.code}`}>
      <title>{node.verdicts.map((v) => `${v.code} ${v.verdict}`).join(", ")}</title>
      <svg x={x} y="59" width="14" height="14" aria-hidden="true">
        <use href="/static/symbols.svg#i-warn" />
      </svg>
      <text className="nv" x={x + 18} y="70">
        {word}
      </text>
    </g>
  );
}

const activate = (fn: () => void) => (e: KeyboardEvent) => {
  if (e.key === "Enter" || e.key === " ") {
    e.preventDefault();
    fn();
  }
};

function toward(from: Point, to: Point, by: number): Point {
  const d = Math.hypot(to.x - from.x, to.y - from.y) || 1;
  return { x: from.x + ((to.x - from.x) / d) * by, y: from.y + ((to.y - from.y) / d) * by };
}

function route(
  edge: GraphEdge,
  from: Point,
  to: Point,
  bend: number,
  text: string,
  nodes: Point[],
) {
  const len = Math.hypot(to.x - from.x, to.y - from.y) || 1;
  const side = edge.source < edge.target ? 1 : -1;
  const control = {
    x: (from.x + to.x) / 2 - ((to.y - from.y) / len) * bend * side,
    y: (from.y + to.y) / 2 + ((to.x - from.x) / len) * bend * side,
  };
  const start = toward(from, control, 22);
  const end = toward(to, control, 24);
  const label = labelPoint(start, control, end, text, nodes);
  return { d: `M${start.x} ${start.y}Q${control.x} ${control.y} ${end.x} ${end.y}`, label };
}

export function GraphCanvas(props: {
  nodes: GraphNode[];
  edges: GraphEdge[];
  positions: Map<string, Point>;
  selectedEdge: string | null;
  selectedNode: string | null;
  zoom: number;
  description: string;
  onEdge: (code: string) => void;
  onNode: (code: string) => void;
  onExpand: (code: string) => void;
  showVerdicts: boolean;
}) {
  const { positions, zoom } = props;
  const w = WIDTH / zoom;
  const h = HEIGHT / zoom;
  const pairs = new Map<string, string[]>();
  for (const e of props.edges) {
    const key = [e.source, e.target].sort().join("|");
    pairs.set(key, [...(pairs.get(key) ?? []), e.code]);
  }
  const nodePoints = [...positions.values()];
  return (
    <svg
      className="g"
      viewBox={`${(WIDTH - w) / 2} ${(HEIGHT - h) / 2} ${w} ${h}`}
      preserveAspectRatio="xMidYMid meet"
      role="group"
      aria-labelledby="g-desc"
    >
      <desc id="g-desc">{props.description}</desc>
      <defs>
        <marker
          id="arr"
          viewBox="0 0 10 10"
          refX="9"
          refY="5"
          markerWidth="8"
          markerHeight="8"
          orient="auto"
        >
          <path className="arrow-head" d="M0 1 10 5 0 9Z" />
        </marker>
        <marker
          id="arr-p"
          viewBox="0 0 10 10"
          refX="9"
          refY="5"
          markerWidth="8"
          markerHeight="8"
          orient="auto"
        >
          <path className="arrow-head arrow-head--proposed" d="M0 1 10 5 0 9Z" />
        </marker>
        {SHAPE_DEFS}
      </defs>
      {props.edges.map((e) => {
        const from = positions.get(e.source);
        const to = positions.get(e.target);
        if (!from || !to) return null;
        const siblings = pairs.get([e.source, e.target].sort().join("|")) ?? [];
        const bend = (siblings.indexOf(e.code) - (siblings.length - 1) / 2) * 60;
        const sel = props.selectedEdge === e.code;
        const text = sel ? `${e.code} ${e.type}` : e.type;
        const { d, label } = route(e, from, to, bend, text, nodePoints);

        const select = () => props.onEdge(e.code);
        const proposed = e.review_state === "proposed" ? " proposed" : "";
        return (
          <g
            key={e.code}
            role="button"
            tabIndex={0}
            aria-pressed={sel}
            aria-label={`${e.code} ${e.source} ${e.type} ${e.target}`}
            onClick={select}
            onKeyDown={activate(select)}
            style={{ cursor: "pointer", outline: "none" }}
          >
            <path d={d} fill="none" stroke="transparent" strokeWidth="14" />
            {sel && <path className="g-halo" d={d} />}
            <path
              className={`${sel ? "g-edge sel" : "g-edge"}${proposed}`}
              d={d}
              markerEnd={proposed ? "url(#arr-p)" : "url(#arr)"}
            />
            <text
              className={`${sel ? "g-el sel" : "g-el"}${proposed}`}
              x={label.x}
              y={label.y}
              textAnchor="middle"
            >
              {text}
            </text>
          </g>
        );
      })}
      {props.nodes.map((n) => {
        const p = positions.get(n.code);
        if (!p) return null;
        const sel = props.selectedNode === n.code;
        const select = () => props.onNode(n.code);
        return (
          <g key={n.code}>
            <g
              className={["g-node", sel && "sel", n.review_state === "proposed" && "proposed"]
                .filter(Boolean)
                .join(" ")}
              transform={`translate(${p.x} ${p.y})`}
              role="button"
              tabIndex={0}
              aria-pressed={sel}
              aria-label={`${n.code} ${n.name}`}
              onClick={select}
              onKeyDown={activate(select)}
              style={{ cursor: "pointer", outline: "none" }}
            >
              {sel && <circle className="selring" r="28" />}
              <use href={`#${SHAPES[n.kind]}`} />
              {props.showVerdicts && n.verdicts.length > 0 && <VerdictWord node={n} />}
              <text className="nc" x="0" y="38" textAnchor="middle">
                {n.code}
              </text>
              <text className="nn" x="0" y="52" textAnchor="middle">
                {n.name}
              </text>
            </g>
            {n.hidden_neighbours > 0 && (
              <g
                className="g-exp"
                transform={`translate(${p.x + 22} ${p.y - 14})`}
                role="button"
                tabIndex={0}
                aria-label={`Expand ${n.code} by one hop, adds ${n.hidden_neighbours} ${n.hidden_neighbours === 1 ? "node" : "nodes"}`}
                onClick={() => props.onExpand(n.code)}
                onKeyDown={activate(() => props.onExpand(n.code))}
                style={{ cursor: "pointer", outline: "none" }}
              >
                <circle r="9" />
                <path d="M-4 0H4M0-4V4" />
                <text x="14" y="4">
                  +{n.hidden_neighbours}
                </text>
              </g>
            )}
          </g>
        );
      })}
    </svg>
  );
}
