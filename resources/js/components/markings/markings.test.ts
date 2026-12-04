import { describe, expect, it } from 'vitest';
import { asPap, asTlp, hint, loosens, optionsFor, rank } from './markings';

describe('marking order', () => {
    it('runs loosest to strictest, with AMBER+STRICT between AMBER and RED', () => {
        expect(optionsFor('TLP').map((o) => o.value)).toEqual([
            'CLEAR',
            'GREEN',
            'AMBER',
            'AMBER+STRICT',
            'RED',
        ]);
        expect(optionsFor('PAP').map((o) => o.value)).toEqual(['CLEAR', 'GREEN', 'AMBER', 'RED']);
        expect(rank('TLP', 'AMBER+STRICT')).toBeGreaterThan(rank('TLP', 'AMBER'));
    });

    it('treats only a less strict choice as loosening', () => {
        expect(loosens('TLP', 'RED', 'AMBER')).toBe(true);
        expect(loosens('TLP', 'AMBER', 'AMBER')).toBe(false);
        expect(loosens('TLP', 'AMBER', 'AMBER+STRICT')).toBe(false);
        expect(loosens('PAP', 'AMBER', 'GREEN')).toBe(true);
    });
});

describe('typed lookups', () => {
    it('gives one hint per value and narrows unknown input to the union', () => {
        expect(hint('TLP', 'AMBER+STRICT')).toBe('Organisation only, not clients');
        expect(hint('PAP', 'RED')).toBe('No action against the source');
        expect(asTlp('RED', 'AMBER')).toBe('RED');
        expect(asTlp('PURPLE', 'AMBER')).toBe('AMBER');
        expect(asPap(null, 'GREEN')).toBe('GREEN');
    });
});
