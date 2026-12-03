import {
  CONFIDENCE_LABELS,
  type ConfidenceLabel,
  CONFIDENCE_VALUE as OBSERVATION_CONFIDENCE_VALUE,
} from "../observations/format";
import type { SupportNode } from "./api";

export type ConfidenceChoice = ConfidenceLabel | "not stated";
export const CONFIDENCE_CHOICES: readonly ConfidenceChoice[] = ["not stated", ...CONFIDENCE_LABELS];
export const CONFIDENCE_VALUE: Record<ConfidenceChoice, number | null> = {
  "not stated": null,
  ...OBSERVATION_CONFIDENCE_VALUE,
};

export function choiceOf(label: string | null): ConfidenceChoice {
  return CONFIDENCE_CHOICES.find((c) => c === label) ?? "not stated";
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

export const kindLabel = (kind: SupportNode["kind"]) => KIND_LABEL[kind];
