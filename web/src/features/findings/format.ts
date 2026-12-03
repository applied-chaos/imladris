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

const KIND_LABEL: Record<SupportNode["kind"], string> = {
  evidence: "Evidence",
  relationship: "Relationship",
  finding: "Finding",
  event: "Event",
  verdict: "Verdict",
  reference_link: "Reference Data link",
  observation: "Observation",
  clock_skew: "Clock Skew",
};

export const supportKindLabel = (kind: SupportNode["kind"]) => KIND_LABEL[kind];
