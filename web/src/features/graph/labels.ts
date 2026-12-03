import type { Point } from "./layout";

const TRY_AT = [0.5, 0.4, 0.6, 0.3, 0.7, 0.2, 0.8] as const;
const LABEL_HEIGHT = 14;
const CHAR_WIDTH = 6.5;
const NODE_TEXT = { half: 60, top: 26, bottom: 76 };

function bezier(start: Point, control: Point, end: Point, t: number): Point {
  const u = 1 - t;
  return {
    x: u * u * start.x + 2 * u * t * control.x + t * t * end.x,
    y: u * u * start.y + 2 * u * t * control.y + t * t * end.y,
  };
}

function hitsNodeText(at: Point, width: number, nodes: Point[]): boolean {
  return nodes.some(
    (n) =>
      at.x + width / 2 > n.x - NODE_TEXT.half &&
      at.x - width / 2 < n.x + NODE_TEXT.half &&
      at.y > n.y + NODE_TEXT.top &&
      at.y - LABEL_HEIGHT < n.y + NODE_TEXT.bottom,
  );
}

/** Where to draw an edge label: the curve's middle, or the nearest spot clear of node text. */
export function labelPoint(
  start: Point,
  control: Point,
  end: Point,
  text: string,
  nodes: Point[],
): Point {
  const width = text.length * CHAR_WIDTH;
  const spots = TRY_AT.map((t) => {
    const p = bezier(start, control, end, t);
    return { x: p.x, y: p.y - 6 };
  });
  return spots.find((s) => !hitsNodeText(s, width, nodes)) ?? spots[0] ?? start;
}
