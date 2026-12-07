import { describe, expect, it } from 'vitest';
import {
    actionsFor,
    addTarget,
    disclosed,
    doneAtToUtc,
    dueText,
    filterActions,
    targetErrors,
    targetKey,
} from './actions';

function action(over: Partial<App.Data.CourseOfActionData>): App.Data.CourseOfActionData {
    return {
        code: 'CA-001',
        name: 'Isolate fs-01',
        description: '',
        description_html: '',
        status: 'planned',
        owner: null,
        due: null,
        done_at: null,
        targets: [],
        confidence: null,
        review_state: 'accepted',
        support: null,
        overdue: false,
        citation_count: 0,
        author: 'ann',
        author_kind: 'human',
        recorded_at: '2026-12-01T00:00:00Z',
        updated_at: '2026-12-01T00:00:00Z',
        version: 1,
        tlp: 'AMBER',
        pap: 'AMBER',
        tlp_inherited: true,
        pap_inherited: true,
        tags: [],
        ...over,
    };
}

const host = {
    relation: 'remediates',
    code: 'HO-001',
    kind: 'host',
    name: 'fs-01',
    reference: false,
} as const;

describe('filterActions', () => {
    const items = [
        action({ code: 'CA-001', owner: 'ann', targets: [host] }),
        action({ code: 'CA-002', name: 'Reset passwords', status: 'done', overdue: false }),
        action({
            code: 'CA-003',
            name: 'Block domain',
            owner: 'bob',
            overdue: true,
            due: '2020-01-01',
        }),
    ];
    const none = { status: '', owner: '', query: '', overdue: false } as const;

    it('filters by status, owner, overdue and text over name, code and targets', () => {
        expect(filterActions(items, { ...none, status: 'done' }).map((a) => a.code)).toEqual([
            'CA-002',
        ]);
        expect(filterActions(items, { ...none, owner: 'ann' }).map((a) => a.code)).toEqual([
            'CA-001',
        ]);
        expect(filterActions(items, { ...none, owner: '-' }).map((a) => a.code)).toEqual([
            'CA-002',
        ]);
        expect(filterActions(items, { ...none, overdue: true }).map((a) => a.code)).toEqual([
            'CA-003',
        ]);
        expect(filterActions(items, { ...none, query: 'fs-01' }).map((a) => a.code)).toEqual([
            'CA-001',
        ]);
        expect(filterActions(items, { ...none, query: 'ca-003' }).map((a) => a.code)).toEqual([
            'CA-003',
        ]);
    });
});

describe('targets', () => {
    it('finds actions by target code', () => {
        const items = [action({ code: 'CA-001', targets: [host] }), action({ code: 'CA-002' })];
        expect(actionsFor(items, 'HO-001').map((a) => a.code)).toEqual(['CA-001']);
    });

    it('does not add the same relation and code twice', () => {
        const one = [{ relation: 'remediates', code: 'HO-001', name: 'fs-01' }] as const;
        expect(addTarget([...one], { ...one[0], code: 'ho-001' })).toHaveLength(1);
        expect(
            addTarget([...one], { relation: 'mitigates', code: 'HO-001', name: 'fs-01' }),
        ).toHaveLength(2);
        expect(targetKey(one[0])).toBe('remediates:HO-001');
    });

    it('maps field errors to the target they name', () => {
        const map = targetErrors({
            'targets.1.code': ['HO-099 is not an Observation in this Incident.'],
            name: ['x'],
        });
        expect([...map.entries()]).toEqual([[1, 'HO-099 is not an Observation in this Incident.']]);
    });
});

describe('form helpers', () => {
    it('words due dates', () => {
        expect(dueText({ due: null, overdue: false })).toBe('No due date');
        expect(dueText({ due: '2026-12-01', overdue: true })).toBe('2026-12-01, overdue');
    });

    it('converts a local time to UTC and refuses garbage', () => {
        expect(doneAtToUtc('')).toBeNull();
        expect(doneAtToUtc('nope')).toBeNull();
        expect(doneAtToUtc('2026-12-01T10:00')).toMatch(/^2026-12-01T\d\d:00:00\.000Z$/);
    });

    it('opens only the groups that hold something or failed', () => {
        const empty = { owner: '', due: '', doneAt: '', description: '', confidence: null };
        expect(disclosed(empty, {})).toEqual({ owner: false, description: false, more: false });
        expect(disclosed({ ...empty, due: '2026-12-01' }, {}).owner).toBe(true);
        expect(disclosed(empty, { owner: ['bad'] }).owner).toBe(true);
        expect(disclosed({ ...empty, confidence: 50 }, {}).more).toBe(true);
    });
});
