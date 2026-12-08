import { describe, expect, it } from 'vitest';
import { topNav } from './nav';

describe('topNav', () => {
    it('has unique ids and keeps settings for Admins', () => {
        expect(new Set(topNav.map((item) => item.id)).size).toBe(topNav.length);
        expect(topNav.find((item) => item.id === 'admin')?.adminOnly).toBe(true);
    });
});
