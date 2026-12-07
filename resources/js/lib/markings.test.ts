import { describe, expect, it } from 'vitest';
import { anyOwnMarking } from './markings';

describe('anyOwnMarking', () => {
    it('is true only when some row overrides TLP or PAP', () => {
        expect(anyOwnMarking([])).toBe(false);
        expect(anyOwnMarking([{ tlp_inherited: true, pap_inherited: true }])).toBe(false);
        expect(
            anyOwnMarking([
                { tlp_inherited: true, pap_inherited: true },
                { tlp_inherited: true, pap_inherited: false },
            ]),
        ).toBe(true);
    });
});
