import type { Tone } from '@/components/ui/Badge.vue';
import type { IconId } from '@/components/ui/icons';
import { valueIcons, valueLabels, valueTones } from '@/lib/estate';

type Kind = App.Vulnerabilities.VulnerabilityKind;
type Severity = App.Vulnerabilities.CvssSeverity;
type Dimension = App.Vulnerabilities.VulnerabilityDimension;

export const kindLabels: Record<Kind, string> = { cve: 'CVE', cwe: 'CWE', local: 'Local' };
export const kinds = Object.keys(kindLabels) as Kind[];

export const severityLabels: Record<Severity, string> = {
    none: 'None',
    low: 'Low',
    medium: 'Medium',
    high: 'High',
    critical: 'Critical',
};

export const severityTones: Record<Severity, Tone> = {
    none: 'plain',
    low: 'info',
    medium: 'warn',
    high: 'bad',
    critical: 'bad',
};

export const dimensionLabels: Record<Dimension, string> = {
    exposure: 'Exposure',
    exploitation: 'Exploitation',
    remediation: 'Remediation',
};

export const dimensions = Object.keys(dimensionLabels) as Dimension[];

/** "9.8 Critical", or null for a vulnerability with no CVSS vector. */
export function scoreText(score: number | null, severity: Severity | null): string | null {
    if (score === null || severity === null) {
        return null;
    }
    return `${score.toFixed(1)} ${severityLabels[severity]}`;
}

/** The query string parameters for the catalogue filters, leaving out what is not set. */
export function catalogueQuery(
    filters: { kind: string; q: string },
    cursor?: string,
): Record<string, string> {
    const params: Record<string, string> = {};
    if (filters.kind !== '') {
        params.kind = filters.kind;
    }
    if (filters.q.trim() !== '') {
        params.q = filters.q.trim();
    }
    if (cursor !== undefined) {
        params.cursor = cursor;
    }
    return params;
}

export interface StateChip {
    dimension: Dimension;
    label: string;
    tone: Tone;
    icon: IconId | undefined;
    pending: number;
    conflicts: number;
}

/** One chip per dimension: its current value (unknown when nothing is accepted) and how many proposals wait for review. */
export function stateChips(states: App.Data.VulnerabilityStateData[]): StateChip[] {
    return states.map((state) => ({
        dimension: state.dimension,
        label: valueLabels[state.value],
        tone: valueTones[state.value],
        icon: valueIcons[state.value],
        pending: state.pending.length,
        conflicts: state.conflicts.length,
    }));
}

/** The Estate column's summary, e.g. "3 instances, 2 exposed, 1 exploited". Empty for an Entity with none. */
export function estateSummary(v: App.Data.EstateVulnerabilityData): string[] {
    if (v.instances === 0) {
        return [];
    }
    const lines = [`${v.instances} ${v.instances === 1 ? 'instance' : 'instances'}`];
    const parts: [number, string][] = [
        [v.exposed, 'exposed'],
        [v.exploitation_confirmed, 'exploitation confirmed'],
        [v.exploitation_suspected, 'exploitation suspected'],
        [v.remediated, 'remediated'],
        [v.verified, 'remediation verified'],
        [v.pending, 'with a proposal to review'],
    ];
    for (const [count, text] of parts) {
        if (count > 0) {
            lines.push(`${count} ${text}`);
        }
    }
    return lines;
}

const impact = { H: 'High', L: 'Low', N: 'None' };
const impactMetrics = (names: Record<string, string>) =>
    Object.fromEntries(
        Object.entries(names).map(([code, label]) => [code, { label, values: impact }]),
    );

/** CVSS 3.x and 4.0 base metrics; codes shared by both versions mean the same thing. */
const cvssMetrics: Record<string, { label: string; values: Record<string, string> }> = {
    AV: {
        label: 'Attack vector',
        values: { N: 'Network', A: 'Adjacent', L: 'Local', P: 'Physical' },
    },
    AC: { label: 'Attack complexity', values: { L: 'Low', H: 'High' } },
    AT: { label: 'Attack requirements', values: { N: 'None', P: 'Present' } },
    PR: { label: 'Privileges required', values: { N: 'None', L: 'Low', H: 'High' } },
    UI: {
        label: 'User interaction',
        values: { N: 'None', R: 'Required', P: 'Passive', A: 'Active' },
    },
    S: { label: 'Scope', values: { U: 'Unchanged', C: 'Changed' } },
    ...impactMetrics({ C: 'Confidentiality', I: 'Integrity', A: 'Availability' }),
    ...impactMetrics({
        VC: 'Vulnerable system confidentiality',
        VI: 'Vulnerable system integrity',
        VA: 'Vulnerable system availability',
        SC: 'Subsequent system confidentiality',
        SI: 'Subsequent system integrity',
        SA: 'Subsequent system availability',
    }),
};

export function cvssMetric(metric: string, value: string): { label: string; value: string } {
    const known = cvssMetrics[metric];
    return { label: known?.label ?? metric, value: known?.values[value] ?? value };
}
