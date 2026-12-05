import { expect, it, describe as suite } from 'vitest';
import {
    confidenceScore,
    describe,
    kindFields,
    kindLabel,
    kinds,
    payloadFrom,
    valuesFrom,
} from './kinds';

suite('kinds', () => {
    it('has a field list and a label for every Kind', () => {
        for (const kind of kinds) {
            expect(kindLabel[kind]).toBeTruthy();
            expect(kindFields[kind].length).toBeGreaterThan(0);
        }
    });

    it('sends scores inside the band of their label', () => {
        expect(confidenceScore.none).toBe(0);
        expect(confidenceScore.low).toBeGreaterThanOrEqual(1);
        expect(confidenceScore.low).toBeLessThan(30);
        expect(confidenceScore.med).toBeGreaterThanOrEqual(30);
        expect(confidenceScore.med).toBeLessThan(70);
        expect(confidenceScore.high).toBeGreaterThanOrEqual(70);
    });

    it('describes a File by a shortened hash', () => {
        const sha = `5d1e07${'0'.repeat(54)}9a3c`;
        expect(describe({ kind: 'file', attributes: { sha256: sha } })).toBe('sha256 5d1e07…9a3c');
        expect(describe({ kind: 'service', attributes: { host: 'HO-003' } })).toBe('on HO-003');
    });

    it('round-trips Software languages as a comma list and keeps the CPE behind the disclosure', () => {
        expect(
            kindFields.software.filter((field) => !field.more).map((field) => field.name),
        ).toEqual(['name', 'vendor', 'product_version']);
        const values = valuesFrom('software', { name: 'OpenSSH', languages: ['C', 'Python'] });
        expect(values.languages).toBe('C, Python');
        expect(payloadFrom('software', { ...values, languages: 'C,  Python ,' }).languages).toEqual(
            ['C', 'Python'],
        );
    });
});
