import { describe, expect, it } from 'vitest';
import {
    catalogueQuery,
    cvssMetric,
    estateSummary,
    scoreText,
    stateChips,
} from './vulnerabilities';

describe('vulnerabilities', () => {
    it('names CVSS base metrics and their values in words, keeping unknown codes as given', () => {
        expect(cvssMetric('AV', 'N')).toEqual({ label: 'Attack vector', value: 'Network' });
        expect(cvssMetric('UI', 'P')).toEqual({ label: 'User interaction', value: 'Passive' });
        expect(cvssMetric('S', 'C')).toEqual({ label: 'Scope', value: 'Changed' });
        expect(cvssMetric('VC', 'H')).toEqual({
            label: 'Vulnerable system confidentiality',
            value: 'High',
        });
        expect(cvssMetric('XX', 'Q')).toEqual({ label: 'XX', value: 'Q' });
    });

    it('writes a score and leaves a vulnerability with no vector without one', () => {
        expect(scoreText(9.8, 'critical')).toBe('9.8 Critical');
        expect(scoreText(5, 'medium')).toBe('5.0 Medium');
        expect(scoreText(null, null)).toBeNull();
    });

    it('keeps only the filters that are set', () => {
        expect(catalogueQuery({ kind: '', q: ' ' })).toEqual({});
        expect(catalogueQuery({ kind: 'cve', q: ' xz ' }, 'c1')).toEqual({
            kind: 'cve',
            q: 'xz',
            cursor: 'c1',
        });
    });

    it('makes a chip per dimension, unknown neutral, exposed bad, verified ok, never no-evidence green', () => {
        const state = (
            dimension: App.Vulnerabilities.VulnerabilityDimension,
            value: App.Estate.StateValue,
            pending = 0,
        ): App.Data.VulnerabilityStateData => ({
            dimension,
            value,
            current: null,
            pending: Array.from({ length: pending }, () => ({}) as App.Data.EstateAssertionData),
            conflicts: [],
        });
        const chips = stateChips([
            state('exposure', 'exposed'),
            state('exploitation', 'investigated_no_evidence', 2),
            state('remediation', 'unknown'),
        ]);

        expect(chips.map((c) => [c.dimension, c.tone, c.pending])).toEqual([
            ['exposure', 'bad', 0],
            ['exploitation', 'info', 2],
            ['remediation', 'plain', 0],
        ]);
        expect(stateChips([state('remediation', 'verified')])[0]?.tone).toBe('ok');
    });

    it('summarises the Estate column, and says nothing without Instances', () => {
        const none = {
            instances: 0,
            exposed: 0,
            exploitation_suspected: 0,
            exploitation_confirmed: 0,
            remediated: 0,
            verified: 0,
            pending: 0,
        };

        expect(estateSummary(none)).toEqual([]);
        expect(
            estateSummary({
                ...none,
                instances: 3,
                exposed: 2,
                exploitation_confirmed: 1,
                pending: 1,
            }),
        ).toEqual([
            '3 instances',
            '2 exposed',
            '1 exploitation confirmed',
            '1 with a proposal to review',
        ]);
        expect(estateSummary({ ...none, instances: 1 })).toEqual(['1 instance']);
    });
});
