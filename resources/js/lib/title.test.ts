import { describe, expect, it } from 'vitest';
import { appTitle, pageTitle } from './title';

describe('page titles', () => {
    it('puts the record code before the title and the Incident after it', () => {
        expect(
            pageTitle({ code: 'FD-001', title: 'Attacker used RDP', incident: 'INC-0001' }),
        ).toBe('FD-001 Attacker used RDP - INC-0001');
    });

    it('does not repeat the Incident code when the page is the Incident', () => {
        expect(
            pageTitle({ code: 'INC-0001', title: 'Finance intrusion', incident: 'INC-0001' }),
        ).toBe('INC-0001 Finance intrusion');
    });

    it('shortens a long title on a word boundary', () => {
        const title = pageTitle({ title: 'word '.repeat(30).trim() });
        expect(title.length).toBeLessThanOrEqual(61);
        expect(title.endsWith('…')).toBe(true);
    });

    it('names the app after the page, or alone', () => {
        expect(appTitle('Findings - INC-0001')).toBe('Findings - INC-0001 - Imladris');
        expect(appTitle('')).toBe('Imladris');
    });
});
