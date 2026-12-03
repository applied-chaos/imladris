export type IconName =
  | "i-agent"
  | "i-check"
  | "i-clock"
  | "i-chevron"
  | "i-down"
  | "i-eye-off"
  | "i-filter"
  | "i-file"
  | "i-graph"
  | "fix"
  | "i-link"
  | "i-lock"
  | "i-merge"
  | "i-print"
  | "i-plus"
  | "i-search"
  | "i-undo"
  | "i-user"
  | "i-warn"
  | "i-x"
  | "dr"
  | "cocked"
  | "proposed"
  | "refutes"
  | "supports";

export function Icon(props: { name: IconName; className?: string; style?: React.CSSProperties }) {
  return (
    <svg aria-hidden="true" className={props.className} style={props.style}>
      <use href={`/static/symbols.svg#${props.name}`} />
    </svg>
  );
}
