import { flushPromises, mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/actions/new',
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
                your_role: 'analyst',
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

const post = vi.fn(async () => ({ action: { code: 'CA-001' } }));
const patch = vi.fn(async () => ({ action: { code: 'CA-001' } }));
vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    isStale: () => false,
    api: { get: async () => [], post, patch },
}));

const { default: ActionForm } = await import('./Form.vue');

const existing = {
    code: 'CA-001',
    name: 'Reset the service account',
    status: 'done',
    owner: 'j.okafor',
    due: '2026-12-05',
    done_at: '2026-12-04T23:15:00Z',
    description: '',
    confidence: null,
    targets: [],
    version: 3,
    tlp: 'AMBER',
    pap: 'AMBER',
    tlp_inherited: true,
    pap_inherited: true,
};

function open(action: Record<string, unknown> | null = null) {
    return mount(ActionForm, {
        props: {
            page: {
                detail: action === null ? null : { action },
                owners: ['j.okafor'],
                prefill: null,
                agent: false,
            } as never,
        },
    });
}

function labelled(wrapper: ReturnType<typeof open>, text: string) {
    const label = wrapper.findAll('label').find((l) => l.text().startsWith(text));
    if (label === undefined) {
        throw new Error(`No label ${text}`);
    }
    return wrapper.find(`[id="${label.attributes('for')}"]`);
}

describe('Course of Action form', () => {
    beforeEach(() => {
        post.mockClear();
        patch.mockClear();
    });

    it('keeps optional fields behind one More fields disclosure, closed on a new action', () => {
        const wrapper = open();
        const more = wrapper.findAll('details');
        expect(more).toHaveLength(1);
        expect(more[0]?.find('summary').text()).toContain('More fields');
        expect(more[0]?.attributes('open')).toBeUndefined();
        expect(wrapper.text()).not.toContain('Owner and dates');
    });

    it('opens More fields when the action already holds optional values', () => {
        const wrapper = open(existing);
        expect(wrapper.find('details').attributes('open')).toBeDefined();
    });

    it('shows Done at and Due as ISO text, Done at in UTC', () => {
        const wrapper = open(existing);
        const doneAt = labelled(wrapper, 'Done at (UTC)');
        expect(doneAt.attributes('type')).toBeUndefined();
        expect((doneAt.element as HTMLInputElement).value).toBe('2026-12-04 23:15');
        const due = labelled(wrapper, 'Due');
        expect(due.attributes('type')).toBeUndefined();
        expect((due.element as HTMLInputElement).value).toBe('2026-12-05');
    });

    it('sends a typed Done at as that UTC time', async () => {
        const wrapper = open({ ...existing, status: 'planned', done_at: null });
        await wrapper.find('input[name="status"][value="done"]').setValue(true);
        await labelled(wrapper, 'Done at (UTC)').setValue('2026-12-04 07:30');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(patch).toHaveBeenCalledWith(
            '/api/incidents/INC-0031/actions/CA-001',
            expect.objectContaining({ done_at: '2026-12-04T07:30:00Z', due: '2026-12-05' }),
        );
    });

    it('refuses a Done at or Due it cannot read, without saving', async () => {
        const wrapper = open(existing);
        await labelled(wrapper, 'Done at (UTC)').setValue('yesterday');
        await labelled(wrapper, 'Due').setValue('05/12/2026');
        await wrapper.find('form').trigger('submit');
        await flushPromises();
        expect(patch).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Use the form 2026-12-03 07:30');
        expect(wrapper.text()).toContain('Use the form 2026-12-03.');
    });
});
