import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/observations/IP-001/verdicts/new',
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
    router: { visit: vi.fn(), on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

const post = vi.fn(async () => ({}));
vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    api: {
        get: async (url: string) =>
            url.includes('/evidence')
                ? [
                      {
                          view: 'full',
                          status: 'registered',
                          code: 'EV-002',
                          title: 'Firewall log',
                          sha256: 'b'.repeat(64),
                      },
                      {
                          view: 'full',
                          status: 'registered',
                          code: 'EV-001',
                          title: 'Disk image',
                          sha256: 'a'.repeat(64),
                      },
                  ]
                : [],
        post,
    },
}));

const { default: AddVerdict } = await import('./AddVerdict.vue');

async function open() {
    const wrapper = mount(AddVerdict, {
        props: { target: { code: 'IP-001', name: '192.0.2.10', kind: 'ip_address' } as never },
    });
    await flushPromises();
    return wrapper;
}

const submit = (wrapper: Awaited<ReturnType<typeof open>>) => wrapper.find('button[type="submit"]');

describe('Add Verdict', () => {
    it('starts with no Verdict and no Evidence chosen', async () => {
        const wrapper = await open();
        expect(
            wrapper
                .findAll('input[name="verdict"]')
                .some((r) => (r.element as HTMLInputElement).checked),
        ).toBe(false);
        expect((wrapper.find('form select').element as HTMLSelectElement).value).toBe('');
        expect(wrapper.text()).not.toContain('1 supporting');
    });

    it('keeps Add Verdict disabled until a Verdict and supporting Evidence are chosen', async () => {
        const wrapper = await open();
        expect(submit(wrapper).attributes('disabled')).toBeDefined();

        await wrapper.find('input[name="verdict"][value="benign"]').setValue(true);
        expect(submit(wrapper).attributes('disabled')).toBeDefined();

        await wrapper.find('form select').setValue('EV-001');
        expect(submit(wrapper).attributes('disabled')).toBeUndefined();
    });

    it('makes Add Verdict the one primary button', async () => {
        const wrapper = await open();
        const primaries = wrapper.findAll('.btn--primary');
        expect(primaries).toHaveLength(1);
        expect(primaries[0]?.text()).toBe('Add Verdict');
    });

    it('sends the 0 to 100 confidence from the shared control', async () => {
        const wrapper = await open();
        await wrapper.find('input[name="verdict"][value="malicious"]').setValue(true);
        await wrapper.find('form select').setValue('EV-002');
        await wrapper.find('input[type="number"]').setValue('64');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(post).toHaveBeenCalledWith(
            '/api/incidents/INC-0031/observations/IP-001/verdicts',
            expect.objectContaining({
                verdict: 'malicious',
                confidence: 64,
                citations: [expect.objectContaining({ evidence: 'EV-002', stance: 'supports' })],
            }),
        );
    });
});
