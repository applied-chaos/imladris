import { describe, expect, it } from 'vitest';
import { subjectLabels } from './purges';

describe('subjectLabels', () => {
    it('names every kind of record that can be purged', () => {
        expect(Object.values(subjectLabels)).toEqual(['Incident', 'Evidence Item', 'Observation']);
    });
});
