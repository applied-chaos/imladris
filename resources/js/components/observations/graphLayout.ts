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

/** Columns by hop distance from the root, each column centred; the same input always gives the same picture. */
export function layered(nodes: LayoutNode[], gapX = 110, gapY = 36): Placed[] {
    const columns = new Map<number, LayoutNode[]>();
    for (const node of [...nodes].sort(
        (a, b) => a.depth - b.depth || a.code.localeCompare(b.code),
    )) {
        columns.set(node.depth, [...(columns.get(node.depth) ?? []), node]);
    }
    const tallest = Math.max(1, ...[...columns.values()].map((column) => column.length));
    const height = tallest * NODE_H + (tallest - 1) * gapY;
    const placed: Placed[] = [];
    for (const [depth, column] of columns) {
        const used = column.length * NODE_H + (column.length - 1) * gapY;
        column.forEach((node, index) => {
            placed.push({
                code: node.code,
                x: depth * (NODE_W + gapX),
                y: (height - used) / 2 + index * (NODE_H + gapY),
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

export function bounds(
    placed: Placed[],
    margin = 20,
): { x: number; y: number; width: number; height: number } {
    if (placed.length === 0) {
        return { x: 0, y: 0, width: 780, height: 300 };
    }
    const minX = Math.min(...placed.map((p) => p.x)) - margin;
    const minY = Math.min(...placed.map((p) => p.y)) - margin;
    const maxX = Math.max(...placed.map((p) => p.x + NODE_W)) + margin;
    const maxY = Math.max(...placed.map((p) => p.y + NODE_H)) + margin + 24;
    return { x: minX, y: minY, width: maxX - minX, height: maxY - minY };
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
