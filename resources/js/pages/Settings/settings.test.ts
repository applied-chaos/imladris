import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import Agents from '../Incidents/Agents.vue';
import Status from '../Lifecycle/Status.vue';
import IncidentTags from '../Tags/Incident.vue';
import Categories from './Categories.vue';

const { page, reload } = vi.hoisted(() => {
    const incident: App.Data.IncidentData = {
        code: 'INC-0002',
        title: 'File server',
        summary: '',
        summary_html: '',
        status: 'open',
        your_role: 'lead',
        default_tlp: 'AMBER',
        default_pap: 'AMBER',
        version: 3,
        created_at: '2026-11-01T00:00:00Z',
        last_activity_at: '2026-11-02T00:00:00Z',
        counts: { members: 2 },
        retention: null,
    };
    const page = {
        url: '/incidents/INC-0002/settings',
        props: { auth: { user: null }, incident: { incident, counts: {} } },
    };
    return { incident, page, reload: vi.fn() };
});

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    router: { on: () => () => undefined, reload },
    Head: defineComponent({ setup: () => () => null }),
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { attrs, slots }) =>
            () =>
                h('a', { ...attrs, href: props.href }, slots.default?.()),
    }),
}));

const stubs = { LiveBanner: true, ConflictDialog: true, Teleport: true };

afterEach(() => {
    vi.restoreAllMocks();
    reload.mockClear();
    document.body.innerHTML = '';
});

describe('Agents tab', () => {
    it('asks for an Agent name and shows what it becomes', async () => {
        const members: App.Data.MembersPageData = {
            members: [],
            tokens: [],
            can_manage: true,
            can_tokens: true,
            can_mint_tokens: true,
        };
        const wrapper = mount(Agents, { props: { members }, global: { stubs } });
        const input = wrapper.get('form[aria-label="Create Agent token"] input[type="text"]');
        expect(input.attributes('placeholder')).toBe('Agent name, e.g. enrichment');
        await input.setValue('triage');
        expect(wrapper.get('form[aria-label="Create Agent token"]').text()).toContain(
            'Shown as agent:triage',
        );
    });
});

describe('Categories admin', () => {
    const cat = (id: string, name: string, retired = false): App.Data.CategoryData => ({
        id,
        subject: 'event',
        kind: null,
        name,
        retired,
        version: 1,
    });
    const settings = { categories: [cat('c1', 'initial-access'), cat('c2', 'exfiltration', true)] };
    const reply = () =>
        new Response(JSON.stringify({}), {
            status: 200,
            headers: { 'Content-Type': 'application/json' },
        });

    it('shows the display name with its key, and the status as a badge', () => {
        const wrapper = mount(Categories, { props: { settings }, global: { stubs } });
        const cells = wrapper.findAll('tbody tr')[0]?.findAll('td') ?? [];
        expect(cells[0]?.text()).toContain('Initial access');
        expect(cells[0]?.find('.mono').text()).toBe('initial-access');
        expect(cells[1]?.find('.badge use').exists()).toBe(true);
        expect(cells[1]?.text()).toBe('Active');
    });

    it('offers Add before the lists', () => {
        const wrapper = mount(Categories, { props: { settings }, global: { stubs } });
        const html = wrapper.html();
        expect(html.indexOf('Add Category')).toBeLessThan(html.indexOf('<table'));
    });

    it('asks before retiring and only then saves', async () => {
        const fetch = vi
            .spyOn(globalThis, 'fetch')
            .mockImplementation(() => Promise.resolve(reply()));
        const wrapper = mount(Categories, { props: { settings }, global: { stubs } });
        await wrapper.findAll('tbody tr')[0]?.get('button').trigger('click');
        expect(fetch).not.toHaveBeenCalled();
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Initial access');
        await dialog
            .findAll('button')
            .find((b) => b.text() === 'Retire Category')
            ?.trigger('click');
        await flushPromises();
        expect(fetch).toHaveBeenCalledOnce();
        expect(String(fetch.mock.calls[0]?.[0])).toContain('/api/settings/categories/c1');
    });
});

describe('Status tab', () => {
    it('shows the current status as information, not as a disabled choice', () => {
        const status: App.Data.StatusPageData = {
            history: [],
            can_change: true,
            default_years: 2,
            allowed_years: [1, 2],
            open_actions: [],
        };
        const wrapper = mount(Status, { props: { status }, global: { stubs } });
        const list = wrapper.get('.status-list');
        expect(list.find('.is-disabled').exists()).toBe(false);
        expect(list.find('input[value="open"]').exists()).toBe(false);
        expect(list.get('.status-current').text()).toContain('Open');
        expect(list.get('.status-current').text()).toContain('Current status');
        expect(list.findAll('input[type="radio"]')).toHaveLength(4);
    });
});

describe('Incident Tags tab', () => {
    it('labels the edit and delete buttons', () => {
        const tag: App.Data.ManagedTagData = {
            name: 'phishing',
            color: null,
            scope: 'incident',
            exportable: false,
            version: 1,
            uses: 3,
        };
        const wrapper = mount(IncidentTags, {
            props: { page: { tags: [tag], can_manage: true } },
            global: { stubs: { ...stubs, TagEditDialog: true } },
        });
        const labels = wrapper.findAll('tbody button').map((b) => b.text());
        expect(labels).toEqual(['Edit phishing', 'Delete phishing']);
        expect(wrapper.find('tbody button.btn--icon').exists()).toBe(false);
    });
});
