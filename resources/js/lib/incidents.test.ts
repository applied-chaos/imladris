import { describe, expect, it } from 'vitest';
import { flattenTree, grantableRoles } from './incidents';

function incident(reference: string, parent: string | null): App.Data.IncidentData {
    return {
        id: reference,
        reference,
        parent_id: parent,
        parent_reference: parent,
        title: reference,
        summary: null,
        version: 1,
        purged: false,
        created_at: '2026-12-09T10:00:00Z',
        roles: [],
        capabilities: [],
    };
}

describe('flattenTree', () => {
    it('puts children under their parent at any depth', () => {
        const rows = flattenTree([
            incident('INC-1', null),
            incident('INC-4', 'INC-2'),
            incident('INC-2', 'INC-1'),
            incident('INC-3', 'INC-1'),
        ]);

        expect(rows.map((row) => [row.incident.reference, row.depth])).toEqual([
            ['INC-1', 0],
            ['INC-2', 1],
            ['INC-4', 2],
            ['INC-3', 1],
        ]);
    });

    it('treats an Incident whose parent is not visible as a root', () => {
        const rows = flattenTree([incident('INC-2', 'INC-1'), incident('INC-3', 'INC-2')]);

        expect(rows.map((row) => [row.incident.reference, row.depth])).toEqual([
            ['INC-2', 0],
            ['INC-3', 1],
        ]);
    });
});

describe('grantableRoles', () => {
    it('offers Reviewer to Administrators only', () => {
        expect(grantableRoles(false)).not.toContain('reviewer');
        expect(grantableRoles(true)).toContain('reviewer');
        expect(grantableRoles(false)).toHaveLength(4);
    });
});
