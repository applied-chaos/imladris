import { plural } from "../../app/format";
import { Icon, type IconName } from "../../app/icon";
import type { FindingDetail, SupportNode } from "./api";
import { endsInEvidence, supportKindLabel } from "./format";

type End = NonNullable<SupportNode["end"]>;

const ENDS: Record<End, { cls: string; icon: IconName; color: string; text: string }> = {
  evidence: { cls: "ok", icon: "fix", color: "var(--supports)", text: "ends in Evidence" },
  no_evidence: { cls: "open", icon: "dr", color: "var(--warn)", text: "no Evidence" },
  cycle: { cls: "open", icon: "dr", color: "var(--warn)", text: "cycle: depends on itself" },
  proposed: {
    cls: "prop",
    icon: "proposed",
    color: "var(--proposed)",
    text: "proposed, not counted",
  },
  rejected: { cls: "ref", icon: "refutes", color: "var(--refutes)", text: "rejected link" },
};

function End(props: { end: End }) {
  const e = ENDS[props.end];
  return (
    <p className={`end end--${e.cls}`}>
      <Icon name={e.icon} style={{ color: e.color }} />
      {e.text}
    </p>
  );
}

function Branches(props: {
  nodes: SupportNode[];
  selected: string;
  onSelect: (code: string) => void;
}) {
  const seen = new Map<string, number>();
  return (
    <ul>
      {props.nodes.map((c) => {
        const n = (seen.get(c.code) ?? 0) + 1;
        seen.set(c.code, n);
        return (
          <Branch
            key={`${c.code}#${n}`}
            node={c}
            selected={props.selected}
            onSelect={props.onSelect}
          />
        );
      })}
    </ul>
  );
}

function Branch(props: { node: SupportNode; selected: string; onSelect: (code: string) => void }) {
  const { node, selected } = props;
  const proposed = node.end === "proposed";
  return (
    <li className={proposed ? "is-proposed" : undefined}>
      <button
        type="button"
        className={`node${proposed ? " is-proposed" : ""}${node.code === selected ? " is-selected" : ""}`}
        aria-current={node.code === selected ? "true" : undefined}
        onClick={() => props.onSelect(node.code)}
      >
        <span className="code">{node.code}</span>
        <span className="kind">{supportKindLabel(node.kind)}</span>
        {proposed && <span className="review review--proposed">proposed</span>}
        {node.label && <span className="lbl">{node.label}</span>}
      </button>
      {node.end && <End end={node.end} />}
      {node.children.length > 0 && (
        <Branches nodes={node.children} selected={selected} onSelect={props.onSelect} />
      )}
    </li>
  );
}

export function SupportTree(props: {
  support: FindingDetail["support"];
  selected?: string;
  onSelect?: (code: string) => void;
  labelledBy?: string;
  label?: string;
}) {
  const { support } = props;
  const root = support.tree;
  const selected = props.selected ?? "";
  const onSelect = props.onSelect ?? (() => undefined);
  const counted = root.children.filter((c) => c.counted);
  const ok = root.children.filter(endsInEvidence).length;
  const supported = support.supported;
  return (
    <div className="tree" role="group" aria-labelledby={props.labelledBy} aria-label={props.label}>
      <button
        type="button"
        className={`node node--root${root.code === selected ? " is-selected" : ""}`}
        onClick={() => onSelect(root.code)}
      >
        <span className="code">{root.code}</span>
        <span className="kind">{supportKindLabel(root.kind)}</span>
        <span className="lbl">{root.label}</span>
      </button>
      <p className={`end ${supported ? "end--ok" : "end--open"}`}>
        <Icon
          name={supported ? "fix" : "dr"}
          style={{ color: supported ? "var(--supports)" : "var(--warn)" }}
        />
        {supported
          ? `Supported: ${plural(counted.length, "counted chain")}, all end in Evidence`
          : `Unsupported: ${ok} of ${root.children.length} chains end in Evidence`}
      </p>
      {root.children.length > 0 && (
        <Branches nodes={root.children} selected={selected} onSelect={onSelect} />
      )}
    </div>
  );
}

export function SupportChain(props: {
  detail: FindingDetail;
  selected: string;
  onSelect: (code: string) => void;
  children?: React.ReactNode;
}) {
  const { support } = props.detail;
  return (
    <aside className="aside" aria-labelledby="plot-h">
      <div className="section-head">
        <h2 id="plot-h">Support chain</h2>
        <span className="code muted" style={{ marginLeft: "auto" }}>
          {props.detail.code}
        </span>
      </div>
      <p className="rule">
        Supported: every supporting Citation traces back to Evidence. Proposed links don't count.{" "}
        <a href="#how-support">How support works</a>
      </p>
      <SupportTree
        support={support}
        selected={props.selected}
        onSelect={props.onSelect}
        labelledBy="plot-h"
      />
      <h3 className="grp">
        Refutes <span className="muted">shown, doesn't break support</span>
      </h3>
      {support.refuted_by.length === 0 ? (
        <p className="muted" style={{ margin: 0, fontSize: "var(--t-sm)" }}>
          No Citation refutes {props.detail.code}.
        </p>
      ) : (
        <div className="tree tree--flat">
          <ul>
            {support.refuted_by.map((r) => (
              <li key={r.code}>
                <button
                  type="button"
                  className={`node${r.code === props.selected ? " is-selected" : ""}`}
                  onClick={() => props.onSelect(r.code)}
                >
                  <span className="code">{r.code}</span>
                  <span className="kind">{supportKindLabel(r.kind)}</span>
                  {r.label && <span className="lbl">{r.label}</span>}
                </button>
                <p className="end end--ref">
                  <Icon name="refutes" style={{ color: "var(--refutes)" }} />
                  refutes: {r.label || r.code}
                </p>
              </li>
            ))}
          </ul>
        </div>
      )}
      <details className="how" id="how-support">
        <summary>How support works</summary>
        <p>A Finding is Supported when every chain of supporting Citations ends in Evidence.</p>
        <ul>
          <li>
            <Icon name="fix" style={{ color: "var(--supports)" }} />{" "}
            <strong>Ends in Evidence.</strong> The chain reaches an item of Evidence and counts.
          </li>
          <li>
            <Icon name="dr" style={{ color: "var(--warn)" }} /> <strong>No Evidence.</strong> A
            Relationship or Finding on the chain cites none, so the Finding is Unsupported.
          </li>
          <li>
            <Icon name="proposed" style={{ color: "var(--proposed)" }} /> <strong>Proposed.</strong>{" "}
            A link still awaiting review is dashed and not counted until accepted.
          </li>
        </ul>
        <p>
          <Icon name="refutes" style={{ color: "var(--refutes)" }} /> Refutes are listed apart. They
          don't break support, but answer them before the Report.
        </p>
      </details>
      {props.children}
    </aside>
  );
}
