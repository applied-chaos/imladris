import { describe, expect, it } from "vitest";
import { formatSize, parseSize, sha256Hex, shortHash, typeLabel, zonedToUtc } from "./format";

describe("evidence formatting", () => {
  it.each([
    [0, "0 B"],
    [2_048, "2 KB"],
    [14_336, "14 KB"],
    [2_517_304, "2.4 MB"],
    [50_540_000, "48.2 MB"],
    [17_179_869_184, "16.0 GB"],
  ])("formats %i bytes as %s", (bytes, expected) => {
    expect(formatSize(bytes)).toBe(expected);
  });

  it("shortens a hash to its first six and last four characters", () => {
    expect(shortHash("a41f08c3d5e7192b4a6c8e0f2b4d6a8c0e2f4a6b8c0d2e4f6a8b0c2d4e6f93bc")).toBe(
      "a41f08…93bc",
    );
  });

  it("labels types without underscores", () => {
    expect(typeLabel("written_observation")).toBe("written observation");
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

describe("sha256Hex", () => {
  it("hashes a file like the standard test vector", async () => {
    const hash = await sha256Hex(new File(["abc"], "abc.txt"));
    expect(hash).toBe("ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad");
  });
});

describe("parseSize", () => {
  it.each([
    ["1024", 1024],
    ["2 KB", 2048],
    ["16 GB", 17_179_869_184],
    ["16gb", 17_179_869_184],
    ["1.5 MB", 1_572_864],
    ["1 TB", 1_099_511_627_776],
  ])("reads %s as %i bytes", (text, bytes) => {
    expect(parseSize(text)).toBe(bytes);
  });

  it.each(["", "big", "-1 GB", "1 XB", "1.5"])("rejects %j", (text) => {
    expect(parseSize(text)).toBeNull();
  });
});
