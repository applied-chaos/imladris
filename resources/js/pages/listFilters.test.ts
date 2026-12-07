import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0001/actions',
    props: {
        auth: {
            user: {
                username: 'analyst',
                display_name: 'Analyst',
                is_admin: false,
                avatar_url: null,
            },
        },
        incident: {
            incident: {
                code: 'INC-0001',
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
const get = vi.fn();

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: defineComponent({ setup: () => () => null }),
    router: {
        get: (...args: unknown[]) => get(...args),
        visit: vi.fn(),
        reload: vi.fn(),
        on: () => () => undefined,
    },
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
    api: { get: async () => ({ list: 'actions', fields: [] }), post: vi.fn() },
}));

const { default: Actions } = await import('./Actions/Index.vue');
const { default: Observations } = await import('./Observations/Index.vue');

const actionPage = (filter: string): App.Data.ActionListPageData => ({
    list: { items: [], counts: { all: 3, planned: 1, in_progress: 1, done: 0, abandoned: 1 } },
    filter,
    filter_error: null,
    can_write: false,
    total: 0,
    offset: 0,
    limit: 50,
});

const observationList = (
    over: Partial<App.Data.ObservationListPageData> = {},
): App.Data.ObservationListPageData => ({
    rows: [],
    total: 0,
    offset: 0,
    limit: 50,
    q: '',
    filter: '',
    filter_error: null,
    kind: null,
    review_state: null,
    verdict: null,
    kind_counts: { host: 2, identity: 4 },
    live: 6,
    proposed: 0,
    first_proposed: null,
    merged: 0,
    show_merged: false,
    can_write: false,
    ...over,
});

describe('Actions list filter', () => {
    it('has one search box, the grammar, and sets status through it', async () => {
        get.mockClear();
        const w = mount(Actions, { props: { page: actionPage('owner:analyst') } });
        expect(w.findAll('input[type=search]')).toHaveLength(1);
        expect(w.findAll('.filter-chip.is-set').map((c) => c.text())).toEqual(['owner:analyst']);
        const done = w.findAll('.seg button').find((b) => b.text().startsWith('Done'));
        await done?.trigger('click');
        expect(get).toHaveBeenLastCalledWith(
            '/incidents/INC-0001/actions',
            { filter: 'owner:analyst status:done' },
            expect.anything(),
        );
    });
});

describe('Observations list filter', () => {
    it('has no field builder or Other line, and keeps Kind as the segments', () => {
        const w = mount(Observations, { props: { list: observationList() } });
        expect(w.find('[aria-label="Filter field"]').exists()).toBe(false);
        expect(w.text()).not.toContain('Add filter');
        expect(w.text()).not.toContain('Other:');
        expect(w.findAll('.seg button').map((b) => b.text())).toEqual([
            'All 6',
            'Host 2',
            'Identity 4',
        ]);
        expect(w.findAll('select')).toHaveLength(0);
    });

    it('folds the old review_state, verdict and q parameters into the grammar and drops them on apply', async () => {
        get.mockClear();
        const w = mount(Observations, {
            props: {
                list: observationList({
                    kind: 'host',
                    review_state: 'proposed',
                    verdict: 'malicious',
                    q: 'web',
                }),
            },
        });
        expect(w.findAll('.filter-chip.is-set').map((c) => c.text())).toEqual([
            'state:proposed',
            'verdict:malicious',
        ]);
        expect(w.get<HTMLInputElement>('input[type=search]').element.value).toBe('web');
        await w.get('form').trigger('submit');
        expect(get).toHaveBeenLastCalledWith(
            '/incidents/INC-0001/observations',
            { kind: 'host', filter: 'state:proposed verdict:malicious web' },
            expect.anything(),
        );
    });
});
