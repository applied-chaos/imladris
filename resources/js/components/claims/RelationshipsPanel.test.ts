import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import RelationshipsPanel from './RelationshipsPanel.vue';

const relationship = {
    code: 'RL-001',
    type: 'communicates-with',
    source: { code: 'HO-001', kind: 'host', name: 'fs-01' },
    target: { code: 'IP-001', kind: 'ip_address', name: '203.0.113.9' },
    review_state: 'accepted',
    author_kind: 'human',
    created_by: 'ann',
    citations: [],
    tags: [{ name: 'c2', color: 'red', scope: 'incident' }],
} as unknown as App.Data.RelationshipData;

const props = {
    incident: 'INC-0001',
    observation: 'HO-001',
    outgoing: [relationship],
    incoming: [],
};

describe('RelationshipsPanel Tags', () => {
    it('shows the Tag editor to writers and plain chips to others', () => {
        const writer = mount(RelationshipsPanel, { props: { ...props, canWrite: true } });
        expect(writer.text()).toContain('c2');
        expect(writer.find('input[aria-label="Add a Tag"]').exists()).toBe(true);
        const reader = mount(RelationshipsPanel, { props });
        expect(reader.text()).toContain('c2');
        expect(reader.find('input[aria-label="Add a Tag"]').exists()).toBe(false);
    });
});
