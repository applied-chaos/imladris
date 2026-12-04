import { describe, expect, it } from 'vitest';
import { anchor, bounds, force, layered, NODE_H, NODE_W } from './graphLayout';

const nodes = [
    { code: 'HO-001', depth: 0 },
    { code: 'IP-001', depth: 1 },
    { code: 'UA-001', depth: 1 },
    { code: 'FI-001', depth: 2 },
];

describe('graph layout', () => {
    it('puts each hop in its own column, centred, without overlap', () => {
        const placed = layered(nodes);
        const x = (code: string) => placed.find((p) => p.code === code)?.x;
        expect(x('HO-001')).toBe(0);
        expect(x('IP-001')).toBe(x('UA-001'));
        expect(x('FI-001')).toBeGreaterThan(x('IP-001') ?? 0);
        const column = placed.filter((p) => p.x === x('IP-001'));
        expect(Math.abs((column[0]?.y ?? 0) - (column[1]?.y ?? 0))).toBeGreaterThanOrEqual(NODE_H);
    });

    it('is stable for the same input in both layouts', () => {
        const edges = [
            { source: 'HO-001', target: 'IP-001' },
            { source: 'HO-001', target: 'UA-001' },
            { source: 'UA-001', target: 'FI-001' },
        ];
        expect(layered(nodes)).toEqual(layered(nodes));
        expect(force(nodes, edges)).toEqual(force(nodes, edges));
    });

    it('keeps force-layout nodes apart', () => {
        const placed = force(nodes, [{ source: 'HO-001', target: 'IP-001' }]);
        for (const a of placed) {
            for (const b of placed) {
                if (a !== b) {
                    expect(Math.hypot(a.x - b.x, a.y - b.y)).toBeGreaterThan(40);
                }
            }
        }
    });

    it('bounds contain every node and anchors sit on the box border', () => {
        const placed = layered(nodes);
        const box = bounds(placed);
        for (const p of placed) {
            expect(p.x).toBeGreaterThanOrEqual(box.x);
            expect(p.x + NODE_W).toBeLessThanOrEqual(box.x + box.width);
        }
        const start = anchor({ code: 'a', x: 0, y: 0 }, { code: 'b', x: 400, y: 0 });
        expect(start).toEqual({ x: NODE_W, y: NODE_H / 2 });
    });
});
