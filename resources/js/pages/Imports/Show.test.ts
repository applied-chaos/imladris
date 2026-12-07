import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/imports/IM-001',
    props: {
        auth: {
            user: {
                username: 'j.okafor',
                display_name: 'Jo Okafor',
                is_admin: false,
                avatar_url: null,
            },
        },
        incident: {
            incident: {
                code: 'INC-0031',
                title: 'File-server intrusion',
                status: 'open',
                default_tlp: 'AMBER',
                default_pap: 'AMBER',
                your_role: 'lead',
            },
            counts: {},
        },
    },
};

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: defineComponent({ setup: () => () => null }),
    router: { visit: vi.fn(), reload: vi.fn(), on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    api: {
        get: async () => ({
            total: 1,
            items: [
                {
                    code: 'HO-001',
                    type: 'observation',
                    record: 'app-01',
                    outcome: 'created',
                    warnings: [],
                    review_state: 'accepted',
                    tombstoned: false,
                },
            ],
        }),
        post: vi.fn(),
    },
}));

const { default: Show } = await import('./Show.vue');

function batch(review: { proposed: number; accepted: number; rejected: number }) {
    return {
        code: 'IM-001',
        status: 'succeeded',
        source: 'imladris enrich',
        bundle_version: '2.1',
        sha256: 'a'.repeat(64),
        problems: [],
        author: 'agent:enrichment',
        author_kind: 'agent',
        author_issuer: null,
        received_at: '2026-12-01T10:00:00Z',
        finished_at: '2026-12-01T10:00:01Z',
        review_state: 'accepted',
        records: 1,
        created: 1,
        matched: 0,
        warnings: 0,
        rolled_back_at: null,
        rolled_back_by: null,
        counts: [{ type: 'observation', records: 1, created: 1, matched: 0, review }],
        validation_warnings: [],
        duplicates: [],
        version: 1,
        parser: null,
        review,
        rolled_back: 0,
    };
}

async function open(review: { proposed: number; accepted: number; rejected: number }) {
    const wrapper = mount(Show, {
        props: {
            page: {
                import: batch(review),
                can_rollback: true,
                can_accept: true,
                can_restore: false,
                can_rollback_dependents: false,
            } as never,
        },
    });
    await flushPromises();
    return wrapper;
}

describe('Import view', () => {
    it('explains Agent claims while some are still proposed', async () => {
        const wrapper = await open({ proposed: 3, accepted: 16, rejected: 0 });
        expect(wrapper.text()).toContain('Agent claims stay Proposed');
        expect(wrapper.text()).not.toContain('All accepted');
    });

    it('says all accepted instead once no Agent claim is proposed', async () => {
        const wrapper = await open({ proposed: 0, accepted: 19, rejected: 0 });
        expect(wrapper.text()).not.toContain('Agent claims stay Proposed');
        expect(wrapper.text()).toContain('All accepted');
    });

    it('heads the name column Record, not Bundle id', async () => {
        const wrapper = await open({ proposed: 0, accepted: 19, rejected: 0 });
        const heads = wrapper.findAll('th').map((th) => th.text());
        expect(heads).toContain('Record');
        expect(heads).not.toContain('Bundle id');
        expect(wrapper.text()).toContain('app-01');
    });
});
