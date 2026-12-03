import { describe, expect, it } from "vitest";
import { labelPoint } from "./labels";

describe("labelPoint", () => {
  const start = { x: 0, y: 100 };
  const end = { x: 400, y: 100 };
  const control = { x: 200, y: 100 };

  it("keeps the label at the middle of a free edge", () => {
    expect(labelPoint(start, control, end, "owns", [])).toEqual({ x: 200, y: 94 });
  });

  it("slides the label along the edge when node text sits at the middle", () => {
    const blocker = { x: 200, y: 50 };
    const at = labelPoint(start, control, end, "communicates-with", [blocker]);
    expect(at.y).toBeCloseTo(94);
    expect(Math.abs(at.x - 200)).toBeGreaterThanOrEqual(60 + (17 * 6.5) / 2 - 1);
  });
});
