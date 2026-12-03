import { Icon, type IconName } from "../../app/icon";
import type { FindingSummary } from "./api";

const STATE: Record<FindingSummary["state"], { icon: IconName; label: string }> = {
  supported: { icon: "fix", label: "Supported" },
  unsupported: { icon: "dr", label: "Unsupported" },
  refuted: { icon: "cocked", label: "Refuted" },
};

export function SupportMark(props: { state: FindingSummary["state"] }) {
  const { icon, label } = STATE[props.state];
  return (
    <span className={`mark mark--${props.state}`}>
      <Icon name={icon} />
      {label}
    </span>
  );
}

export function StanceMark(props: { stance: "supports" | "refutes" }) {
  return (
    <span className={`mark mark--${props.stance}`}>
      <Icon name={props.stance} />
      {props.stance}
    </span>
  );
}

export function ConfidenceBadge(props: { level: FindingSummary["confidence_label"] }) {
  if (!props.level) return <span className="muted">not stated</span>;
  return (
    <span className="confidence" data-level={props.level}>
      <i aria-hidden="true">
        <b />
      </i>
      {props.level}
    </span>
  );
}

export function ReviewMark(props: { state: FindingSummary["review_state"] }) {
  return (
    <span className={props.state === "proposed" ? "review review--proposed" : "review"}>
      {props.state}
    </span>
  );
}

export function AuthorMark(props: { name: string; kind: FindingSummary["author_kind"] }) {
  if (props.kind !== "agent") return <>{props.name}</>;
  return (
    <span className="mark">
      <Icon name="i-agent" />
      {props.name}
    </span>
  );
}
