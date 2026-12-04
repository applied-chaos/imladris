import { describe, expect, it } from "vitest";
import { digest, shortHash, zonedToUtc } from "./format";

describe("app formatting", () => {
  it("shortens a hash to its first six and last four characters", () => {
    expect(shortHash("a41f08c3d5e7192b4a6c8e0f2b4d6a8c0e2f4a6b8c0d2e4f6a8b0c2d4e6f93bc")).toBe(
      "a41f08…93bc",
    );
  });

  it("prefixes a short hash with its algorithm", () => {
    expect(digest("a41f08c3d5e7192b4a6c8e0f2b4d6a8c0e2f4a6b8c0d2e4f6a8b0c2d4e6f93bc")).toBe(
      "sha256 a41f08…93bc",
    );
  });

  it.each([
    ["2026-11-30", "19:45", "UTC", "2026-11-30T19:45:00.000Z"],
    ["2026-11-30", "19:45", "Europe/London", "2026-11-30T19:45:00.000Z"],
    ["2026-07-01", "10:00", "Europe/London", "2026-07-01T09:00:00.000Z"],
    ["2026-11-30", "19:45", "America/New_York", "2026-12-01T00:45:00.000Z"],
  ])("reads %s %s in %s as %s", (date, time, zone, expected) => {
    expect(zonedToUtc(date, time, zone)?.toISOString()).toBe(expected);
  });

  it("rejects a malformed date or time", () => {
    expect(zonedToUtc("2026-13-40", "19:45", "UTC")).toBeNull();
    expect(zonedToUtc("2026-11-30", "7pm", "UTC")).toBeNull();
  });
});
