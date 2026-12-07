import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/review',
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

const post = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: defineComponent({ setup: () => () => null }),
    router: { visit: vi.fn(), reload: vi.fn(), get: vi.fn(), on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

function detail(code: string) {
    return {
        code,
        kind: 'verdict',
        claim: `${code} claim`,
        author: 'agent:enrichment',
        author_kind: 'agent',
        review_state: 'proposed',
        support: 'supported',
        counted_links: 1,
        confidence: null,
        confidence_label: null,
        proposed_at: '2026-12-01T10:00:00Z',
        import_code: null,
        author_issuer: null,
        reviewed_by: null,
        reviewed_at: null,
        reason: '',
        citations: [],
        support_detail: null,
        relied_on_by: [],
    };
}

vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    conflictCodes: () => [],
    api: {
        get: async (url: string) => detail(url.split('/').pop() ?? ''),
        post: (...args: unknown[]) => post(...args),
    },
}));

const { default: Review } = await import('./Index.vue');

function claim(code: string) {
    const {
        author_issuer,
        reviewed_by,
        reviewed_at,
        reason,
        citations,
        support_detail,
        relied_on_by,
        ...rest
    } = detail(code);
    return { ...rest, tags: [] };
}

function open() {
    return mount(Review, {
        attachTo: document.body,
        props: {
            queue: {
                items: [claim('VD-001'), claim('VD-002')],
                counts: { all: 2 },
                agents: [],
                imports: [],
            } as never,
            filter: '',
            filter_error: null,
        },
        global: { stubs: { FilterBar: true, LiveBanner: true } },
    });
}

function press(key: string): void {
    document.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
}

beforeEach(() => {
    post.mockReset();
    post.mockImplementation(async (url: string) => ({
        ...detail(url.split('/').at(-2) ?? ''),
        review_state: 'accepted',
    }));
});
afterEach(() => {
    document.body.innerHTML = '';
});

describe('Review queue keys', () => {
    it('accepts the active claim with a', async () => {
        const wrapper = open();
        press('j');
        press('j');
        await flushPromises();
        press('a');
        await flushPromises();
        expect(post).toHaveBeenCalledTimes(1);
        expect(post.mock.calls[0]?.[0]).toBe('/api/incidents/INC-0031/review/VD-002/accept');
        wrapper.unmount();
    });

    it('never rejects with r: it opens the claim and focuses the required reason', async () => {
        const wrapper = open();
        press('j');
        await flushPromises();
        press('r');
        await flushPromises();
        expect(post).not.toHaveBeenCalled();
        expect(document.activeElement?.id).toBe('reason');
        expect(wrapper.text()).toContain('VD-001 claim');

        // Typing a reason does not trigger shortcuts; the Reject button sends it.
        const reason = wrapper.find('textarea#reason');
        await reason.setValue('Wrong host');
        reason.element.dispatchEvent(new KeyboardEvent('keydown', { key: 'a', bubbles: true }));
        await flushPromises();
        expect(post).not.toHaveBeenCalled();
        const reject = wrapper.findAll('button').find((b) => b.text() === 'Reject claim');
        await reject?.trigger('click');
        await flushPromises();
        expect(post).toHaveBeenCalledWith('/api/incidents/INC-0031/review/VD-001/reject', {
            reason: 'Wrong host',
        });
        wrapper.unmount();
    });

    it('opens the active claim in the aside on Enter', async () => {
        const wrapper = open();
        press('j');
        press('j');
        await flushPromises();
        press('Enter');
        await flushPromises();
        expect(wrapper.find('aside').text()).toContain('VD-002 claim');
        expect(post).not.toHaveBeenCalled();
        wrapper.unmount();
    });
});
