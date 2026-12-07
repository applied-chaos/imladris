import { describe, expect, it } from 'vitest';
import {
    buildNarrative,
    formatSpan,
    fullStamp,
    GAP_MINUTES,
    limitRows,
    type NarrativeEvent,
    ongoingBand,
    parseStatusChange,
    recordedEnd,
    splitOngoing,
} from './narrative';

function ev(code: string, time: string, end: string | null = null): NarrativeEvent {
    return { code, time, end_time: end };
}

const kinds = (rows: ReturnType<typeof buildNarrative>) => rows.map((r) => r.type);

describe('formatSpan', () => {
    it('prints days, hours and minutes, leaving out zero parts', () => {
        expect(formatSpan(47)).toBe('47 min');
        expect(formatSpan(321)).toBe('5 h 21 min');
        expect(formatSpan(120)).toBe('2 h');
        expect(formatSpan(26 * 60 + 5)).toBe('1 d 2 h 5 min');
        expect(formatSpan(48 * 60)).toBe('2 d');
        expect(formatSpan(0)).toBe('under 1 min');
    });
});

describe('buildNarrative', () => {
    it('is empty for no Events', () => {
        expect(buildNarrative([])).toEqual([]);
    });

    it('groups by UTC day with a count and a readable label', () => {
        const rows = buildNarrative([
            ev('EVT-1', '2026-11-27T22:14:00Z'),
            ev('EVT-2', '2026-11-27T22:16:00Z'),
            ev('EVT-3', '2026-11-28T02:29:00Z'),
        ]);
        const days = rows.filter((r) => r.type === 'day');
        expect(days.map((d) => [d.label, d.count])).toEqual([
            ['Fri 27 Nov 2026', 2],
            ['Sat 28 Nov 2026', 1],
        ]);
    });

    it('puts Events across midnight under the day of their UTC start', () => {
        const rows = buildNarrative([
            ev('EVT-1', '2026-11-27T23:59:00Z'),
            ev('EVT-2', '2026-11-28T00:01:00Z'),
        ]);
        expect(kinds(rows)).toEqual(['day', 'event', 'day', 'event']);
    });

    it('adds a gap row only above the threshold', () => {
        const edge = buildNarrative([
            ev('A', '2026-11-28T04:10:00Z'),
            ev('B', '2026-11-28T05:40:00Z'),
        ]);
        expect(GAP_MINUTES).toBe(90);
        expect(kinds(edge)).toEqual(['day', 'event', 'event']);
        const over = buildNarrative([
            ev('A', '2026-11-28T04:10:00Z'),
            ev('B', '2026-11-28T09:31:00Z'),
        ]);
        expect(kinds(over)).toEqual(['day', 'event', 'gap', 'event']);
        const gap = over.find((r) => r.type === 'gap');
        expect(gap).toMatchObject({ minutes: 321, label: '5 h 21 min with no Events' });
    });

    it('measures a gap from the end of a range Event', () => {
        const rows = buildNarrative([
            ev('A', '2026-11-28T03:05:00Z', '2026-11-28T03:52:00Z'),
            ev('B', '2026-11-28T05:00:00Z'),
        ]);
        expect(rows.find((r) => r.type === 'gap')).toBeUndefined();
    });

    it('does not report a gap while an earlier range still runs', () => {
        const rows = buildNarrative([
            ev('A', '2026-11-28T01:00:00Z', '2026-11-28T08:00:00Z'),
            ev('B', '2026-11-28T02:00:00Z'),
            ev('C', '2026-11-28T05:00:00Z'),
        ]);
        expect(rows.some((r) => r.type === 'gap')).toBe(false);
    });

    it('bridges more than a day with one gap row before the new day heading', () => {
        const rows = buildNarrative([
            ev('A', '2026-11-27T10:00:00Z'),
            ev('B', '2026-11-29T13:30:00Z'),
        ]);
        expect(kinds(rows)).toEqual(['day', 'event', 'gap', 'day', 'event']);
        expect(rows.find((r) => r.type === 'gap')).toMatchObject({
            label: '2 d 3 h 30 min with no Events',
        });
    });

    it('gives a gap across midnight under the day of the earlier Event', () => {
        const rows = buildNarrative([
            ev('A', '2026-11-27T22:00:00Z'),
            ev('B', '2026-11-28T01:00:00Z'),
        ]);
        expect(kinds(rows)).toEqual(['day', 'event', 'gap', 'day', 'event']);
    });

    it('describes a range Event with its end and length', () => {
        const [, row] = buildNarrative([ev('A', '2026-11-28T03:05:00Z', '2026-11-28T03:52:00Z')]);
        expect(row).toMatchObject({ type: 'event', range: { end: '03:52', length: '47 min' } });
    });

    it('names the day when a range ends on another day', () => {
        const [, row] = buildNarrative([ev('A', '2026-11-27T23:30:00Z', '2026-11-28T00:10:00Z')]);
        expect(row).toMatchObject({ range: { end: '28 Nov 00:10', length: '40 min' } });
    });

    it('has no range for a point Event or an end that equals the start', () => {
        const rows = buildNarrative([
            ev('A', '2026-11-28T03:05:00Z'),
            ev('B', '2026-11-28T03:06:00Z', '2026-11-28T03:06:00Z'),
        ]);
        expect(rows.filter((r) => r.type === 'event').map((r) => r.range)).toEqual([null, null]);
    });

    it('is deterministic UTC whatever the process zone', () => {
        const rows = buildNarrative([ev('A', '2026-03-29T00:30:00+01:00')]);
        expect(rows[0]).toMatchObject({ type: 'day', label: 'Sat 28 Mar 2026' });
    });
});

describe('limitRows', () => {
    const events = Array.from({ length: 10 }, (_, i) => ev(`E${i}`, `2026-11-28T0${i}:00:00Z`));
    it('keeps rows up to the Nth Event and drops trailing gaps and headings', () => {
        const rows = limitRows(buildNarrative(events), 4);
        expect(rows.filter((r) => r.type === 'event')).toHaveLength(4);
        expect(rows.at(-1)?.type).toBe('event');
    });
    it('returns everything when the limit is high enough', () => {
        const all = buildNarrative(events);
        expect(limitRows(all, 100)).toBe(all);
    });
});

describe('5,000 Events', () => {
    it('groups quickly and keeps every Event once', () => {
        const base = Date.UTC(2026, 10, 1);
        const many = Array.from({ length: 5000 }, (_, i) =>
            ev(`EVT-${i}`, new Date(base + i * 7 * 60_000).toISOString().replace('.000Z', 'Z')),
        );
        const started = performance.now();
        const rows = buildNarrative(many);
        expect(performance.now() - started).toBeLessThan(500);
        expect(rows.filter((r) => r.type === 'event')).toHaveLength(5000);
        expect(rows.filter((r) => r.type === 'day').reduce((n, d) => n + d.count, 0)).toBe(5000);
        expect(limitRows(rows, 200).filter((r) => r.type === 'event')).toHaveLength(200);
    });
});

describe('parseStatusChange', () => {
    it('reads the status, the one before and the reason', () => {
        expect(
            parseStatusChange('Incident status changed from open to contained: fs-fin-01 isolated'),
        ).toEqual({ from: 'open', to: 'contained', reason: 'fs-fin-01 isolated' });
        expect(parseStatusChange('Incident status changed from open to contained')).toEqual({
            from: 'open',
            to: 'contained',
            reason: '',
        });
    });
    it('refuses other text and unknown statuses', () => {
        expect(parseStatusChange('Host isolated')).toBeNull();
        expect(parseStatusChange('Incident status changed from open to nowhere')).toBeNull();
    });
});

describe('splitOngoing', () => {
    it('takes Events spanning more than an hour out as windows, keeping order', () => {
        const { windows, points } = splitOngoing([
            ev('A', '2026-12-05T17:00:00Z', '2026-12-06T15:02:00Z'),
            ev('B', '2026-12-05T21:31:00Z'),
            ev('C', '2026-12-05T22:00:00Z', '2026-12-05T23:00:00Z'),
            ev('D', '2026-12-05T22:10:00Z', '2026-12-05T23:10:01Z'),
        ]);
        expect(windows.map((e) => e.code)).toEqual(['A', 'D']);
        expect(points.map((e) => e.code)).toEqual(['B', 'C']);
    });
});

describe('ongoingBand', () => {
    it('places each window over the axis of every Event and labels the windows span', () => {
        const all = [
            ev('P', '2026-12-05T12:00:00Z'),
            ev('A', '2026-12-05T13:00:00Z', '2026-12-05T15:00:00Z'),
            ev('Q', '2026-12-05T16:00:00Z'),
        ];
        const band = ongoingBand([all[1] as NarrativeEvent], all, 3);
        expect(band?.label).toBe('5 Dec 13:00 to 5 Dec 15:00');
        expect(band?.bars[0]).toMatchObject({
            left: 25,
            width: 50,
            label: '5 Dec 13:00 to 5 Dec 15:00',
        });
        expect(band?.ticks.map((t) => t.label)).toEqual([
            '5 Dec 12:00',
            '5 Dec 14:00',
            '5 Dec 16:00',
        ]);
    });

    it('is null without windows', () => {
        expect(ongoingBand([], [ev('P', '2026-12-05T12:00:00Z')])).toBeNull();
    });
});

describe('fullStamp and recordedEnd', () => {
    it('prints the full UTC day and time, seconds only when asked', () => {
        expect(fullStamp('2026-12-05T21:31:47Z')).toBe('Sat 5 Dec 2026 21:31:47');
        expect(fullStamp('2026-12-05T21:31:47Z', false)).toBe('Sat 5 Dec 2026 21:31');
    });

    it('takes the Clock Skew back off a shown end', () => {
        expect(recordedEnd('2026-11-28T02:40:00Z', 94)).toBe('2026-11-28T02:38:26Z');
        expect(recordedEnd(null, 94)).toBeNull();
    });
});
