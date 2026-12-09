import { describe, expect, it } from 'vitest';
import {
    conflictLines,
    dimensions,
    dimensionValues,
    estateQuery,
    pendingLines,
    stateBadge,
    stateOfDetails,
    valueLabels,
    valueTones,
} from './estate';

const assertion = (
    value: App.Estate.StateValue,
    review: App.Reviews.ReviewStatus,
): App.Data.EstateAssertionData => ({
    id: 'a',
    reference: 'AST-4',
    incident: 'INC-1',
    value,
    disposition: 'proposed',
    review_status: review,
    revision_id: 'r',
    recorded_at: '2026-12-10T09:00:00+00:00',
    recorded_by: 'bot',
    reviewed_at: null,
    reviewed_by: null,
});

describe('estate', () => {
    it('never shows no evidence found as the green of not compromised', () => {
        expect(valueTones.investigated_no_evidence).not.toBe(valueTones.not_compromised);
        expect(valueLabels.investigated_no_evidence).not.toMatch(/clean|not compromised/i);
    });

    it('offers unknown first for every dimension', () => {
        for (const dimension of dimensions) {
            expect(dimensionValues[dimension][0]).toBe('unknown');
        }
    });

    it('describes proposals apart from the current value', () => {
        const state: App.Data.EstateStateData = {
            dimension: 'compromise',
            value: 'unknown',
            current: null,
            pending: [assertion('confirmed', 'unreviewed'), assertion('suspected', 'stale')],
            conflicts: [],
        };
        expect(pendingLines(state)).toEqual([
            'Confirmed (AST-4, INC-1)',
            'Suspected (AST-4, INC-1, support changed)',
        ]);
    });

    it('lists the readings of other Incidents that disagree', () => {
        const state: App.Data.EstateStateData = {
            dimension: 'compromise',
            value: 'not_compromised',
            current: assertion('not_compromised', 'accepted'),
            pending: [],
            conflicts: [assertion('confirmed', 'accepted')],
        };
        expect(conflictLines(state)).toEqual(['Confirmed (AST-4, INC-1)']);
    });

    it('builds a query from the filters that are set', () => {
        expect(
            estateQuery(
                {
                    kind: '',
                    q: ' web ',
                    pending: true,
                    vulnerable: true,
                    values: { compromise: 'unknown', coverage: '' },
                },
                'c1',
            ),
        ).toEqual({
            q: 'web',
            pending: '1',
            vulnerable: '1',
            compromise: 'unknown',
            cursor: 'c1',
        });
        expect(
            estateQuery({ kind: '', q: '', pending: false, vulnerable: false, values: {} }),
        ).toEqual({});
    });

    it('reads the dimension and value from State Assertion details, and nothing from other details', () => {
        expect(
            stateOfDetails({ dimension: 'coverage', value: 'investigated_no_evidence' }),
        ).toEqual({ dimension: 'coverage', value: 'investigated_no_evidence' });
        expect(stateOfDetails({ dimension: 'severity', value: 'confirmed' })).toBeNull();
        expect(stateOfDetails({ mechanism: 'cron' })).toBeNull();
        expect(stateOfDetails(null)).toBeNull();
        expect(stateBadge({ dimension: 'coverage', value: 'in_progress' })).toEqual({
            label: 'In progress',
            tone: 'info',
        });
        expect(stateBadge({})).toBeNull();
    });
});

describe('vulnerability states', () => {
    it('reads a vulnerability_state details object and tones its new values', () => {
        expect(stateBadge({ dimension: 'exposure', value: 'exposed' })).toEqual({
            label: 'Exposed',
            tone: 'bad',
        });
        expect(stateBadge({ dimension: 'remediation', value: 'verified' })).toEqual({
            label: 'Remediation verified',
            tone: 'ok',
        });
        expect(
            stateBadge({ dimension: 'exploitation', value: 'investigated_no_evidence' })?.tone,
        ).toBe('info');
        expect(stateBadge({ dimension: 'exposure', value: 'nonsense' })).toBeNull();
    });
});
