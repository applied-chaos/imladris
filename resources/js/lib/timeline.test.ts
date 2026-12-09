import { describe, expect, it } from 'vitest';
import {
    axisTicks,
    domainOf,
    evidenceHref,
    filterQuery,
    itemHref,
    layoutTrack,
    skewNote,
    timeText,
    trackLabels,
    trackOrder,
} from './timeline';

const time = (
    earliest: string | null,
    latest: string | null,
    extra: Partial<App.Data.TimelineTimeData> = {},
): App.Data.TimelineTimeData => ({
    earliest,
    latest,
    stored_earliest: earliest,
    stored_latest: latest,
    source_timestamp: null,
    skew: null,
    ...extra,
});

const item = (
    reference: string,
    at: App.Data.TimelineTimeData,
    kind: App.Timeline.ItemKind = 'observation',
): App.Data.TimelineItemData => ({ reference, time: at, kind }) as App.Data.TimelineItemData;

describe('timeline helpers', () => {
    it('labels every track once, in lane order', () => {
        expect(trackOrder).toHaveLength(5);
        expect(trackOrder.map((t) => trackLabels[t])).toEqual([
            'Attacker',
            'Exfiltration',
            'Defender',
            'Remediation',
            'Investigation',
        ]);
    });

    it('prints an instant, a range and unknown bounds without inventing a time', () => {
        expect(timeText(time('2026-10-14T02:14:07+00:00', '2026-10-14T02:14:07+00:00'))).toBe(
            '2026-10-14 02:14',
        );
        expect(timeText(time('2026-10-14T02:00:00+00:00', '2026-10-14T04:00:00+00:00'))).toBe(
            '2026-10-14 02:00 to 2026-10-14 04:00',
        );
        expect(timeText(time(null, '2026-10-14T05:00:00+00:00'))).toBe('… to 2026-10-14 05:00');
        expect(timeText(time(null, null))).toBe('Time unknown');
        expect(timeText(time(null, null, { source_timestamp: 'about 3am' }))).toBe('about 3am');
    });

    it('explains a skew correction with the stored time, and says nothing without one', () => {
        expect(skewNote(time('2026-10-14T02:10:07+00:00', null))).toBeNull();
        const skewed = time('2026-10-14T02:10:07+00:00', '2026-10-14T02:10:07+00:00', {
            stored_earliest: '2026-10-14T02:14:07+00:00',
            skew: {
                correction_id: 'c',
                source: 'EVD-1',
                offset_seconds: -240,
                rationale: 'ran fast',
            },
        });
        expect(skewNote(skewed)).toBe(
            'Clock-skew corrected by -4 min (ran fast); recorded as 2026-10-14 02:14',
        );
    });

    it('links evidence at the cited range and only Assertions to a page', () => {
        expect(
            evidenceHref('INC-1', {
                observation: 'OBS-1',
                evidence_item_id: 'x',
                evidence_reference: 'EVD-2',
                reference: 'lines:1-3',
            }),
        ).toBe('/incidents/INC-1/evidence/EVD-2?range=lines%3A1-3');
        expect(itemHref('INC-1', item('AST-4', time(null, null), 'assertion'))).toBe(
            '/incidents/INC-1/assertions/AST-4',
        );
        expect(itemHref('INC-1', item('OBS-4', time(null, null)))).toBeNull();
    });

    it('spans the placed items and widens a single instant', () => {
        expect(domainOf([])).toBeNull();
        expect(domainOf([item('a', time(null, null))])).toBeNull();
        const spread = domainOf([
            item('a', time('2026-10-14T01:00:00Z', '2026-10-14T02:00:00Z')),
            item('b', time(null, '2026-10-14T05:00:00Z')),
        ]);
        expect(spread).toEqual({
            min: Date.parse('2026-10-14T01:00:00Z'),
            max: Date.parse('2026-10-14T05:00:00Z'),
        });
        const lone = domainOf([item('a', time('2026-10-14T01:00:00Z', '2026-10-14T01:00:00Z'))]);
        expect(lone && lone.max - lone.min).toBe(3_600_000);
    });

    it('lays marks out by time, packs overlaps into rows and runs an open interval off its unknown end', () => {
        const domain = {
            min: Date.parse('2026-10-14T00:00:00Z'),
            max: Date.parse('2026-10-14T10:00:00Z'),
        };
        const { marks, rows } = layoutTrack(
            [
                item('a', time('2026-10-14T01:00:00Z', '2026-10-14T05:00:00Z')),
                item('b', time('2026-10-14T02:00:00Z', '2026-10-14T02:00:00Z')),
                item('c', time('2026-10-14T08:00:00Z', null)),
                item('d', time(null, '2026-10-14T09:00:00Z')),
                item('unplaced', time(null, null)),
            ],
            domain,
        );
        expect(rows).toBe(2);
        expect(marks.map((m) => [m.item.reference, m.row, m.open])).toEqual([
            ['a', 0, null],
            ['b', 1, null],
            ['c', 0, 'end'],
            ['d', 0, 'start'],
        ]);
        expect(marks[0]).toMatchObject({ left: 10, width: 40 });
        expect(marks[1]).toMatchObject({ left: 20, width: 0 });
    });

    it('labels the axis from the first to the last instant', () => {
        const ticks = axisTicks(
            { min: Date.parse('2026-10-14T00:00:00Z'), max: Date.parse('2026-10-14T04:00:00Z') },
            3,
        );
        expect(ticks).toEqual([
            { at: 0, label: '2026-10-14 00:00' },
            { at: 50, label: '2026-10-14 02:00' },
            { at: 100, label: '2026-10-14 04:00' },
        ]);
    });

    it('builds the filter query from the set fields, sending times as UTC, and refuses an unreadable time', () => {
        const blank = {
            entity: '',
            kind: '',
            track: '',
            type: '',
            confidence: '',
            review_status: '',
            from: '',
            to: '',
            as_of: '',
        };
        const parse = (text: string): string | null =>
            text === '2026-10-14 02:00' ? '2026-10-14T02:00:00Z' : null;
        expect(filterQuery(blank, parse)).toEqual({});
        expect(
            filterQuery(
                { ...blank, entity: ' ENT-1 ', track: 'defender', from: '2026-10-14 02:00' },
                parse,
            ),
        ).toEqual({
            entity: 'ENT-1',
            track: 'defender',
            from: '2026-10-14T02:00:00Z',
        });
        expect(filterQuery({ ...blank, to: 'yesterday' }, parse)).toBeNull();
    });
});
