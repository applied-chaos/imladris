export type PatternType = App.Indicators.PatternType;
export type IndicatorType = App.Indicators.IndicatorType;
export type Tactic = App.Indicators.Tactic;
export type IndicatorRelation = App.Indicators.IndicatorRelation;
export type Validity = App.Indicators.Validity;

export const patternTypes: PatternType[] = ['stix', 'pcre', 'sigma', 'yara', 'snort', 'suricata'];

export const patternLabel: Record<PatternType, string> = {
    stix: 'STIX',
    pcre: 'PCRE',
    sigma: 'Sigma',
    yara: 'YARA',
    snort: 'Snort',
    suricata: 'Suricata',
};

export const patternHint: Record<PatternType, string> = {
    stix: 'A STIX 2.1 pattern, checked on save and stored in canonical form.',
    pcre: 'A regular expression, compiled on save.',
    sigma: 'A Sigma rule, stored as written.',
    yara: 'A YARA rule, stored as written.',
    snort: 'A Snort rule, stored as written.',
    suricata: 'A Suricata rule, stored as written.',
};

export const typeLabel: Record<IndicatorType, string> = {
    'anomalous-activity': 'Anomalous activity',
    anonymization: 'Anonymization',
    benign: 'Benign',
    compromised: 'Compromised',
    'malicious-activity': 'Malicious activity',
    attribution: 'Attribution',
    unknown: 'Unknown',
};

export const tacticLabel: Record<Tactic, string> = {
    reconnaissance: 'Reconnaissance',
    'resource-development': 'Resource development',
    'initial-access': 'Initial access',
    execution: 'Execution',
    persistence: 'Persistence',
    'privilege-escalation': 'Privilege escalation',
    'defense-evasion': 'Defense evasion',
    'credential-access': 'Credential access',
    discovery: 'Discovery',
    'lateral-movement': 'Lateral movement',
    collection: 'Collection',
    'command-and-control': 'Command and control',
    exfiltration: 'Exfiltration',
    impact: 'Impact',
};

export const relationLabel: Record<IndicatorRelation, string> = {
    'based-on': 'Based on',
    indicates: 'Indicates',
};

export const relationHint: Record<IndicatorRelation, string> = {
    'based-on': 'The Observations this rule was built from.',
    indicates:
        'A Threat Actor, or an Attack Pattern, Intrusion Set, Malware or Tool in Reference Data.',
};

/** What each relation may point at, mirroring `App\Indicators\IndicatorRelation`; the server still decides. */
export const linkKinds: Record<
    IndicatorRelation,
    { observation: string[] | null; reference: App.ReferenceData.RefKind[] }
> = {
    'based-on': { observation: null, reference: [] },
    indicates: {
        observation: ['threat_actor'],
        reference: ['attack_pattern', 'intrusion_set', 'malware', 'tool'],
    },
};

export interface LinkDraft {
    relation: IndicatorRelation;
    code: string;
    name: string;
}

export function linkKey(link: Pick<LinkDraft, 'relation' | 'code'>): string {
    return `${link.relation}:${link.code.toUpperCase()}`;
}

export function addLink(list: LinkDraft[], next: LinkDraft): LinkDraft[] {
    return list.some((l) => linkKey(l) === linkKey(next)) ? list : [...list, next];
}

export function fromLinkData(link: App.Data.IndicatorLinkData): LinkDraft {
    return { relation: link.relation, code: link.code, name: link.name };
}

/** Field errors for one picked link, from `links.N.code` / `links.N.relation` keys. */
export function linkErrors(errors: Record<string, string[]>): Map<number, string> {
    const out = new Map<number, string>();
    for (const [key, messages] of Object.entries(errors)) {
        const at = /^links\.(\d+)\./.exec(key)?.[1];
        const first = messages[0];
        if (at !== undefined && first !== undefined && !out.has(Number(at))) {
            out.set(Number(at), first);
        }
    }
    return out;
}

export interface IndicatorFilter {
    pattern_type: PatternType | '';
    valid: Validity | '';
    filter?: string;
}

/** The list URL for a filter; empty parts are left out so the default list stays at the bare path. */
export function listUrl(incident: string, f: IndicatorFilter): string {
    const query = new URLSearchParams();
    if (f.pattern_type !== '') {
        query.set('pattern_type', f.pattern_type);
    }
    if (f.valid !== '') {
        query.set('valid', f.valid);
    }
    if (f.filter !== undefined && f.filter !== '') {
        query.set('filter', f.filter);
    }
    const text = query.toString();
    return `/incidents/${incident}/indicators${text === '' ? '' : `?${text}`}`;
}

export function narrowPattern(value: string): PatternType | '' {
    return patternTypes.find((t) => t === value) ?? '';
}

export function narrowValidity(value: string): Validity | '' {
    return value === 'current' || value === 'expired' ? value : '';
}

/** One line of a rule for a table cell: the first non-empty line, cut with an ellipsis. */
export function patternExcerpt(pattern: string, max = 90): string {
    const line = pattern.split('\n').find((l) => l.trim() !== '') ?? '';
    const flat = line.trim();
    return flat.length > max ? `${flat.slice(0, max - 1)}…` : flat;
}

/** `YYYY-MM-DDTHH:mm` in the browser's zone, which is what datetime-local takes. */
export function localTime(iso: string | null): string {
    if (iso === null) {
        return '';
    }
    const at = new Date(iso);
    const pad = (n: number): string => String(n).padStart(2, '0');
    return `${at.getFullYear()}-${pad(at.getMonth() + 1)}-${pad(at.getDate())}T${pad(at.getHours())}:${pad(at.getMinutes())}`;
}

/** Which optional groups of the form start open: only those that already hold something or failed. */
export interface Disclosed {
    name: boolean;
    description: boolean;
    validity: boolean;
    classify: boolean;
    indicates: boolean;
    more: boolean;
}

export function disclosed(
    values: {
        name: string;
        description: string;
        validFrom: string;
        validUntil: string;
        types: string[];
        phases: string[];
        confidence: number | null;
        indicates: number;
    },
    errors: Record<string, string[]>,
): Disclosed {
    const failed = (...keys: string[]): boolean =>
        Object.keys(errors).some((e) => keys.some((k) => e === k || e.startsWith(`${k}.`)));
    return {
        name: values.name !== '' || failed('name'),
        description: values.description !== '' || failed('description'),
        validity:
            values.validFrom !== '' ||
            values.validUntil !== '' ||
            failed('valid_from', 'valid_until', 'pattern_version'),
        classify:
            values.types.length > 0 ||
            values.phases.length > 0 ||
            failed('indicator_types', 'kill_chain_phases'),
        indicates: values.indicates > 0 || failed('links'),
        more: values.confidence !== null || failed('confidence'),
    };
}
