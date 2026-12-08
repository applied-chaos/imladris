import { describe, expect, it } from 'vitest';
import { appTitle, pageTitle } from './title';

describe('page titles', () => {
    it('puts the code before the title', () => {
        expect(pageTitle({ code: 'A-1', title: 'Sign-in allowlist' })).toBe(
            'A-1 Sign-in allowlist',
        );
    });

    it('shortens a long title on a word boundary', () => {
        const title = pageTitle({ title: 'word '.repeat(30).trim() });
        expect(title.length).toBeLessThanOrEqual(61);
        expect(title.endsWith('…')).toBe(true);
    });

    it('names the app after the page, or alone', () => {
        expect(appTitle('User settings')).toBe('User settings - Imladris');
        expect(appTitle('')).toBe('Imladris');
    });
});
