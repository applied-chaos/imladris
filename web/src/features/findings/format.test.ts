import { describe, expect, it } from "vitest";
import { CONFIDENCE_VALUE as OBSERVATION_VALUES } from "../observations/format";
import { CONFIDENCE_VALUE, choiceOf } from "./format";

describe("findings confidence", () => {
  it("shares the observation scale and adds not stated", () => {
    expect(CONFIDENCE_VALUE).toEqual({ "not stated": null, ...OBSERVATION_VALUES });
  });

  it("falls back to not stated for an unknown label", () => {
    expect(choiceOf("med")).toBe("med");
    expect(choiceOf("certain")).toBe("not stated");
    expect(choiceOf(null)).toBe("not stated");
  });
});
