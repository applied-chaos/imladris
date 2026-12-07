import { describe, expect, it } from 'vitest';
import {
    addressesByHost,
    authorOptions,
    authorSummary,
    categoryText,
    clock,
    codeSummary,
    emptyFilter,
    exportFilter,
    filterQuery,
    filterTerms,
    fromInputTime,
    nameSummary,
    normaliseFilter,
    parseCodes,
    parseTags,
    presetRange,
    queryString,
    rangeErrors,
    rangeLabel,
    roleCodes,
    skewFor,
    skewText,
    timeError,
    toInputTime,
    withRoleCodes,
} from './query';

describe('filterQuery', () => {
    it('leaves empty parts out and renames the time range', () => {
        expect(filterQuery(emptyFilter())).toEqual({});
        const filter = {
            ...emptyFilter(),
            host: ['HO-001', 'HO-002'],
            time_from: '2026-11-27T00:00:00Z',
            kind: ['network' as const, 'file' as const],
            text: 'rclone',
            citations: 'without' as const,
        };
        expect(filterQuery(filter, ['time', 'event'])).toEqual({
            host: ['HO-001', 'HO-002'],
            from: '2026-11-27T00:00:00Z',
            kind: ['network', 'file'],
            text: 'rclone',
            citations: 'without',
            columns: ['time', 'event'],
        });
    });

    it('sends tag, category and highlighted only when set', () => {
        const filter = {
            ...emptyFilter(),
            tag: ['phish', 'c2'],
            category: 'detection',
            highlighted: true,
        };
        expect(filterQuery(filter)).toEqual({
            tag: ['phish', 'c2'],
            category: 'detection',
            highlighted: '1',
        });
        expect(filterQuery({ ...emptyFilter(), highlighted: false })).toEqual({});
    });

    it('parses tag names and defaults older saved filters', () => {
        expect(parseTags(' Phish, c2  phish ')).toEqual(['phish', 'c2']);
        const { tag, category, highlighted, ...old } = emptyFilter();
        expect(normaliseFilter(old)).toEqual(emptyFilter());
        expect(normaliseFilter({ ...old, tag: ['a'] }).tag).toEqual(['a']);
    });

    it('prints lists in the bracket form the server reads', () => {
        expect(queryString({ host: ['HO-001', 'HO-002'], text: 'a b' })).toBe(
            '?host%5B%5D=HO-001&host%5B%5D=HO-002&text=a+b',
        );
        expect(queryString({})).toBe('');
    });
});

describe('time helpers', () => {
    it('reads and writes UTC instants as typed', () => {
        expect(fromInputTime('2026-11-27T08:30')).toBe('2026-11-27T08:30:00Z');
        expect(fromInputTime('2026-11-27T08:30:05')).toBe('2026-11-27T08:30:05Z');
        expect(fromInputTime('')).toBeNull();
        expect(fromInputTime(' 2026-11-27 08:30 ')).toBe('2026-11-27T08:30:00Z');
        expect(fromInputTime('2026-11-27T08:30:05Z')).toBe('2026-11-27T08:30:05Z');
        expect(fromInputTime('yesterday')).toBe('yesterday');
        expect(toInputTime('2026-11-27T08:30:00Z')).toBe('2026-11-27T08:30:00Z');
        expect(toInputTime(null)).toBe('');
    });

    it('labels ranges, skew and recorded clock time', () => {
        expect(
            rangeLabel({
                ...emptyFilter(),
                time_from: '2026-11-27T00:00:00Z',
                time_to: '2026-11-30T00:00:00Z',
            }),
        ).toBe('2026-11-27 to 2026-11-30 UTC');
        expect(rangeLabel({ ...emptyFilter(), time_to: '2026-11-30T00:00:00Z' })).toBe(
            'Until 2026-11-30 UTC',
        );
        expect(skewText('+3m12s')).toBe('+3 m 12 s');
        expect(clock('2026-11-28T02:25:48Z')).toBe('02:25:48');
    });

    it('splits typed codes', () => {
        expect(parseCodes('ho-001, HO-002  ho-003')).toEqual(['HO-001', 'HO-002', 'HO-003']);
    });
});

describe('skewFor', () => {
    const skew = (code: string) => ({ code: 'CS-001', host: { code } }) as App.Data.SkewData;

    it("picks the Host's Clock Skew from the Incident list, or null without a 404 round trip", () => {
        expect(skewFor([skew('HO-001'), skew('HO-002')], 'HO-002')?.host.code).toBe('HO-002');
        expect(skewFor([skew('HO-001')], 'HO-009')).toBeNull();
    });
});

describe('time range input', () => {
    it('accepts empty, short and full UTC times', () => {
        expect(timeError('')).toBeNull();
        expect(timeError('2026-12-04 09:00')).toBeNull();
        expect(timeError('2026-12-04T09:00:00Z')).toBeNull();
    });

    it('rejects text and impossible dates', () => {
        expect(timeError('yesterday')).not.toBeNull();
        expect(timeError('2026-02-30T00:00:00Z')).toBe('That date or time does not exist.');
        expect(timeError('2026-12-04T25:00:00Z')).toBe('That date or time does not exist.');
    });

    it('rejects a range that runs backwards', () => {
        expect(rangeErrors('2026-12-05 00:00', '2026-12-04 00:00').to).not.toBeNull();
        expect(rangeErrors('2026-12-04 00:00', '2026-12-05 00:00')).toEqual({
            from: null,
            to: null,
        });
    });

    it('builds presets as ISO UTC', () => {
        const now = new Date('2026-12-06T10:00:00Z');
        expect(presetRange('last_24_hours', now, null)).toEqual({
            from: '2026-12-05T10:00:00Z',
            to: '2026-12-06T10:00:00Z',
        });
        expect(presetRange('last_7_days', now, null)?.from).toBe('2026-11-29T10:00:00Z');
        expect(presetRange('whole_incident', now, null)).toEqual({ from: '', to: '' });
        expect(presetRange('event_day', now, null)).toBeNull();
        expect(presetRange('event_day', now, '2026-12-04T09:15:00Z')).toEqual({
            from: '2026-12-04T00:00:00Z',
            to: '2026-12-04T23:59:59Z',
        });
    });
});

describe('Threat Actor, User Account, Observation and Author filters', () => {
    const filter = {
        ...emptyFilter(),
        threat_actor: 'TA-001',
        user_account: ['UA-001', 'UA-002'],
        observation: ['IP-001'],
        author: 'agent:enrich',
    };

    it('sends each as its own parameter', () => {
        expect(filterQuery(filter)).toEqual({
            threat_actor: 'TA-001',
            user_account: ['UA-001', 'UA-002'],
            observation: ['IP-001'],
            author: 'agent:enrich',
        });
    });

    it('prints the lists in bracket form and the scalars plain', () => {
        expect(queryString(filterQuery(filter))).toBe(
            '?user_account%5B%5D=UA-001&user_account%5B%5D=UA-002&observation%5B%5D=IP-001&threat_actor=TA-001&author=agent%3Aenrich',
        );
    });

    it('summarises codes with names when known', () => {
        const names = new Map([['UA-001', 'jdoe']]);
        expect(codeSummary([], names)).toBeNull();
        expect(codeSummary(['UA-001', 'UA-002'], names)).toBe('jdoe (UA-001), UA-002');
    });

    it('lists members then Agents once and summarises an Author by name', () => {
        const options = authorOptions(
            [{ username: 'ada', display_name: 'Ada Lovelace' }],
            ['agent:enrich', 'agent:enrich', 'ada'],
        );
        expect(options).toEqual([
            { value: 'ada', label: 'Ada Lovelace (ada)' },
            { value: 'agent:enrich', label: 'agent:enrich (Agent)' },
        ]);
        expect(authorSummary('', options)).toBeNull();
        expect(authorSummary('ada', options)).toBe('Ada Lovelace (ada)');
        expect(authorSummary('gone', options)).toBe('gone');
    });
});

describe('Host filter helpers', () => {
    it('sends include_host_ips only when switched off', () => {
        expect(filterQuery({ ...emptyFilter(), host: ['HO-001'] })).toEqual({ host: ['HO-001'] });
        expect(
            filterQuery({ ...emptyFilter(), host: ['HO-001'], include_host_ips: false }),
        ).toEqual({ host: ['HO-001'], include_host_ips: '0' });
    });

    it('summarises Hosts by name', () => {
        expect(nameSummary([], new Map())).toBeNull();
        expect(nameSummary(['HO-001', 'HO-009'], new Map([['HO-001', 'wks-fin-07']]))).toBe(
            'wks-fin-07, HO-009',
        );
    });

    it('collects live assigned-to addresses per Host', () => {
        const rel = (type: string, source: string, target: string, state: string) =>
            ({
                type,
                source: { code: 'x', name: source },
                target: { code: target, name: 'h' },
                review_state: state,
            }) as unknown as App.Data.RelationshipData;
        const map = addressesByHost([
            rel('assigned-to', '10.0.0.1', 'HO-001', 'accepted'),
            rel('assigned-to', '10.0.0.2', 'HO-001', 'proposed'),
            rel('assigned-to', '10.0.0.3', 'HO-001', 'rejected'),
            rel('uses', '10.0.0.4', 'HO-001', 'accepted'),
        ]);
        expect(map.get('HO-001')).toBe('10.0.0.1 10.0.0.2');
    });
});

describe('Actor, Basis, Source and Target filters', () => {
    it('reads and writes Source and Target as grammar terms, keeping the rest', () => {
        expect(roleCodes('confidence:>50 source:ip-001,HO-002 target:HO-003', 'source')).toEqual([
            'IP-001',
            'HO-002',
        ]);
        expect(roleCodes('confidence:>50', 'target')).toEqual([]);
        expect(withRoleCodes('confidence:>50 source:IP-001', 'source', ['HO-001'])).toBe(
            'confidence:>50 source:HO-001',
        );
        expect(withRoleCodes('source:IP-001 target:HO-001', 'source', [])).toBe('target:HO-001');
        expect(withRoleCodes('', 'target', ['HO-001', 'HO-002'])).toBe('target:HO-001,HO-002');
    });

    it('sends actor side, basis and facts and defaults them on older saved filters', () => {
        expect(
            filterQuery({
                ...emptyFilter(),
                actor_side: ['attacker'],
                basis: ['assumed'],
                facts: true,
            }),
        ).toEqual({ actor_side: ['attacker'], basis: ['assumed'], facts: '1' });
        const { actor_side, basis, facts, ...old } = emptyFilter();
        expect(normaliseFilter(old)).toEqual(emptyFilter());
    });

    it('prints a Category name in sentence case', () => {
        expect(categoryText('initial-access')).toBe('Initial access');
        expect(categoryText('command-and-control')).toBe('Command and control');
    });
});

describe('filterTerms', () => {
    it('lists nothing for the default filter, so the host IP default never shows', () => {
        expect(filterTerms(exportFilter({ include_host_ips: true }))).toEqual([]);
    });

    it('names each narrowing part with a user label', () => {
        const terms = filterTerms(
            exportFilter({
                kind: ['authentication'],
                review_state: ['accepted'],
                host: ['HO-001'],
                include_host_ips: false,
                citations: 'without',
                category: 'initial-access',
                highlighted: true,
                time_from: '2026-11-27T00:00:00Z',
                time_to: '2026-11-28T00:00:00Z',
            }),
        );
        expect(terms).toEqual([
            'When: 2026-11-27 to 2026-11-28 UTC',
            'Kind: Authentication',
            'Review State: Accepted',
            'Host: HO-001',
            "Not on the Host's IP Addresses",
            'Citations: Uncited',
            'Category: Initial access',
            'Highlighted only',
        ]);
        expect(terms.join(' ')).not.toMatch(/_/);
    });
});
