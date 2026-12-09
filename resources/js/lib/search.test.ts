import { describe, expect, it } from 'vitest';
import { hitHref, hitTitle, searchForm, searchQuery, timeText, withheldText } from './search';

function hit(
    kind: App.Search.SearchKind,
    over: Partial<App.Data.SearchHitData> = {},
): App.Data.SearchHitData {
    return {
        kind,
        id: 'x',
        reference: 'REF-1',
        incident_reference: 'INC-2',
        title: 'Title',
        content_withheld: false,
        matched: 'text',
        type: null,
        type_label: null,
        time: null,
        confidence: null,
        disposition: null,
        review_status: null,
        status: null,
        retracted: false,
        ...over,
    };
}

const empty: App.Data.SearchQueryData = {
    q: '',
    namespace: '',
    identifier: '',
    at: '',
    incident: '',
    entity: '',
    kind: null,
    type: '',
    from: '',
    to: '',
    confidence: null,
    disposition: null,
    review_status: null,
};

describe('hitHref', () => {
    it('opens each kind on its page', () => {
        expect(hitHref(hit('incident', { reference: 'INC-2' }))).toBe('/incidents/INC-2');
        expect(hitHref(hit('entity', { reference: 'ENT-3', incident_reference: null }))).toBe(
            '/entities/ENT-3',
        );
        expect(hitHref(hit('evidence', { reference: 'EVD-4' }))).toBe(
            '/incidents/INC-2/evidence/EVD-4',
        );
        expect(hitHref(hit('assertion', { reference: 'AST-5' }))).toBe(
            '/incidents/INC-2/assertions/AST-5',
        );
        expect(hitHref(hit('investigation', { reference: 'INV-6' }))).toBe(
            '/incidents/INC-2/investigations/INV-6',
        );
        expect(
            hitHref(hit('vulnerability', { reference: 'VUL-7', incident_reference: null })),
        ).toBe('/vulnerabilities/VUL-7');
        expect(hitHref(hit('action'))).toBe('/incidents/INC-2');
        expect(hitHref(hit('observation'))).toBe('/incidents/INC-2/timeline');
    });
});

describe('hitTitle', () => {
    it('never shows withheld content', () => {
        expect(hitTitle(hit('observation', { title: null, content_withheld: true }))).toBe(
            withheldText,
        );
        expect(hitTitle(hit('observation'))).toBe('Title');
        expect(hitTitle(hit('observation', { title: null }))).toBe('REF-1');
    });
});

describe('timeText', () => {
    it('shows an instant, an interval or nothing', () => {
        expect(timeText(null)).toBeNull();
        const base = {
            stored_earliest: null,
            stored_latest: null,
            source_timestamp: null,
            skew: null,
        };
        expect(
            timeText({ ...base, earliest: '2026-10-14T02:14:00Z', latest: '2026-10-14T02:14:00Z' }),
        ).toBe('2026-10-14 02:14');
        expect(
            timeText({ ...base, earliest: '2026-10-14T02:00:00Z', latest: '2026-10-14T03:00:00Z' }),
        ).toBe('2026-10-14 02:00 to 2026-10-14 03:00');
        expect(timeText({ ...base, earliest: null, latest: null })).toBeNull();
    });
});

describe('searchQuery', () => {
    it('keeps only filled fields and the cursor', () => {
        expect(searchQuery({ ...searchForm(empty), q: ' zebra ', kind: 'assertion' }, 'abc')).toEqual({
            q: 'zebra',
            kind: 'assertion',
            cursor: 'abc',
        });
    });

    it('drops namespace and time without an identifier', () => {
        expect(searchQuery({ ...searchForm(empty), q: 'a', namespace: 'ip', at: '2026-01-01' })).toEqual({
            q: 'a',
        });
        expect(
            searchQuery({ ...searchForm(empty), namespace: 'ip', identifier: '10.0.0.1', at: '2026-01-01' }),
        ).toEqual({ namespace: 'ip', identifier: '10.0.0.1', at: '2026-01-01' });
    });
});

describe('searchForm', () => {
    it('turns unset enum filters into empty text', () => {
        const form = searchForm({ ...empty, q: 'x', kind: null, confidence: 'high', disposition: null, review_status: null });
        expect(form.kind).toBe('');
        expect(form.confidence).toBe('high');
        expect(form.q).toBe('x');
    });
});
