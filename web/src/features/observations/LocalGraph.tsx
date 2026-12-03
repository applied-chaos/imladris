import type { ObservationDetail } from "./api";
import { type Kind, kindLabel, neighbours } from "./format";

const CX = 170;
const CY = 172;
const RADIUS = 96;
const MAX_NEIGHBOURS = 8;

const SHAPES: Record<Kind, string> = {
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

interface Spoke {
  code: string;
  kind: Kind;
  name: string;
  types: string[];
  direction: "outgoing" | "incoming";
  proposed: boolean;
}

function spokes(detail: ObservationDetail): Spoke[] {
  const byKey = new Map<string, Spoke>();
  for (const n of neighbours(detail)) {
    const key = `${n.code}:${n.direction}`;
    const spoke = byKey.get(key);
    if (spoke) {
      spoke.types.push(n.type);
      spoke.proposed &&= n.proposed;
    } else byKey.set(key, { ...n, types: [n.type] });
  }
  return [...byKey.values()];
}

export function LocalGraph(props: { detail: ObservationDetail }) {
  const { detail } = props;
  const all = spokes(detail);
  const shown = all.slice(0, MAX_NEIGHBOURS);
  const description = shown
    .map((s) => `${s.code} ${s.types.join(", ")} (${s.direction})`)
    .join("; ");

  return (
    <>
      <svg className="g" viewBox="0 0 340 340" role="img" aria-labelledby="l-desc">
        <desc id="l-desc">
          One-hop graph around {detail.code}
          {description ? `: ${description}.` : ": no Relationships yet."}
        </desc>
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
            <path d="M-8-14H8L16 0 8 14H-8L-16 0Z" />
            <path fill="none" d="M-9 0H9" />
          </g>
          <g id="n-exposure">
            <circle r="14" />
            <path fill="none" d="M0-8V2M0 6V8" />
          </g>
          <g id="n-network">
            <ellipse rx="20" ry="12" />
            <ellipse rx="10" ry="5" />
          </g>
        </defs>
        <g className="rings">
          <circle className="ring" cx={CX} cy={CY} r="64" />
          <circle className="ring" cx={CX} cy={CY} r="128" />
        </g>
        {shown.map((s, i) => {
          const angle = (2 * Math.PI * i) / shown.length - Math.PI / 2 - Math.PI / 4;
          const x = CX + RADIUS * 1.2 * Math.cos(angle);
          const y = CY + RADIUS * 1.2 * Math.sin(angle);
          const [from, to] =
            s.direction === "outgoing"
              ? [
                  [CX, CY],
                  [x, y],
                ]
              : [
                  [x, y],
                  [CX, CY],
                ];
          const [fx, fy] = from as [number, number];
          const [tx, ty] = to as [number, number];
          const len = Math.hypot(tx - fx, ty - fy);
          const ux = (tx - fx) / len;
          const uy = (ty - fy) / len;
          const x1 = fx + ux * 22;
          const y1 = fy + uy * 22;
          const x2 = tx - ux * 22;
          const y2 = ty - uy * 22;
          return (
            <g key={`${s.code}:${s.direction}`}>
              <path
                className={s.proposed ? "g-edge proposed" : "g-edge"}
                d={`M${x1} ${y1}L${x2} ${y2}`}
                markerEnd={s.proposed ? "url(#arr-p)" : "url(#arr)"}
              />
              <text
                className={s.proposed ? "g-el proposed" : "g-el"}
                x={(x1 + x2) / 2}
                y={(y1 + y2) / 2}
                textAnchor="middle"
              >
                {s.types.join(", ")}
              </text>
              <g className="g-node" transform={`translate(${x} ${y})`}>
                <use href={`#${SHAPES[s.kind]}`} />
                <text className="nc" x="0" y="34" textAnchor="middle">
                  {s.code}
                </text>
                <text className="nn" x="0" y="48" textAnchor="middle">
                  {s.name}
                </text>
              </g>
            </g>
          );
        })}
        <g className="g-node sel" transform={`translate(${CX} ${CY})`}>
          <circle className="selring" r="28" />
          <use href={`#${SHAPES[detail.kind]}`} />
          <text className="nc" x="0" y="42" textAnchor="middle">
            {detail.code}
          </text>
          <text className="nn" x="0" y="56" textAnchor="middle">
            {detail.name}
          </text>
        </g>
      </svg>
      {all.length > MAX_NEIGHBOURS && (
        <p className="hint">{all.length - MAX_NEIGHBOURS} more not drawn.</p>
      )}
      <dl className="legend" style={{ gridTemplateColumns: "auto 1fr" }}>
        <dt>Solid edge</dt>
        <dd>Relationship, pointing from source to target</dd>
        {all.some((s) => s.proposed) && (
          <>
            <dt style={{ color: "var(--proposed)" }}>Dashed edge</dt>
            <dd>proposed Relationship</dd>
          </>
        )}
      </dl>
      <p className="hint">{kindLabel(detail.kind)} at the centre.</p>
    </>
  );
}
