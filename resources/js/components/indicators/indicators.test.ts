import { describe, expect, it } from 'vitest';
import {
    addLink,
    disclosed,
    linkErrors,
    linkKey,
    listUrl,
    narrowPattern,
    narrowValidity,
    patternExcerpt,
} from './indicators';

describe('indicator helpers', () => {
    it('does not add the same link twice, ignoring code case', () => {
        const once = addLink([], { relation: 'based-on', code: 'ip-001', name: 'a' });
        expect(addLink(once, { relation: 'based-on', code: 'IP-001', name: 'a' })).toHaveLength(1);
        expect(linkKey({ relation: 'indicates', code: 'ip-001' })).toBe('indicates:IP-001');
        expect(addLink(once, { relation: 'indicates', code: 'IP-001', name: 'a' })).toHaveLength(2);
    });

    it('maps link errors to their picked row', () => {
        const out = linkErrors({
            'links.1.code': ['bad', 'worse'],
            'links.1.relation': ['x'],
            name: ['n'],
        });
        expect([...out]).toEqual([[1, 'bad']]);
    });

    it('builds the list URL without empty filters', () => {
        expect(listUrl('INC-0001', { pattern_type: '', valid: '' })).toBe(
            '/incidents/INC-0001/indicators',
        );
        expect(listUrl('INC-0001', { pattern_type: 'stix', valid: 'expired' })).toBe(
            '/incidents/INC-0001/indicators?pattern_type=stix&valid=expired',
        );
    });

    it('narrows filter values', () => {
        expect(narrowPattern('yara')).toBe('yara');
        expect(narrowPattern('x')).toBe('');
        expect(narrowValidity('expired')).toBe('expired');
        expect(narrowValidity('x')).toBe('');
    });

    it('cuts a pattern to its first line', () => {
        expect(patternExcerpt('\n  rule a {\n}')).toBe('rule a {');
        expect(patternExcerpt('x'.repeat(100), 10)).toBe(`${'x'.repeat(9)}…`);
    });

    it('opens only groups that hold something or failed', () => {
        const empty = {
            name: '',
            description: '',
            validFrom: '',
            validUntil: '',
            types: [],
            phases: [],
            confidence: null,
            indicates: 0,
        };
        expect(Object.values(disclosed(empty, {})).some(Boolean)).toBe(false);
        const open = disclosed(empty, { 'links.0.code': ['x'], valid_until: ['y'] });
        expect(open.indicates).toBe(true);
        expect(open.validity).toBe(true);
        expect(open.more).toBe(false);
        expect(disclosed({ ...empty, types: ['benign'] }, {}).classify).toBe(true);
    });
});
