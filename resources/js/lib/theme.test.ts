import { describe, expect, it } from 'vitest';
import { resolveTheme } from './theme';

describe('resolveTheme', () => {
    it('prefers ?theme= over the saved choice and ignores junk', () => {
        expect(resolveTheme('?theme=dark', 'light')).toBe('dark');
        expect(resolveTheme('', 'dark')).toBe('dark');
        expect(resolveTheme('?theme=neon', 'bogus')).toBe('light');
    });
});
