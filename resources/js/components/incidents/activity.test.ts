import { describe, expect, it } from 'vitest';
import { activitySummary, activityTimes } from './activity';

describe('activityTimes', () => {
    it('shows the date on the first entry and when the day changes, otherwise only the time', () => {
        expect(
            activityTimes(['2026-12-04T23:03:00Z', '2026-12-04T22:10:00Z', '2026-12-03T09:00:00Z']),
        ).toEqual(['2026-12-04 23:03 UTC', '22:10 UTC', '2026-12-03 09:00 UTC']);
    });
});

function entry(over: Partial<App.Data.ActivityData>): App.Data.ActivityData {
    return {
        sequence: 1,
        occurred_at: '2026-12-04T23:03:00Z',
        author: 'analyst',
        author_kind: 'human',
        entity_type: 'events',
        action: 'updated',
        code: 'EVT-012',
        review_state: null,
        count: 1,
        records: 1,
        ...over,
    };
}

describe('activitySummary', () => {
    it('names the record of a single entry', () => {
        expect(activitySummary(entry({}))).toEqual({
            code: 'EVT-012',
            label: null,
            text: 'updated',
        });
    });

    it('counts repeated changes to one record', () => {
        expect(activitySummary(entry({ count: 8 }))).toEqual({
            code: 'EVT-012',
            label: null,
            text: 'updated 8 times',
        });
    });

    it('counts the records of a run across several records', () => {
        expect(activitySummary(entry({ count: 9, records: 8 }))).toEqual({
            code: null,
            label: '8 Events',
            text: 'updated',
        });
        expect(
            activitySummary(
                entry({ entity_type: 'evidence', action: 'created', count: 2, records: 2 }),
            ),
        ).toEqual({
            code: null,
            label: '2 Evidence items',
            text: 'created',
        });
        expect(
            activitySummary(entry({ entity_type: 'course_of_actions', count: 3, records: 3 })),
        ).toEqual({
            code: null,
            label: '3 Courses of Action',
            text: 'updated',
        });
    });

    it('labels an uncoded entry by its kind', () => {
        expect(
            activitySummary(
                entry({ entity_type: 'incident_members', action: 'created', code: null }),
            ),
        ).toEqual({
            code: null,
            label: 'Member',
            text: 'created',
        });
        expect(
            activitySummary(
                entry({
                    entity_type: 'incident_members',
                    action: 'created',
                    code: null,
                    count: 2,
                    records: 2,
                }),
            ),
        ).toEqual({ code: null, label: '2 Members', text: 'created' });
    });
});
