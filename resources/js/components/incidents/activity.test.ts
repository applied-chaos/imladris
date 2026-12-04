import { describe, expect, it } from 'vitest';
import { activityTimes } from './activity';

describe('activityTimes', () => {
    it('shows the date on the first entry and when the day changes, otherwise only the time', () => {
        expect(
            activityTimes(['2026-12-04T23:03:00Z', '2026-12-04T22:10:00Z', '2026-12-03T09:00:00Z']),
        ).toEqual(['2026-12-04 23:03 UTC', '22:10 UTC', '2026-12-03 09:00 UTC']);
    });
});
