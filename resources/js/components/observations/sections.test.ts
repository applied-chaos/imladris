import { describe, expect, it } from 'vitest';
import { noneYet } from './sections';

describe('noneYet', () => {
    it('names the empty sections in one line and leaves out the rest', () => {
        expect(
            noneYet([
                { label: 'Services and Files', rows: 3 },
                { label: 'Software installed', rows: 0 },
                { label: 'Exposures', rows: 0 },
                { label: 'Events', rows: 0 },
            ]),
        ).toBe('None yet: Software installed, Exposures, Events.');
    });

    it('says nothing while a section is still loading or when none is empty', () => {
        expect(
            noneYet([
                { label: 'Events', rows: null },
                { label: 'Software installed', rows: 2 },
            ]),
        ).toBeNull();
    });
});
