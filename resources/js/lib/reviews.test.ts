import { describe, expect, it } from 'vitest';
import {
    changeSummary,
    changesAfterReview,
    decisions,
    reviewQueueHref,
    supportText,
} from './reviews';

const change = (afterReview: boolean): App.Data.SupportChangeData => ({
    kind: 'retraction',
    at: '2026-12-10T11:00:00+00:00',
    reference: 'OBS-1',
    via: null,
    detail: 'timezone misread',
    after_review: afterReview,
});

describe('reviews', () => {
    it('lists the four decisions', () => {
        expect(decisions).toEqual(['accept', 'dispute', 'refute', 'supersede']);
    });

    it('keeps only changes after the review', () => {
        expect(changesAfterReview([change(false), change(true)])).toHaveLength(1);
    });

    it('summarises the first change that came after the review', () => {
        expect(changeSummary([])).toBeNull();
        expect(changeSummary([change(true), change(true)])).toBe(
            'Observation retracted: OBS-1, timezone misread (and 1 more)',
        );
    });

    it('words Independent Support with the right plurals', () => {
        expect(
            supportText({ evidence_objects: 1, supporting_observations: 2, single_source: true }),
        ).toBe('1 distinct Evidence Object behind 2 supporting Observations');
    });

    it('builds the queue link', () => {
        expect(reviewQueueHref('INC-1')).toBe('/incidents/INC-1/review');
    });
});
