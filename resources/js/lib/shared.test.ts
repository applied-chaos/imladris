import { describe, expect, it } from 'vitest';
import { mayWrite } from './shared';

describe('mayWrite', () => {
    it('is false for a Viewer and for any role once the Incident is closed', () => {
        expect(mayWrite({ your_role: 'analyst', status: 'contained' })).toBe(true);
        expect(mayWrite({ your_role: 'lead', status: 'open' })).toBe(true);
        expect(mayWrite({ your_role: 'viewer', status: 'open' })).toBe(false);
        expect(mayWrite({ your_role: 'lead', status: 'closed' })).toBe(false);
        expect(mayWrite({ your_role: 'analyst', status: 'closed' })).toBe(false);
    });
});
