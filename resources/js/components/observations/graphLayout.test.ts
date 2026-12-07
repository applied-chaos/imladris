import { describe, expect, it } from 'vitest';
import { anchor, draw, fitScale, force, layered, NODE_H, NODE_W } from './graphLayout';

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

    it('anchors a straight edge on the box border', () => {
        const start = anchor({ code: 'a', x: 0, y: 0 }, { code: 'b', x: 400, y: 0 });
        expect(start).toEqual({ x: NODE_W, y: NODE_H / 2 });
    });
});

/** Shaped like a real graph: a root, two hubs in hop 1 linked to each other, and leaves the hubs reach. */
const hub = {
    nodes: [
        { code: 'HO-001', depth: 0 },
        { code: 'ID-001', depth: 1 },
        { code: 'TA-001', depth: 1 },
        { code: 'DN-001', depth: 2 },
        { code: 'EX-001', depth: 2 },
        { code: 'EX-002', depth: 2 },
        { code: 'HO-002', depth: 2 },
        { code: 'HO-003', depth: 2 },
    ],
    edges: [
        { source: 'ID-001', target: 'HO-001', type: 'related-to', proposed: false },
        { source: 'TA-001', target: 'HO-001', type: 'compromises', proposed: false },
        { source: 'TA-001', target: 'ID-001', type: 'targets', proposed: true },
        { source: 'TA-001', target: 'DN-001', type: 'uses', proposed: false },
        { source: 'TA-001', target: 'EX-001', type: 'exploits', proposed: false },
        { source: 'TA-001', target: 'EX-002', type: 'exploits', proposed: true },
        { source: 'ID-001', target: 'HO-002', type: 'related-to', proposed: false },
        { source: 'TA-001', target: 'HO-002', type: 'compromises', proposed: false },
        { source: 'TA-001', target: 'HO-003', type: 'targets', proposed: false },
    ],
};

type Box = { x: number; y: number; width: number; height: number };
const nodeBox = (p: { x: number; y: number }): Box => ({
    x: p.x,
    y: p.y,
    width: NODE_W,
    height: NODE_H,
});
const inside = (pt: { x: number; y: number }, b: Box) =>
    pt.x > b.x + 1 && pt.x < b.x + b.width - 1 && pt.y > b.y + 1 && pt.y < b.y + b.height - 1;
const overlaps = (a: Box, b: Box) =>
    a.x < b.x + b.width && b.x < a.x + a.width && a.y < b.y + b.height && b.y < a.y + a.height;

describe.each(['layered', 'force'] as const)('drawing a %s graph', (layout) => {
    const placed =
        layout === 'layered' ? layered(hub.nodes, hub.edges) : force(hub.nodes, hub.edges);
    const drawing = draw(placed, hub.edges, layout);

    it.runIf(layout === 'layered')('never runs an edge through a node it does not join', () => {
        hub.edges.forEach((edge, index) => {
            const others = placed.filter((p) => p.code !== edge.source && p.code !== edge.target);
            for (const point of drawing.edges[index]?.points ?? []) {
                for (const other of others) {
                    expect(
                        inside(point, nodeBox(other)),
                        `${edge.source}-${edge.target} through ${other.code}`,
                    ).toBe(false);
                }
            }
        });
    });

    it('puts every edge label clear of the nodes and of the other labels', () => {
        const labels = drawing.edges.map((edge) => edge.label);
        labels.forEach((label, index) => {
            for (const p of placed) {
                expect(overlaps(label, nodeBox(p)), `label ${index} on ${p.code}`).toBe(false);
            }
            labels.slice(index + 1).forEach((other, offset) => {
                expect(
                    overlaps(label, other),
                    `label ${index} on label ${index + offset + 1}`,
                ).toBe(false);
            });
        });
    });

    it('bounds the drawing so no node or label is clipped', () => {
        const box = drawing.box;
        for (const b of [...placed.map(nodeBox), ...drawing.edges.map((edge) => edge.label)]) {
            expect(b.x).toBeGreaterThanOrEqual(box.x);
            expect(b.y).toBeGreaterThanOrEqual(box.y);
            expect(b.x + b.width).toBeLessThanOrEqual(box.x + box.width);
            expect(b.y + b.height).toBeLessThanOrEqual(box.y + box.height);
        }
    });
});

describe('layered order', () => {
    it('keeps a leaf beside the hub that reaches it, so edges do not cross', () => {
        const placed = layered(
            [
                { code: 'HO-001', depth: 0 },
                { code: 'IP-001', depth: 1 },
                { code: 'IP-002', depth: 1 },
                { code: 'DN-001', depth: 2 },
                { code: 'DN-002', depth: 2 },
            ],
            [
                { source: 'HO-001', target: 'IP-001' },
                { source: 'HO-001', target: 'IP-002' },
                { source: 'IP-001', target: 'DN-002' },
                { source: 'IP-002', target: 'DN-001' },
            ],
        );
        const y = (code: string) => placed.find((p) => p.code === code)?.y ?? 0;
        expect(y('IP-001') < y('IP-002')).toBe(y('DN-002') < y('DN-001'));
    });
});

describe('fit to view', () => {
    it('scales down until both the width and the height fit', () => {
        expect(fitScale({ x: 0, y: 0, width: 800, height: 1280 }, 800, 640)).toBe(0.5);
        expect(fitScale({ x: 0, y: 0, width: 1600, height: 100 }, 800, 640)).toBe(0.5);
    });

    it('does not blow a small graph up past 140%', () => {
        expect(fitScale({ x: 0, y: 0, width: 200, height: 100 }, 800, 640)).toBe(1.4);
    });
});
