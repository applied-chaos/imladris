import { describe, expect, it } from "vitest";
import { formatSize, parseSize, sha256Hex, typeLabel } from "./format";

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

  it("labels types without underscores", () => {
    expect(typeLabel("written_observation")).toBe("written observation");
  });
});

describe("sha256Hex", () => {
  it("hashes a file like the standard test vector", async () => {
    const hash = await sha256Hex(new File(["abc"], "abc.txt"));
    expect(hash).toBe("ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad");
  });

  it("hashes in chunks, reporting progress, and matches the one-shot digest", async () => {
    const bytes = new Uint8Array(9 * 1024 * 1024).fill(97);
    const progress: [number, number][] = [];

    const hash = await sha256Hex(new Blob([bytes]), {
      onProgress: (hashed, total) => progress.push([hashed, total]),
    });

    const whole = new Uint8Array(await crypto.subtle.digest("SHA-256", bytes));
    expect(hash).toBe(Array.from(whole, (b) => b.toString(16).padStart(2, "0")).join(""));
    expect(progress.length).toBeGreaterThan(1);
    expect(progress.at(-1)).toEqual([bytes.length, bytes.length]);
  });

  it("hashes an empty file", async () => {
    expect(await sha256Hex(new Blob([]))).toBe(
      "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
    );
  });

  it("stops when aborted", async () => {
    const controller = new AbortController();
    controller.abort();
    await expect(sha256Hex(new Blob(["abc"]), { signal: controller.signal })).rejects.toThrow();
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
