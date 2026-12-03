import type { SupportNode } from "./api";

export type ConfidenceChoice = "none" | "low" | "med" | "high" | "not stated";
export const CONFIDENCE_CHOICES: ConfidenceChoice[] = ["not stated", "none", "low", "med", "high"];
export const CONFIDENCE_VALUE: Record<ConfidenceChoice, number | null> = {
  "not stated": null,
  none: 0,
  low: 15,
  med: 50,
  high: 85,
};

export function choiceOf(label: string | null): ConfidenceChoice {
  return (label ?? "not stated") as ConfidenceChoice;
}

/** True when this branch of the chain ends in Evidence on every counted path. */
export function endsInEvidence(node: SupportNode): boolean {
  if (node.end === "evidence") return true;
  if (node.end) return false;
  const counted = node.children.filter((c) => c.counted);
  return counted.length > 0 && counted.every(endsInEvidence);
}

export function findNode(node: SupportNode, code: string): SupportNode | undefined {
  if (node.code === code) return node;
  for (const child of node.children) {
    const found = findNode(child, code);
    if (found) return found;
  }
  return undefined;
}

export function citesNoEvidence(root: SupportNode, code: string): boolean {
  const walk = (node: SupportNode): boolean =>
    (node.code === code && node.end === "no_evidence") || node.children.some(walk);
  return walk(root);
}

const KIND_LABEL: Record<SupportNode["kind"], string> = {
  evidence: "Evidence",
  relationship: "Relationship",
  finding: "Finding",
  event: "Event",
  verdict: "Verdict",
  reference_link: "Reference Data link",
};

export const supportKindLabel = (kind: SupportNode["kind"]) => KIND_LABEL[kind];
