export type LayoutName = "force" | "layered" | "radial";

export const WIDTH = 820;
export const HEIGHT = 700;
const MARGIN = 70;
const RING = 90;

export interface Point {
  x: number;
  y: number;
}

interface Link {
  source: string;
  target: string;
}

function distances(root: string, nodes: string[], links: Link[]): Map<string, number> {
  const adjacent = new Map<string, string[]>(nodes.map((n) => [n, []]));
  for (const l of links) {
    adjacent.get(l.source)?.push(l.target);
    adjacent.get(l.target)?.push(l.source);
  }
  const hops = new Map<string, number>([[root, 0]]);
  const queue = [root];
  for (const node of queue) {
    for (const next of adjacent.get(node) ?? []) {
      if (!hops.has(next)) {
        hops.set(next, (hops.get(node) ?? 0) + 1);
        queue.push(next);
      }
    }
  }
  return hops;
}

/** Nodes grouped by hops from `root`; anything unreachable goes in the outermost group. */
function rings(root: string, nodes: string[], links: Link[]): string[][] {
  const hops = distances(root, nodes, links);
  const outer = Math.max(0, ...hops.values()) + 1;
  const groups: string[][] = Array.from({ length: outer + 1 }, () => []);
  for (const n of [...nodes].sort()) groups[hops.get(n) ?? outer]?.push(n);
  return groups;
}

function radial(root: string, nodes: string[], links: Link[]): Map<string, Point> {
  const out = new Map<string, Point>();
  const cx = WIDTH / 2;
  const cy = HEIGHT / 2;
  rings(root, nodes, links).forEach((group, h) => {
    if (h === 0) {
      for (const n of group) out.set(n, { x: cx, y: cy });
      return;
    }
    group.forEach((n, i) => {
      const angle = (2 * Math.PI * i) / group.length - Math.PI / 2 + h * 0.5;
      out.set(n, { x: cx + RING * h * Math.cos(angle), y: cy + RING * h * Math.sin(angle) });
    });
  });
  return out;
}

function layered(root: string, nodes: string[], links: Link[]): Map<string, Point> {
  const out = new Map<string, Point>();
  const groups = rings(root, nodes, links).filter((g) => g.length > 0);
  groups.forEach((group, col) => {
    const x =
      groups.length === 1 ? WIDTH / 2 : MARGIN + (col * (WIDTH - 2 * MARGIN)) / (groups.length - 1);
    group.forEach((n, i) => {
      out.set(n, { x, y: MARGIN + ((i + 0.5) * (HEIGHT - 2 * MARGIN)) / group.length });
    });
  });
  return out;
}

function must(points: Map<string, Point>, name: string): Point {
  const p = points.get(name);
  if (!p) throw new Error(`no position for ${name}`);
  return p;
}

function force(root: string, nodes: string[], links: Link[]): Map<string, Point> {
  const pos = radial(root, nodes, links);
  const names = [...nodes].sort();
  for (let step = 0; step < 200; step++) {
    const cool = 1 - step / 200;
    const push = new Map<string, Point>(names.map((n) => [n, { x: 0, y: 0 }]));
    for (const a of names) {
      for (const b of names) {
        if (a >= b) continue;
        const pa = must(pos, a);
        const pb = must(pos, b);
        const dx = pa.x - pb.x || 0.01;
        const dy = pa.y - pb.y || 0.01;
        const d2 = Math.max(dx * dx + dy * dy, 100);
        const f = 9000 / d2;
        const d = Math.sqrt(d2);
        const fa = must(push, a);
        const fb = must(push, b);
        fa.x += (dx / d) * f;
        fa.y += (dy / d) * f;
        fb.x -= (dx / d) * f;
        fb.y -= (dy / d) * f;
      }
    }
    for (const l of links) {
      const pa = must(pos, l.source);
      const pb = must(pos, l.target);
      const dx = pb.x - pa.x;
      const dy = pb.y - pa.y;
      const d = Math.hypot(dx, dy) || 1;
      const f = (d - 150) * 0.02;
      const fa = must(push, l.source);
      const fb = must(push, l.target);
      fa.x += (dx / d) * f;
      fa.y += (dy / d) * f;
      fb.x -= (dx / d) * f;
      fb.y -= (dy / d) * f;
    }
    for (const n of names) {
      const p = must(pos, n);
      const f = must(push, n);
      p.x += Math.max(-20, Math.min(20, f.x)) * cool;
      p.y += Math.max(-20, Math.min(20, f.y)) * cool;
    }
  }
  return pos;
}

function centred(points: Map<string, Point>): Map<string, Point> {
  const all = [...points.values()];
  if (all.length === 0) return points;
  const minX = Math.min(...all.map((p) => p.x));
  const maxX = Math.max(...all.map((p) => p.x));
  const minY = Math.min(...all.map((p) => p.y));
  const maxY = Math.max(...all.map((p) => p.y));
  const scale = Math.min(
    1,
    (WIDTH - 2 * MARGIN) / Math.max(maxX - minX, 1),
    (HEIGHT - 2 * MARGIN) / Math.max(maxY - minY, 1),
  );
  const out = new Map<string, Point>();
  for (const [n, p] of points) {
    out.set(n, {
      x: Math.round(WIDTH / 2 + (p.x - (minX + maxX) / 2) * scale),
      y: Math.round(HEIGHT / 2 + (p.y - (minY + maxY) / 2) * scale),
    });
  }
  return out;
}

const LAYOUTS = { force, layered, radial };

/** Positions for every node, inside the drawing area. `centre` is the node hops are counted from. */
export function layout(
  name: LayoutName,
  centre: string,
  nodes: string[],
  links: Link[],
): Map<string, Point> {
  return centred(LAYOUTS[name](centre, nodes, links));
}
