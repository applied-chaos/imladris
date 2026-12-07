export const NODE_W = 150;
export const NODE_H = 56;

export interface Placed {
    code: string;
    x: number;
    y: number;
}

export interface LayoutNode {
    code: string;
    depth: number;
}

export interface LayoutEdge {
    source: string;
    target: string;
}

export type LayoutName = 'layered' | 'force';

/** Columns by hop distance from the root; each column is ordered by where its neighbours sit (barycentre sweeps) to cut crossings, then centred. Deterministic. */
export function layered(
    nodes: LayoutNode[],
    edges: LayoutEdge[] = [],
    gapX = 170,
    gapY = 36,
): Placed[] {
    const columns = new Map<number, LayoutNode[]>();
    for (const node of [...nodes].sort(
        (a, b) => a.depth - b.depth || a.code.localeCompare(b.code),
    )) {
        columns.set(node.depth, [...(columns.get(node.depth) ?? []), node]);
    }
    const neighbours = new Map<string, string[]>();
    for (const edge of edges) {
        neighbours.set(edge.source, [...(neighbours.get(edge.source) ?? []), edge.target]);
        neighbours.set(edge.target, [...(neighbours.get(edge.target) ?? []), edge.source]);
    }
    const depths = [...columns.keys()].sort((a, b) => a - b);
    const position = new Map<string, number>();
    const index = (depth: number): void => {
        for (const [at, node] of (columns.get(depth) ?? []).entries()) {
            position.set(node.code, at);
        }
    };
    for (const depth of depths) {
        index(depth);
    }
    const reorder = (depth: number, from: number) => {
        const column = columns.get(depth);
        if (column === undefined) {
            return;
        }
        const level = new Set((columns.get(from) ?? []).map((node) => node.code));
        const centre = (node: LayoutNode): number => {
            const near = (neighbours.get(node.code) ?? [])
                .filter((code) => level.has(code))
                .map((code) => position.get(code) ?? 0);
            return near.length === 0
                ? (position.get(node.code) ?? 0)
                : near.reduce((sum, at) => sum + at, 0) / near.length;
        };
        const weight = new Map(column.map((node) => [node.code, centre(node)]));
        column.sort(
            (a, b) =>
                (weight.get(a.code) ?? 0) - (weight.get(b.code) ?? 0) ||
                a.code.localeCompare(b.code),
        );
        index(depth);
    };
    for (let sweep = 0; sweep < 2; sweep++) {
        for (let at = 1; at < depths.length; at++) {
            reorder(depths[at] ?? 0, depths[at - 1] ?? 0);
        }
        for (let at = depths.length - 2; at >= 0; at--) {
            reorder(depths[at] ?? 0, depths[at + 1] ?? 0);
        }
    }
    const tallest = Math.max(1, ...[...columns.values()].map((column) => column.length));
    const height = tallest * NODE_H + (tallest - 1) * gapY;
    const placed: Placed[] = [];
    for (const [depth, column] of columns) {
        const used = column.length * NODE_H + (column.length - 1) * gapY;
        column.forEach((node, at) => {
            placed.push({
                code: node.code,
                x: depth * (NODE_W + gapX),
                y: (height - used) / 2 + at * (NODE_H + gapY),
            });
        });
    }
    return placed;
}

/** A fixed number of spring and repulsion steps from a circle, so the result is stable between renders. */
export function force(nodes: LayoutNode[], edges: LayoutEdge[], iterations = 250): Placed[] {
    const ordered = [...nodes].sort((a, b) => a.code.localeCompare(b.code));
    const radius = 90 + ordered.length * 22;
    const points = ordered.map((node, index) => ({
        code: node.code,
        x: Math.cos((2 * Math.PI * index) / Math.max(1, ordered.length)) * radius,
        y: Math.sin((2 * Math.PI * index) / Math.max(1, ordered.length)) * radius,
    }));
    const at = new Map(points.map((point) => [point.code, point]));
    const spring = 230;
    for (let step = 0; step < iterations; step++) {
        const cooling = 1 - step / iterations;
        const push = new Map(points.map((point) => [point.code, { x: 0, y: 0 }]));
        for (const a of points) {
            for (const b of points) {
                if (a === b) {
                    continue;
                }
                const dx = a.x - b.x || 0.01;
                const dy = a.y - b.y || 0.01;
                const distance = Math.max(20, Math.hypot(dx, dy));
                const force = 52000 / (distance * distance);
                const p = push.get(a.code);
                if (p !== undefined) {
                    p.x += (dx / distance) * force;
                    p.y += (dy / distance) * force;
                }
            }
        }
        for (const edge of edges) {
            const a = at.get(edge.source);
            const b = at.get(edge.target);
            if (a === undefined || b === undefined) {
                continue;
            }
            const dx = b.x - a.x;
            const dy = b.y - a.y;
            const distance = Math.max(1, Math.hypot(dx, dy));
            const pull = (distance - spring) * 0.04;
            const pa = push.get(a.code);
            const pb = push.get(b.code);
            if (pa !== undefined && pb !== undefined) {
                pa.x += (dx / distance) * pull;
                pa.y += (dy / distance) * pull;
                pb.x -= (dx / distance) * pull;
                pb.y -= (dy / distance) * pull;
            }
        }
        for (const point of points) {
            const p = push.get(point.code);
            if (p !== undefined) {
                point.x += Math.max(-30, Math.min(30, p.x)) * cooling;
                point.y += Math.max(-30, Math.min(30, p.y)) * cooling;
            }
        }
    }
    const minX = Math.min(...points.map((point) => point.x));
    const minY = Math.min(...points.map((point) => point.y));
    return points.map((point) => ({
        code: point.code,
        x: Math.round(point.x - minX),
        y: Math.round(point.y - minY),
    }));
}

/** Where a straight edge leaves the box of `from` heading to `to`, so arrowheads touch the border not the centre. */
export function anchor(from: Placed, to: Placed): { x: number; y: number } {
    const cx = from.x + NODE_W / 2;
    const cy = from.y + NODE_H / 2;
    const dx = to.x + NODE_W / 2 - cx;
    const dy = to.y + NODE_H / 2 - cy;
    if (dx === 0 && dy === 0) {
        return { x: cx, y: cy };
    }
    const scale = Math.min(
        dx === 0 ? Infinity : NODE_W / 2 / Math.abs(dx),
        dy === 0 ? Infinity : NODE_H / 2 / Math.abs(dy),
    );
    return { x: cx + dx * scale, y: cy + dy * scale };
}

export interface Rect {
    x: number;
    y: number;
    width: number;
    height: number;
}

export interface DrawEdge extends LayoutEdge {
    type?: string;
    proposed?: boolean;
}

export interface DrawnPath {
    d: string;
    /** Samples along the path, for label placement and tests. */
    points: { x: number; y: number }[];
    /** The label's box (type, plus the Proposed tag below it when proposed). */
    label: Rect;
}

export const LABEL_H = 20;
export const TAG_H = 21;

export const labelWidth = (type: string): number => type.length * 6.6 + 18;

type Point = { x: number; y: number };

function cubic(p0: Point, p1: Point, p2: Point, p3: Point): { d: string; points: Point[] } {
    const points: Point[] = [];
    for (let step = 0; step <= 40; step++) {
        const t = step / 40;
        const u = 1 - t;
        points.push({
            x: u * u * u * p0.x + 3 * u * u * t * p1.x + 3 * u * t * t * p2.x + t * t * t * p3.x,
            y: u * u * u * p0.y + 3 * u * u * t * p1.y + 3 * u * t * t * p2.y + t * t * t * p3.y,
        });
    }
    return { d: `M${p0.x} ${p0.y} C${p1.x} ${p1.y} ${p2.x} ${p2.y} ${p3.x} ${p3.y}`, points };
}

/** Layered: edges between columns run side to side inside the gap; edges within a column bow out into the gap on its left. Force: straight, border to border. */
function route(
    a: Placed,
    b: Placed,
    offset: number,
    layout: LayoutName,
): { d: string; points: Point[] } {
    const ay = a.y + NODE_H / 2 + offset;
    const by = b.y + NODE_H / 2 + offset;
    if (layout === 'layered' && a.x !== b.x) {
        const forward = a.x < b.x;
        const start = { x: forward ? a.x + NODE_W : a.x, y: ay };
        const end = { x: forward ? b.x : b.x + NODE_W, y: by };
        const mid = (start.x + end.x) / 2;
        return cubic(start, { x: mid, y: start.y }, { x: mid, y: end.y }, end);
    }
    if (layout === 'layered') {
        const bow = 40 + Math.min(60, Math.abs(by - ay) / 4) + Math.abs(offset);
        return cubic(
            { x: a.x, y: ay },
            { x: a.x - bow, y: ay },
            { x: b.x - bow, y: by },
            { x: b.x, y: by },
        );
    }
    const length = Math.max(1, Math.hypot(b.x - a.x, b.y - a.y));
    const shift = { x: (-(b.y - a.y) / length) * offset, y: ((b.x - a.x) / length) * offset };
    const start = anchor(
        { ...a, x: a.x + shift.x, y: a.y + shift.y },
        { ...b, x: b.x + shift.x, y: b.y + shift.y },
    );
    const end = anchor(
        { ...b, x: b.x + shift.x, y: b.y + shift.y },
        { ...a, x: a.x + shift.x, y: a.y + shift.y },
    );
    const points = Array.from({ length: 41 }, (_, step) => ({
        x: start.x + ((end.x - start.x) * step) / 40,
        y: start.y + ((end.y - start.y) * step) / 40,
    }));
    return { d: `M${start.x} ${start.y} L${end.x} ${end.y}`, points };
}

const overlap = (a: Rect, b: Rect): number =>
    Math.max(0, Math.min(a.x + a.width, b.x + b.width) - Math.max(a.x, b.x)) *
    Math.max(0, Math.min(a.y + a.height, b.y + b.height) - Math.max(a.y, b.y));

const SAMPLES = [20, 16, 24, 12, 28, 8, 32, 6, 34];
const NUDGES = [0, -26, 26, -52, 52];

/** Greedy: each label takes the first spot along its edge (nudged up or down if need be) clear of every node and every label placed before it. */
function placeLabel(points: Point[], width: number, height: number, taken: Rect[]): Rect {
    let best: Rect | null = null;
    let bestCost = Infinity;
    for (const nudge of NUDGES) {
        for (const sample of SAMPLES) {
            const point = points[Math.round((sample / 40) * (points.length - 1))] ??
                points[0] ?? { x: 0, y: 0 };
            const box = { x: point.x - width / 2, y: point.y - LABEL_H / 2 + nudge, width, height };
            const pad = { x: box.x - 3, y: box.y - 3, width: width + 6, height: height + 6 };
            const cost = taken.reduce((sum, other) => sum + overlap(pad, other), 0);
            if (cost === 0) {
                return box;
            }
            if (cost < bestCost) {
                bestCost = cost;
                best = box;
            }
        }
    }
    return best ?? { x: 0, y: 0, width, height };
}

/** Paths and label boxes for every edge, in the order given, plus the box that holds the whole drawing. */
export function draw(
    placed: Placed[],
    edges: DrawEdge[],
    layout: LayoutName,
    margin = 20,
): { edges: DrawnPath[]; box: Rect } {
    const at = new Map(placed.map((point) => [point.code, point]));
    const groups = new Map<string, number[]>();
    edges.forEach((edge, index) => {
        const key = [edge.source, edge.target].sort().join('|');
        groups.set(key, [...(groups.get(key) ?? []), index]);
    });
    const taken: Rect[] = placed.map((p) => ({ x: p.x, y: p.y, width: NODE_W, height: NODE_H }));
    const drawn: DrawnPath[] = edges.map((edge, index) => {
        const a = at.get(edge.source);
        const b = at.get(edge.target);
        const width = labelWidth(edge.type ?? '');
        const height = LABEL_H + (edge.proposed ? TAG_H : 0);
        if (a === undefined || b === undefined) {
            return { d: '', points: [], label: { x: 0, y: 0, width: 0, height: 0 } };
        }
        const group = groups.get([edge.source, edge.target].sort().join('|')) ?? [index];
        const offset = (group.indexOf(index) - (group.length - 1) / 2) * 14;
        const path = route(a, b, offset, layout);
        const label = placeLabel(path.points, width, height, taken);
        taken.push(label);
        return { ...path, label };
    });
    const rects = [
        ...taken,
        ...drawn.flatMap((path) =>
            path.points.map((p) => ({ x: p.x, y: p.y, width: 0, height: 0 })),
        ),
    ];
    if (placed.length === 0) {
        return { edges: drawn, box: { x: 0, y: 0, width: 780, height: 300 } };
    }
    const minX = Math.min(...rects.map((r) => r.x)) - margin;
    const minY = Math.min(...rects.map((r) => r.y)) - margin;
    const maxX = Math.max(...rects.map((r) => r.x + r.width)) + margin;
    const maxY = Math.max(...rects.map((r) => r.y + r.height)) + margin;
    return { edges: drawn, box: { x: minX, y: minY, width: maxX - minX, height: maxY - minY } };
}

/** The zoom at which the whole drawing fits the viewport, at most `max`. */
export function fitScale(box: Rect, width: number, height: number, max = 1.4): number {
    return Math.min(max, width / box.width, height / box.height);
}
