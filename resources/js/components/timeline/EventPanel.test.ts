import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import EventPanel from './EventPanel.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: { props: ['href'], template: '<a :href="href"><slot /></a>' },
}));

const event: App.Data.EventDetailData = {
    code: 'EVT-001',
    kind: 'authentication',
    actor_side: null,
    basis: null,
    confidence: null,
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
    sources: [],
    targets: [],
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
    const fetch = vi.fn().mockImplementation((url: string) =>
        Promise.resolve(
            new Response(JSON.stringify(String(url).includes('/history') ? history : []), {
                status: 200,
                headers: { 'content-type': 'application/json' },
            }),
        ),
    );
    vi.stubGlobal('fetch', fetch);
    return fetch;
}

const props = { incident: 'INC-0001', event, canWrite: true };
const button = (w: ReturnType<typeof mount>, text: string) =>
    w.findAll('button').find((b) => b.text() === text);
const patchBody = (fetch: ReturnType<typeof vi.fn>): unknown => {
    const call = fetch.mock.calls.find(
        (c) => (c[1] as RequestInit | undefined)?.method === 'PATCH',
    );
    return JSON.parse(String((call?.[1] as RequestInit | undefined)?.body));
};

afterEach(() => vi.restoreAllMocks());

describe('EventPanel', () => {
    it('leads with the title, actor, Category, basis and confidence', () => {
        stubFetch();
        const wrapper = mount(EventPanel, {
            props: {
                ...props,
                event: {
                    ...event,
                    actor_side: 'attacker',
                    category: 'initial-access',
                    basis: 'measured',
                    confidence: 95,
                },
            },
        });
        expect(wrapper.find('.p-head').text()).toBe('EVT-001 · Authentication');
        expect(wrapper.find('h2').text()).toBe('Logon to fs-fin-01');
        const lead = wrapper.find('.p-lead').text();
        expect(lead).toContain('Attacker');
        expect(lead).toContain('Initial access');
        expect(lead).toContain('· measured · confidence 95');
        expect(lead).not.toContain('Accepted');
    });

    it('shows the Event facts, links and its loaded history, Citations behind Show', async () => {
        const fetch = stubFetch();
        const wrapper = mount(EventPanel, { props });
        await flushPromises();
        expect(wrapper.attributes('role')).toBe('dialog');
        expect(wrapper.text()).toContain('2 Citations · Supports');
        expect(wrapper.text()).not.toContain('visible excerpt');
        await button(wrapper, 'Show')?.trigger('click');
        const text = wrapper.text();
        for (const part of [
            'Sat 28 Nov 2026 02:27:22 to 02:40:00, second',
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
        expect(
            fetch.mock.calls.some(
                (c) => c[0] === '/api/incidents/INC-0001/events/EVT-001/history?limit=20',
            ),
        ).toBe(true);
    });

    it('lists Source and Target apart from the other linked Observations', () => {
        stubFetch();
        const ip = { code: 'IP-001', kind: 'ip_address' as const, name: '203.0.113.77' };
        const ho = { code: 'HO-001', kind: 'host' as const, name: 'fs-fin-01' };
        const ua = { code: 'UA-001', kind: 'user_account' as const, name: 'svc' };
        const facts = mount(EventPanel, {
            props: {
                ...props,
                event: { ...event, sources: [ip], targets: [ho], observations: [ip, ho, ua] },
            },
        }).find('.facts');
        const value = (term: string): string => {
            const dts = facts.findAll('dt');
            const at = dts.findIndex((d) => d.text() === term);
            return facts.findAll('dd')[at]?.text() ?? '';
        };
        expect(value('Source')).toBe('IP-001 203.0.113.77');
        expect(value('Target')).toBe('HO-001 fs-fin-01');
        expect(value('Involved')).toBe('UA-001 svc');
        expect(facts.text()).not.toContain('Threat Actors:');
    });

    it('says a Citation is restricted without showing its content', async () => {
        stubFetch();
        const wrapper = mount(EventPanel, { props });
        await button(wrapper, 'Show')?.trigger('click');
        expect(wrapper.text()).toContain('EV-002');
        expect(wrapper.text()).toContain('Restricted Evidence');
    });

    it('offers edit and cite only to people who can write', async () => {
        stubFetch();
        const writer = mount(EventPanel, { props });
        const viewer = mount(EventPanel, { props: { ...props, canWrite: false } });
        const labels = (w: typeof writer): string[] => w.findAll('button').map((b) => b.text());
        expect(labels(writer)).toEqual(expect.arrayContaining(['Edit', 'Cite Evidence', 'Change']));
        expect(labels(viewer)).not.toContain('Edit');
        expect(labels(viewer)).not.toContain('Cite Evidence');
        expect(labels(viewer)).not.toContain('Change');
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

    it('always shows the TLP as a tile and says where it comes from', () => {
        stubFetch();
        const inherited = mount(EventPanel, { props });
        expect(inherited.find('.tlp-row [aria-label="TLP:AMBER"]').exists()).toBe(true);
        expect(inherited.find('.tlp-row').text()).toContain('Incident default');
        const own = mount(EventPanel, {
            props: { ...props, event: { ...event, tlp: 'RED', tlp_inherited: false } },
        });
        expect(own.find('.tlp-row').text()).toContain('Own marking');
    });

    it('closes on Escape and from the close button', async () => {
        stubFetch();
        const wrapper = mount(EventPanel, { props });
        await wrapper.trigger('keydown', { key: 'Escape' });
        await wrapper.find('button[aria-label="Close EVT-001"]').trigger('click');
        expect(wrapper.emitted('close')).toHaveLength(2);
    });

    it('saves only the changed fields with the version it read', async () => {
        const fetch = stubFetch();
        const wrapper = mount(EventPanel, { props });
        await flushPromises();
        await button(wrapper, 'Edit')?.trigger('click');
        await wrapper.find('textarea').setValue('Logon, corrected');
        await wrapper.find('form').trigger('submit');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        expect(
            fetch.mock.calls.find(
                (c) => (c[1] as RequestInit | undefined)?.method === 'PATCH',
            )?.[0],
        ).toBe('/api/incidents/INC-0001/events/EVT-001');
        expect(patchBody(fetch)).toEqual({ version: 3, description: 'Logon, corrected' });
    });

    it('edits actor side, basis and confidence, and clears confidence with an empty box', async () => {
        const fetch = stubFetch();
        const wrapper = mount(EventPanel, {
            props: { ...props, event: { ...event, confidence: 60 } },
        });
        await flushPromises();
        await button(wrapper, 'Edit')?.trigger('click');
        const selects = wrapper.findAll('form select');
        const byOption = (value: string) =>
            selects.find((s) => s.findAll('option').some((o) => o.attributes('value') === value));
        await byOption('responder')?.setValue('responder');
        await byOption('owner-stated')?.setValue('owner-stated');
        await wrapper.find('input[type="number"]').setValue('');
        await wrapper.find('form').trigger('submit');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        expect(patchBody(fetch)).toEqual({
            version: 3,
            actor_side: 'responder',
            basis: 'owner-stated',
            confidence: null,
        });
    });

    it('offers the times as recorded, without the Clock Skew, and sends them only when changed', async () => {
        const fetch = stubFetch();
        const wrapper = mount(EventPanel, { props });
        await button(wrapper, 'Edit')?.trigger('click');
        const times = wrapper.findAll('input.input--time');
        expect(times.map((t) => (t.element as HTMLInputElement).value)).toEqual([
            '2026-11-28T02:25:48Z',
            '2026-11-28T02:38:26Z',
        ]);
        await times[1]?.setValue('2026-11-28 02:50');
        await wrapper.find('form').trigger('submit');
        await vi.waitFor(() => expect(wrapper.emitted('changed')).toHaveLength(1));
        expect(patchBody(fetch)).toEqual({ version: 3, end_time: '2026-11-28T02:50:00Z' });
    });
});
