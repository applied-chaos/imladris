import { afterEach, describe, expect, it } from 'vitest';
import {
    clampWidth,
    keyStep,
    loadWidths,
    MIN_WIDTH,
    saveWidths,
    storageKey,
    tableKey,
    trackDrag,
    useColumnWidths,
} from './columnWidths';

afterEach(() => localStorage.clear());

describe('column widths storage', () => {
    it('saves under imladris:cols:<key> and loads it back', () => {
        saveWidths('t', { Name: 220, Kind: 90 });
        expect(localStorage.getItem('imladris:cols:t')).toBe('{"Name":220,"Kind":90}');
        expect(loadWidths('t')).toEqual({ Name: 220, Kind: 90 });
        saveWidths('t', {});
        expect(localStorage.getItem(storageKey('t'))).toBeNull();
    });

    it('ignores corrupt values instead of throwing', () => {
        localStorage.setItem(storageKey('a'), '{not json');
        localStorage.setItem(storageKey('b'), '[1,2]');
        localStorage.setItem(
            storageKey('c'),
            JSON.stringify({ ok: 120, tiny: 3, text: '200', huge: 1e9, nan: null }),
        );
        expect(loadWidths('a')).toEqual({});
        expect(loadWidths('b')).toEqual({});
        expect(loadWidths('c')).toEqual({ ok: 120 });
        expect(loadWidths('missing')).toEqual({});
    });

    it('never goes below the minimum width', () => {
        expect(clampWidth(10)).toBe(MIN_WIDTH);
        expect(clampWidth(120.6)).toBe(121);
        const cols = useColumnWidths('m');
        cols.set('Name', 5);
        expect(cols.widths.value).toEqual({ Name: 48 });
        expect(loadWidths('m')).toEqual({ Name: 48 });
    });

    it('resets one column or all of them', () => {
        const cols = useColumnWidths('r');
        cols.set('A', 100);
        cols.set('B', 200);
        cols.reset('A');
        expect(loadWidths('r')).toEqual({ B: 200 });
        cols.resetAll();
        expect(localStorage.getItem(storageKey('r'))).toBeNull();
    });

    it('persists a drag only on release', () => {
        const cols = useColumnWidths('d');
        trackDrag(
            new MouseEvent('pointerdown', { clientX: 100 }) as PointerEvent,
            (dx) => cols.set('A', 150 + dx, false),
            () => cols.persist(),
        );
        window.dispatchEvent(new MouseEvent('pointermove', { clientX: 160 }));
        expect(cols.widths.value).toEqual({ A: 210 });
        expect(loadWidths('d')).toEqual({});
        window.dispatchEvent(new MouseEvent('pointerup', { clientX: 160 }));
        expect(loadWidths('d')).toEqual({ A: 210 });
        window.dispatchEvent(new MouseEvent('pointermove', { clientX: 400 }));
        expect(cols.widths.value).toEqual({ A: 210 });
    });
});

describe('keyStep and tableKey', () => {
    it('steps 16px with the arrows and 64px with Shift, nothing for other keys', () => {
        expect(keyStep({ key: 'ArrowRight', shiftKey: false })).toBe(16);
        expect(keyStep({ key: 'ArrowLeft', shiftKey: false })).toBe(-16);
        expect(keyStep({ key: 'ArrowRight', shiftKey: true })).toBe(64);
        expect(keyStep({ key: 'Enter', shiftKey: false })).toBeNull();
    });

    it('shares one key across Incidents by replacing record codes', () => {
        expect(tableKey('Observations/Index', 'Observations in INC-0002')).toBe(
            'Observations/Index:Observations in *',
        );
        expect(tableKey('Imports/Show', 'Records of IM-001 in INC-0007')).toBe(
            'Imports/Show:Records of * in *',
        );
    });
});
