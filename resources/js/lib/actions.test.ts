import { describe, expect, it } from 'vitest';
import { actionTimeText, statusLabels, statusTones } from './actions';

const base = { occurred_earliest: null, occurred_latest: null, source_timestamp: null };

describe('action helpers', () => {
    it('keeps an unknown time unknown, falling back to the original wording', () => {
        expect(actionTimeText(base)).toBe('Time unknown');
        expect(actionTimeText({ ...base, source_timestamp: 'about 3am' })).toBe('about 3am');
    });

    it('shows a point, a range and a half-open range', () => {
        const at = '2026-10-14T03:00:00+00:00';
        const to = '2026-10-14T03:05:00+00:00';
        expect(actionTimeText({ ...base, occurred_earliest: at, occurred_latest: at })).toBe(
            '2026-10-14 03:00',
        );
        expect(actionTimeText({ ...base, occurred_earliest: at, occurred_latest: to })).toBe(
            '2026-10-14 03:00 to 2026-10-14 03:05',
        );
        expect(actionTimeText({ ...base, occurred_latest: to })).toBe(
            'Until 2026-10-14 03:05, start unknown',
        );
    });

    it('labels and tones every status', () => {
        expect(Object.keys(statusLabels).sort()).toEqual(Object.keys(statusTones).sort());
        expect(statusTones.verified).toBe('ok');
    });
});
