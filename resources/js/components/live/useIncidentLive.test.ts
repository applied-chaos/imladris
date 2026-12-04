import { describe, expect, it } from 'vitest';
import { isFullVisit } from './useIncidentLive';

describe('isFullVisit', () => {
    it('is false for partial reloads so the banner survives a poll', () => {
        expect(isFullVisit({ only: ['imports'], except: [] })).toBe(false);
        expect(isFullVisit({ only: [], except: ['x'] })).toBe(false);
    });

    it('is true for a visit that replaces every prop', () => {
        expect(isFullVisit({ only: [], except: [] })).toBe(true);
    });
});
