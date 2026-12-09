import type { Tone } from '@/components/ui/Badge.vue';
import { parseUtc } from '@/lib/format';

type Kind = App.Reports.ReportLimitationKind;

export const limitationLabels: Record<Kind, string> = {
    unreviewed: 'Unreviewed',
    disputed: 'Disputed',
    stale: 'Needs a fresh Review',
    single_source: 'Single source',
};

export const limitationTones: Record<Kind, Tone> = {
    unreviewed: 'proposed',
    disputed: 'warn',
    stale: 'warn',
    single_source: 'warn',
};

export function reportsHref(incident: string, asOf?: string): string {
    const base = `/incidents/${incident}/reports`;
    return asOf === undefined || asOf === '' ? base : `${base}?as_of=${encodeURIComponent(asOf)}`;
}

export function publishedHref(incident: string, report: string): string {
    return `/incidents/${incident}/reports/${report}`;
}

/** Typed UTC time (`2026-12-10 09:30`) to the instant the API takes; '' (now) for blank, null when unreadable. */
export function asOfValue(text: string): string | null {
    return text.trim() === '' ? '' : parseUtc(text);
}
