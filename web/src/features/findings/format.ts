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

const KIND_LABEL: Record<SupportNode["kind"], string> = {
  evidence: "Evidence",
  relationship: "Relationship",
  finding: "Finding",
  event: "Event",
  verdict: "Verdict",
  reference_link: "Reference Data link",
};

export const supportKindLabel = (kind: SupportNode["kind"]) => KIND_LABEL[kind];
