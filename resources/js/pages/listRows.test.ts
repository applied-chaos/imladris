import { flushPromises, mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const page = {
    url: '/incidents/INC-0001/observations',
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

vi.mock('@inertiajs/vue3', () => ({
    usePage: () => page,
    Head: defineComponent({ setup: () => () => null }),
    router: { get: vi.fn(), visit: vi.fn(), reload: vi.fn(), on: () => () => undefined },
    Link: defineComponent({
        props: { href: { type: String, default: '' } },
        setup:
            (props, { slots }) =>
            () =>
                h('a', { href: props.href }, slots.default?.()),
    }),
}));

const nvd: App.Data.NvdStatusData = {
    cve_count: 1200,
    feeds: Array.from({ length: 25 }, (_, i) => ({
        name: `nvdcve-2.0-${2002 + i}`,
        sha256: 'a'.repeat(64),
        last_modified: null,
        cve_count: 10,
        fetched_at: '2026-12-01T00:00:00Z',
    })),
    last_run: {
        id: 'r1',
        status: 'succeeded',
        started_at: '2026-12-01T00:00:00Z',
        finished_at: null,
        message: null,
    },
    items_created: 3,
    items_updated: 4,
};
const references: App.Data.ReferenceListData = {
    can_edit: false,
    can_propose: false,
    items: [
        {
            code: 'REF-TA-01',
            kind: 'threat_actor',
            name: 'Example Actor',
            external_id: null,
            description: '',
            description_html: '',
            attributes: {},
            version: 1,
            updated_at: '2026-12-01T00:00:00Z',
            attack_patterns: 0,
        },
    ],
    total: 1,
    counts: {
        threat_actor: 1,
        intrusion_set: 0,
        attack_pattern: 0,
        vulnerability: 0,
        malware: 0,
        tool: 0,
    },
    last_sync: {
        source: 'https://example.test/kev.json',
        at: '2026-12-01T00:00:00Z',
        counts: { vulnerability: 5 },
    },
};

vi.mock('@/lib/api', () => ({
    ApiError: class extends Error {},
    api: {
        get: async (url: string) => {
            if (url.startsWith('/api/reference-data/nvd/status')) return nvd;
            if (url.startsWith('/api/reference-data/proposals')) return [];
            if (url.startsWith('/api/reference-data')) return references;
            return { list: 'observations', fields: [] };
        },
        post: vi.fn(),
    },
}));

const { default: Observations } = await import('./Observations/Index.vue');
const { default: Records } = await import('./Records/Index.vue');
const { default: Evidence } = await import('./Evidence/Index.vue');
const { default: ReferenceData } = await import('./ReferenceData/Index.vue');

const grey: App.Data.TagData = { name: 'triage', color: null, scope: 'incident' };
const teal: App.Data.TagData = { name: 'c2', color: 'teal', scope: 'incident' };

function observation(
    code: string,
    over: Partial<App.Data.ObservationData> = {},
): App.Data.ObservationRowData {
    return {
        observation: {
            code,
            kind: 'host',
            name: 'app-01',
            attributes: {},
            created_by: 'agent:enricher',
            author_kind: 'agent',
            review_state: 'accepted',
            created_at: '2026-12-01T00:00:00Z',
            updated_at: '2026-12-01T00:00:00Z',
            relationships: 0,
            merged_into: null,
            version: 1,
            tlp: 'AMBER',
            pap: 'AMBER',
            tlp_inherited: true,
            pap_inherited: true,
            tags: [grey, teal],
            category: null,
            category_retired: false,
            ...over,
        },
        verdict: null,
        events: 0,
        tlp_inherited: over.tlp_inherited ?? true,
        pap_inherited: over.pap_inherited ?? true,
    };
}

const observationList = (
    rows: App.Data.ObservationRowData[],
): App.Data.ObservationListPageData => ({
    rows,
    total: rows.length,
    offset: 0,
    limit: 50,
    q: '',
    filter: '',
    filter_error: null,
    kind: null,
    review_state: null,
    verdict: null,
    kind_counts: { host: rows.length },
    live: rows.length,
    proposed: 0,
    first_proposed: null,
    merged: 0,
    show_merged: false,
    can_write: false,
});

const headers = (w: ReturnType<typeof mount>): string[] =>
    w.findAll('thead th').map((th) => th.text());

describe('Observations list rows', () => {
    it('keeps each row on one line with the Author as a column and coloured Tags only', () => {
        const w = mount(Observations, {
            props: { list: observationList([observation('HO-001')]) },
        });
        const row = w.get('tbody tr');
        expect(row.findAll('.sub')).toHaveLength(0);
        expect(row.text()).not.toContain('Recorded by');
        expect(headers(w)).toContain('Author');
        expect(row.text()).toContain('agent:enricher');
        expect(row.findAll('.tag-chip').map((c) => c.text())).toEqual(['c2']);
    });

    it('shows the Markings column only when some row on the page has its own marking', () => {
        const inherited = mount(Observations, {
            props: { list: observationList([observation('HO-001')]) },
        });
        expect(headers(inherited)).not.toContain('Markings');

        const own = mount(Observations, {
            props: {
                list: observationList([
                    observation('HO-001'),
                    observation('HO-002', { tlp: 'RED', tlp_inherited: false }),
                ]),
            },
        });
        expect(headers(own)).toContain('Markings');
        expect(own.findAll('tbody tr')[1]?.text()).toContain('TLP:RED');
    });
});

describe('Records list rows', () => {
    it('shows the title it is given, coloured Tags only and no side stripe', () => {
        const rows: App.Data.RecordRowData[] = [
            {
                type: 'event',
                code: 'EVT-001',
                title: 'Beacon from app-01',
                review_state: 'accepted',
                tlp: 'AMBER',
                pap: 'AMBER',
                tags: [grey, teal],
                path: '/incidents/INC-0001/timeline?event=EVT-001',
            },
        ];
        const w = mount(Records, {
            props: {
                list: { rows, total: 1, offset: 0, limit: 50, filter: '', filter_error: null },
            },
        });
        const row = w.get('tbody tr');
        expect(row.text()).toContain('Beacon from app-01');
        expect(row.classes()).not.toContain('has-highlight');
        expect(row.findAll('.tag-chip').map((c) => c.text())).toEqual(['c2']);
    });
});

function evidence(code: string, over: Partial<App.Data.EvidenceData> = {}): App.Data.EvidenceData {
    return {
        code,
        title: 'Proxy log extract',
        type: 'log_extract',
        description: '',
        description_html: '',
        filename: 'proxy.log',
        sha256: 'b'.repeat(64),
        size_bytes: 2048,
        status: 'registered',
        source_system: '',
        collection_method: '',
        collected_at: '2026-12-01T00:00:00Z',
        collected_by: 'analyst',
        saved_at: '2026-12-01T00:00:00Z',
        supersedes: null,
        superseded_by: [],
        custody_entries: 1,
        version: 1,
        view: 'full',
        redacted_from: null,
        redacted_copies: [],
        restricted: false,
        named_members: [],
        tlp: 'AMBER',
        pap: 'AMBER',
        tlp_inherited: true,
        pap_inherited: true,
        tags: [],
        highlight: null,
        ...over,
    } as App.Data.EvidenceData;
}

const evidencePage = (
    items: App.Data.EvidenceListPageData['items'],
): App.Data.EvidenceListPageData => ({
    items,
    can_add: false,
    total: items.length,
    offset: 0,
    limit: 50,
    counts: { registered: items.length, pending: 0, failed: 0, restricted: 1 },
    filter: '',
    filter_error: null,
});

describe('Evidence list rows', () => {
    it('marks Restricted items with the Restricted badge, not plain text, and keeps Status to the status', () => {
        const w = mount(Evidence, {
            props: {
                page: evidencePage([
                    evidence('EV-002', { restricted: true }),
                    {
                        view: 'restricted',
                        code: 'EV-001',
                        sha256: 'c'.repeat(64),
                        leads: [],
                        named_members: [],
                    },
                ]),
            },
        });
        const rows = w.findAll('tbody tr');
        expect(w.find('tbody').text()).not.toContain('Named members only');
        for (const row of rows) {
            const badge = row.findAll('.badge').find((b) => b.text() === 'Restricted');
            expect(badge?.classes().join(' ')).toContain('info');
        }
        const status = headers(w).indexOf('Status');
        expect(rows[0]?.findAll('td')[status]?.text()).toBe('Registered');
    });

    it('hides the Markings column unless an item has its own marking', () => {
        expect(
            headers(mount(Evidence, { props: { page: evidencePage([evidence('EV-001')]) } })),
        ).not.toContain('Markings');
        expect(
            headers(
                mount(Evidence, {
                    props: {
                        page: evidencePage([
                            evidence('EV-001', { pap: 'RED', pap_inherited: false }),
                        ]),
                    },
                }),
            ),
        ).toContain('Markings');
    });
});

describe('Reference Data sources', () => {
    it('puts sync and NVD state on one line, the feed table and source URL behind Details, and the items table first', async () => {
        const w = mount(ReferenceData, {
            props: { can_edit: false, can_propose: false },
            attachTo: document.body,
        });
        await flushPromises();
        const status = w.get('[aria-label="Reference Data sources"]');
        expect(status.text()).toContain('Last sync');
        expect(status.text()).toContain('1200 CVEs');
        const details = status.get('details');
        expect(details.attributes('open')).toBeUndefined();
        expect(details.find('table').exists()).toBe(true);
        expect(details.text()).toContain('https://example.test/kev.json');
        expect(w.findAll('table')[0]?.text()).toContain('REF-TA-01');
        w.unmount();
    });
});
