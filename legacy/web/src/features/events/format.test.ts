import { describe, expect, it } from "vitest";
import { skewOut } from "../../test/harness";
import { skewTitle } from "./format";

describe("skewTitle", () => {
  it("names the Host and Evidence of the applied Clock Skew", () => {
    expect(skewTitle(skewOut())).toBe("Clock Skew +3m12s on HO-003, backed by EV-031");
  });

  it("says which other linked Hosts have a Clock Skew that is not applied", () => {
    expect(skewTitle(skewOut(), ["HO-007", "HO-009"])).toBe(
      "Clock Skew +3m12s on HO-003, backed by EV-031. Also linked to HO-007, HO-009, whose Clock Skew is not applied",
    );
  });
});
