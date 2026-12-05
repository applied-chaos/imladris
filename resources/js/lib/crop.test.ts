import { describe, expect, it } from 'vitest';
import {
    clampPan,
    initialCrop,
    MAX_ZOOM,
    rotatedSize,
    scaleFor,
    sourceSquare,
    withPan,
    withZoom,
} from './crop';

const landscape = { width: 800, height: 400 };
const VIEW = 200;

describe('crop geometry', () => {
    it('fits the shorter side to the viewport at zoom 1', () => {
        expect(scaleFor(landscape, VIEW, 1)).toBe(0.5);
        expect(scaleFor(landscape, VIEW, 2)).toBe(1);
    });

    it('starts on the centre square of the picture', () => {
        expect(sourceSquare(initialCrop(), landscape, VIEW)).toEqual({ x: 200, y: 0, side: 400 });
    });

    it('allows horizontal panning only as far as the picture reaches', () => {
        // 800 * 0.5 = 400 px wide in a 200 px viewport: 100 px of slack each way, none vertically.
        expect(clampPan({ x: 500, y: 50 }, landscape, VIEW, 1)).toEqual({ x: 100, y: 0 });
        expect(clampPan({ x: -500, y: 0 }, landscape, VIEW, 1)).toEqual({ x: -100, y: 0 });
    });

    it('shows the left edge of the picture when panned fully right', () => {
        const crop = withPan(initialCrop(), 999, 0, landscape, VIEW);
        expect(sourceSquare(crop, landscape, VIEW)).toEqual({ x: 0, y: 0, side: 400 });
    });

    it('zooms about the centre and halves the source square at zoom 2', () => {
        const crop = withZoom(initialCrop(), 2, landscape, VIEW);
        expect(sourceSquare(crop, landscape, VIEW)).toEqual({ x: 300, y: 100, side: 200 });
    });

    it('never zooms outside its limits', () => {
        expect(withZoom(initialCrop(), 0.2, landscape, VIEW).zoom).toBe(1);
        expect(withZoom(initialCrop(), 99, landscape, VIEW).zoom).toBe(MAX_ZOOM);
    });

    it('pulls the pan back inside when zooming out', () => {
        const zoomed = withPan(
            withZoom(initialCrop(), 3, landscape, VIEW),
            9999,
            9999,
            landscape,
            VIEW,
        );
        const out = withZoom(zoomed, 1, landscape, VIEW);
        expect(out.pan).toEqual({ x: 100, y: 0 });
    });

    it('always keeps the square inside the picture', () => {
        for (const zoom of [1, 1.7, 3, 5]) {
            for (const [dx, dy] of [
                [-999, -999],
                [999, 999],
                [13, -7],
            ] as const) {
                const crop = withPan(
                    withZoom(initialCrop(), zoom, landscape, VIEW),
                    dx,
                    dy,
                    landscape,
                    VIEW,
                );
                const square = sourceSquare(crop, landscape, VIEW);
                expect(square.x).toBeGreaterThanOrEqual(-1e-9);
                expect(square.y).toBeGreaterThanOrEqual(-1e-9);
                expect(square.x + square.side).toBeLessThanOrEqual(landscape.width + 1e-9);
                expect(square.y + square.side).toBeLessThanOrEqual(landscape.height + 1e-9);
            }
        }
    });

    it('swaps width and height on quarter turns', () => {
        expect(rotatedSize(landscape, 1)).toEqual({ width: 400, height: 800 });
        expect(rotatedSize(landscape, 2)).toEqual(landscape);
        expect(rotatedSize(landscape, -1)).toEqual({ width: 400, height: 800 });
    });
});
