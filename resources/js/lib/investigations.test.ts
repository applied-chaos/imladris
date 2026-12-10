import { describe, expect, it } from 'vitest';
import { investigationHref, windowText } from './investigations';

describe('windowText', () => {
    it('does not invent an end it was not given', () => {
        expect(windowText({ window_from: null, window_until: null })).toBe('Any time');
        expect(windowText({ window_from: '2026-10-01T00:00:00+00:00', window_until: null })).toBe(
            '2026-10-01 00:00 to now',
        );
        expect(windowText({ window_from: null, window_until: '2026-10-15T00:00:00+00:00' })).toBe(
            'Earliest to 2026-10-15 00:00',
        );
    });
});

describe('investigationHref', () => {
    it('is under the Incident', () => {
        expect(investigationHref('INC-1', 'INV-2')).toBe('/incidents/INC-1/investigations/INV-2');
    });
});
