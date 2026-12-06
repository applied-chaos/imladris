import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import EventPanel from './EventPanel.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const event: App.Data.EventDetailData = {
    code: 'EVT-001',
    kind: 'authentication',
    title: 'Logon to fs-fin-01',
    description: 'Logon to fs-fin-01',
    description_html: '<p>Logon to fs-fin-01</p>',
    time: '2026-11-28T02:27:22Z',
    end_time: '2026-11-28T02:40:00Z',
    recorded_time: '2026-11-28T02:25:48Z',
    precision: 'second',
    original_timestamp: '28/11/2026 02:25:48',
    source_zone: 'UTC',
    skew: {
        code: 'CS-001',
        review_state: 'accepted',
        host: { code: 'HO-001', kind: 'host', name: 'fs-fin-01' },
        offset_seconds: 94,
        label: '+1m34s',
        note: '',
        evidence: ['EV-001'],
        recorded_by: 'lead',
        recorded_at: '2026-11-28T03:00:00Z',
        version: 1,
        tlp: 'AMBER',
        pap: 'AMBER',
        tlp_inherited: true,
        pap_inherited: true,
        tags: [],
    },
    other_skew_hosts: [],
    hosts: [{ code: 'HO-001', kind: 'host', name: 'fs-fin-01' }],
    user_accounts: [],
    observations: [{ code: 'HO-001', kind: 'host', name: 'fs-fin-01' }],
    threat_actors: [],
    attack_patterns: ['T1078'],
    attack_pattern_names: [{ attack_id: 'T1078', name: 'Valid Accounts' }],
    software: ['S0002'],
    author: 'analyst',
    author_kind: 'human',
    recorded_at: '2026-11-28T03:00:00Z',
    citation_count: 2,
    uncited: false,
    review_state: 'accepted',
    version: 3,
    tlp: 'AMBER',
    pap: 'GREEN',
    tlp_inherited: true,
    pap_inherited: true,
    citations: [
        {
            id: 'c1',
            evidence: 'EV-001',
            evidence_title: 'VPN log',
            sha256: 'a'.repeat(64),
            stance: 'supports',
            locator: 'row 9',
            excerpt: 'visible excerpt',
            cited_by: 'analyst',
            cited_at: '2026-11-28T03:00:00Z',
            restricted: false,
            version: 1,
        },
        {
            id: 'c2',
            evidence: 'EV-002',
            evidence_title: '',
            sha256: 'b'.repeat(64),
            stance: 'supports',
            locator: '',
            excerpt: '',
            cited_by: 'analyst',
            cited_at: '2026-11-28T03:00:00Z',
            restricted: true,
            version: 1,
        },
    ],
    cited_by: ['FD-001'],
    tags: [],
    category: null,
    category_retired: false,
};

const history: App.Data.ObservationHistoryData = {
    total: 1,
    next_cursor: null,
    entries: [
        {
            id: 5,
            occurred_at: '2026-11-28T03:00:00Z',
            author: 'analyst',
            subject: 'Event EVT-001',
            action: 'created',
            changes: [],
        },
    ],
};

function stubFetch(): ReturnType<typeof vi.fn> {
    const fetch = vi.fn().mockImplementation(() =>
        Promise.resolve(
            new Response(JSON.stringify(history), {
                status: 200,
                headers: { 'content-type': 'application/json' },
            }),
        ),
    );
    vi.stubGlobal('fetch', fetch);
    return fetch;
}

const props = { incident: 'INC-0001', event, canWrite: true };

afterEach(() => vi.restoreAllMocks());

describe('EventPanel', () => {
    it('shows the Event facts, links, Citations and its loaded history', async () => {
        const fetch = stubFetch();
        const wrapper = mount(EventPanel, { props });
        await flushPromises();
        const text = wrapper.text();
        expect(wrapper.attributes('role')).toBe('dialog');
        for (const part of [
            '02:27:22 to 02:40:00, second',
            'recorded 02:25:48',
            'skew +1 m 34 s, CS-001',
            'fs-fin-01',
            'T1078 Valid Accounts',
            'S0002',
            'visible excerpt',
            'FD-001',
            'Event EVT-001 created by',
        ]) {
            expect(text).toContain(part);
        }
        expect(fetch.mock.calls[0]?.[0]).toBe(
            '/api/incidents/INC-0001/events/EVT-001/history?limit=20',
        );
    });

    it('says a Citation is restricted without showing its content', async () => {
        stubFetch();
        const text = mount(EventPanel, { props }).text();
        expect(text).toContain('EV-002');
        expect(text).toContain('Restricted Evidence');
    });

    it('offers edit and cite only to people who can write', async () => {
        stubFetch();
        const writer = mount(EventPanel, { props });
        const viewer = mount(EventPanel, { props: { ...props, canWrite: false } });
        const labels = (w: typeof writer): string[] => w.findAll('button').map((b) => b.text());
        expect(labels(writer)).toEqual(expect.arrayContaining(['Edit', 'Cite Evidence']));
        expect(labels(viewer)).not.toContain('Edit');
        expect(labels(viewer)).not.toContain('Cite Evidence');
    });

    it('hides Edit and Cite Evidence on a closed Incident', () => {
        stubFetch();
        const labels = mount(EventPanel, { props: { ...props, closed: true } })
            .findAll('button')
            .map((b) => b.text());
        expect(labels).not.toContain('Edit');
        expect(labels).not.toContain('Cite Evidence');
    });

    it('has an accessible name and says why an uncited Event matters', () => {
        stubFetch();
        const wrapper = mount(EventPanel, {
            props: {
                ...props,
                event: { ...event, citations: [], citation_count: 0, uncited: true },
            },
        });
        expect(wrapper.attributes('aria-label')).toBe('EVT-001 details');
        expect(wrapper.text()).toContain('Uncited');
        expect(wrapper.text()).toContain('cannot support a Finding until Evidence is cited');
    });

    it('always shows the TLP, inherited or not', () => {
        stubFetch();
        expect(mount(EventPanel, { props }).text()).toContain('TLP:AMBER');
    });

    it('closes on Escape and from the close button', async () => {
        stubFetch();
        const wrapper = mount(EventPanel, { props });
        await wrapper.trigger('keydown', { key: 'Escape' });
        await wrapper.find('button[aria-label="Close EVT-001"]').trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(2);
    });

    it('saves a description edit with the version it read', async () => {
        const fetch = stubFetch();
        const wrapper = mount(EventPanel, { props });
        await flushPromises();
        await wrapper
            .findAll('button')
            .find((b) => b.text() === 'Edit')
            ?.trigger('click');
        await wrapper.find('textarea').setValue('Logon, corrected');
        await wrapper.find('form').trigger('submit');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        const patch = fetch.mock.calls.find(
            (call) => (call[1] as RequestInit | undefined)?.method === 'PATCH',
        );
        expect(patch?.[0]).toBe('/api/incidents/INC-0001/events/EVT-001');
        expect(JSON.parse(String((patch?.[1] as RequestInit | undefined)?.body))).toEqual({
            version: 3,
            description: 'Logon, corrected',
        });
    });
});
