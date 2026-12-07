import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0031/timeline/export?host[]=HO-001&kind[]=authentication&columns[]=time&columns[]=event',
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
    api: { get: vi.fn(), post: vi.fn() },
}));

const { default: Timeline } = await import('./Timeline.vue');

function render(filters: Record<string, unknown>) {
    return mount(Timeline, {
        props: { timeline: { default_ceiling: 'AMBER', exports: [], filters } },
    });
}

describe('Timeline export page', () => {
    it('names the current filter in user words and hides defaults', () => {
        const text = render({
            host: ['HO-001'],
            kind: ['authentication'],
            include_host_ips: true,
        }).text();
        expect(text).toContain('Host: HO-001');
        expect(text).toContain('Kind: Authentication');
        expect(text).not.toContain('include host ips');
        expect(text).not.toMatch(/IP Addresses/);
    });

    it('says every Event is exported when only defaults are set', () => {
        expect(render({ include_host_ips: true }).text()).toContain(
            'No filter: every Event is exported.',
        );
    });

    it('links Change filter back to the Timeline with the same filter and columns', () => {
        const link = render({ host: ['HO-001'], kind: ['authentication'], include_host_ips: true })
            .findAll('a')
            .find((a) => a.text() === 'Change filter');
        const href = new URL(link?.attributes('href') ?? '', 'http://x');
        expect(href.pathname).toBe('/incidents/INC-0031/timeline');
        expect(href.searchParams.getAll('host[]')).toEqual(['HO-001']);
        expect(href.searchParams.getAll('kind[]')).toEqual(['authentication']);
        expect(href.searchParams.getAll('columns[]')).toEqual(['time', 'event']);
        expect(href.searchParams.has('include_host_ips')).toBe(false);
    });
});
