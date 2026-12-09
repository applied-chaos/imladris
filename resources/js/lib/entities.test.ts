import { describe, expect, it } from 'vitest';
import { identifierChanges, identifierState, sortedIdentifiers, windowText } from './entities';

const ip = (
    value: string,
    valid_from: string | null = null,
    valid_to: string | null = null,
): App.Data.EntityIdentifierData => ({
    namespace: 'ip',
    value,
    valid_from,
    valid_to,
    source: 'test',
});

describe('identifierState', () => {
    const now = new Date('2026-10-14T00:00:00Z');

    it('treats the window as half-open', () => {
        expect(identifierState(ip('a'), now)).toBe('active');
        expect(identifierState(ip('a', '2026-10-14T00:00:00Z'), now)).toBe('active');
        expect(identifierState(ip('a', '2026-10-14T00:00:01Z'), now)).toBe('future');
        expect(identifierState(ip('a', null, '2026-10-14T00:00:00Z'), now)).toBe('ended');
        expect(identifierState(ip('a', null, '2026-10-14T00:00:01Z'), now)).toBe('active');
    });
});

describe('windowText', () => {
    it('says what is bounded', () => {
        expect(windowText(ip('a'))).toBe('Always');
        expect(windowText(ip('a', null, '2026-09-30T00:00:00Z'))).toBe('Until 2026-09-30 00:00');
        expect(windowText(ip('a', '2026-09-30T00:00:00Z'))).toBe('From 2026-09-30 00:00');
        expect(windowText(ip('a', '2026-01-01T00:00:00Z', '2026-09-30T00:00:00Z'))).toBe(
            '2026-01-01 00:00 to 2026-09-30 00:00',
        );
    });
});

describe('identifierChanges', () => {
    it('reports added, removed and moved windows', () => {
        const before = [ip('10.0.0.5'), ip('10.0.0.6')];
        const after = [
            ip('10.0.0.5', null, '2026-09-30T00:00:00Z'),
            ip('10.0.0.6'),
            ip('10.0.0.9'),
        ];

        const changes = identifierChanges(before, after);

        expect(changes.added.map((i) => i.value)).toEqual(['10.0.0.5', '10.0.0.9']);
        expect(changes.removed.map((i) => i.value)).toEqual(['10.0.0.5']);
        expect(identifierChanges(after, after)).toEqual({ added: [], removed: [] });
    });
});

describe('sortedIdentifiers', () => {
    it('orders by namespace, value then window start without mutating', () => {
        const input = [ip('b'), ip('a', '2026-02-01T00:00:00Z'), ip('a', '2026-01-01T00:00:00Z')];

        expect(sortedIdentifiers(input).map((i) => i.valid_from)).toEqual([
            '2026-01-01T00:00:00Z',
            '2026-02-01T00:00:00Z',
            null,
        ]);
        expect(input[0]?.value).toBe('b');
    });
});
