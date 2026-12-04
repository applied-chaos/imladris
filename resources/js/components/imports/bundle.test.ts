import { describe, expect, it } from 'vitest';
import { bundleType } from './bundle';

describe('bundleType', () => {
    it('sends NDJSON for .ndjson files and JSON otherwise', () => {
        expect(bundleType('x.NDJSON')).toBe('application/x-ndjson');
        expect(bundleType('x.json')).toBe('application/json');
    });
});
