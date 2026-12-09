import type { Tone } from '@/components/ui/Badge.vue';
import { formatUtc } from '@/lib/format';

type Item = App.Data.TimelineItemData;
type Track = App.Timeline.Track;
type Kind = App.Timeline.ItemKind;

export const trackOrder: Track[] = [
    'attacker',
    'exfiltration',
    'defender',
    'remediation',
    'investigation',
];

export const trackLabels: Record<Track, string> = {
    attacker: 'Attacker',
    exfiltration: 'Exfiltration',
    defender: 'Defender',
    remediation: 'Remediation',
    investigation: 'Investigation',
};

export const trackHints: Record<Track, string> = {
    attacker: 'What the attacker did, as recorded',
    exfiltration: 'Data leaving the estate',
    defender: 'Containment and other response',
    remediation: 'Clean-up and recovery',
    investigation: 'Analysis, Assertions and queries',
};

export const kinds: Kind[] = ['observation', 'assertion', 'action'];

export const kindLabels: Record<Kind, string> = {
    observation: 'Observation',
    assertion: 'Assertion',
    action: 'Action',
};

export const kindTones: Record<Kind, Tone> = {
    observation: 'plain',
    assertion: 'info',
    action: 'accent',
};

/** When an item happened as the page prints it: one instant, or the range, with `…` for a bound nobody knows. */
export function timeText(time: App.Data.TimelineTimeData): string {
    const { earliest, latest } = time;
    if (earliest === null && latest === null) {
        return time.source_timestamp ?? 'Time unknown';
    }
    if (earliest === latest && earliest !== null) {
        return formatUtc(earliest);
    }
    return `${earliest === null ? '…' : formatUtc(earliest)} to ${latest === null ? '…' : formatUtc(latest)}`;
}

/** What a Clock-skew Correction did to an Observation's time, for a marker's title; null when the time is as stored. */
export function skewNote(time: App.Data.TimelineTimeData): string | null {
    const { skew } = time;
    if (skew === null) {
        return null;
    }
    const seconds = skew.offset_seconds;
    const size =
        Math.abs(seconds) % 60 === 0 ? `${Math.abs(seconds) / 60} min` : `${Math.abs(seconds)} s`;
    const stored = time.stored_earliest ?? time.stored_latest;
    return `Clock-skew corrected by ${seconds < 0 ? '-' : '+'}${size} (${skew.rationale})${stored === null ? '' : `; recorded as ${formatUtc(stored)}`}`;
}

/** The Evidence page for a place an item rests on, opened on the cited range. */
export function evidenceHref(incident: string, evidence: App.Data.TimelineEvidenceData): string {
    return `/incidents/${incident}/evidence/${evidence.evidence_reference}?range=${encodeURIComponent(evidence.reference)}`;
}

/** Where an item sits on the page: `#item-OBS-1`. */
export function itemAnchor(reference: string): string {
    return `item-${reference}`;
}

/** The Assertion page for an Assertion; Observations and Actions have no page of their own. */
export function itemHref(incident: string, item: Item): string | null {
    return item.kind === 'assertion' ? `/incidents/${incident}/assertions/${item.reference}` : null;
}

const instant = (text: string | null): number | null => (text === null ? null : Date.parse(text));

export interface Domain {
    min: number;
    max: number;
}

/** The span of time the placed items cover, widened to a non-empty span; null with nothing placed. */
export function domainOf(items: Item[]): Domain | null {
    const times = items
        .flatMap((i) => [instant(i.time.earliest), instant(i.time.latest)])
        .filter((t): t is number => t !== null);
    if (times.length === 0) {
        return null;
    }
    const min = Math.min(...times);
    const max = Math.max(...times);
    return max === min ? { min: min - 30 * 60_000, max: max + 30 * 60_000 } : { min, max };
}

export interface Mark {
    item: Item;
    /** Left edge and width as a percentage of the track. A width of 0 is an instant. */
    left: number;
    width: number;
    /** Which bound is unknown: the bar then runs off that end instead of ending at a made-up time. */
    open: 'start' | 'end' | null;
    row: number;
}

/** Percent of the track kept clear after a mark when packing marks into rows, so neighbours never touch. */
const GAP = 1.5;

/** Percent an open interval's arrow stub takes beside its known bound. */
const STUB = 2;

/** Positions one track's items along `domain`, packing overlapping marks into rows (items are in time order). */
export function layoutTrack(items: Item[], domain: Domain): { marks: Mark[]; rows: number } {
    const span = domain.max - domain.min;
    const percent = (t: number): number => ((t - domain.min) / span) * 100;
    const ends: number[] = [];
    const marks: Mark[] = [];
    for (const item of items) {
        const start = instant(item.time.earliest);
        const end = instant(item.time.latest);
        const first = start ?? end;
        const last = end ?? start;
        if (first === null || last === null) {
            continue;
        }
        const left = percent(first);
        const width = percent(last) - left;
        const open = start === null ? 'start' : end === null ? 'end' : null;
        const row = ends.findIndex((taken) => left >= taken);
        const chosen = row === -1 ? ends.length : row;
        ends[chosen] = left + Math.max(width, 0) + GAP + (open === null ? 0 : STUB);
        marks.push({ item, left, width, open, row: chosen });
    }
    return { marks, rows: Math.max(ends.length, 1) };
}

/** Evenly spaced axis labels from the first to the last instant. */
export function axisTicks(domain: Domain, count = 5): { at: number; label: string }[] {
    return Array.from({ length: count }, (_, i) => {
        const at = i / (count - 1);
        return {
            at: at * 100,
            label: formatUtc(new Date(domain.min + (domain.max - domain.min) * at).toISOString()),
        };
    });
}

export interface FilterForm {
    entity: string;
    kind: string;
    track: string;
    type: string;
    confidence: string;
    review_status: string;
    from: string;
    to: string;
    as_of: string;
}

/** The query string of a filtered timeline: blank filters are left out and typed times are sent as UTC; null when a time cannot be read. */
export function filterQuery(
    form: FilterForm,
    parse: (text: string) => string | null,
): Record<string, string> | null {
    const query: Record<string, string> = {};
    for (const [key, value] of Object.entries(form)) {
        const text = value.trim();
        if (text === '') {
            continue;
        }
        if (key === 'from' || key === 'to' || key === 'as_of') {
            const iso = parse(text);
            if (iso === null) {
                return null;
            }
            query[key] = iso;
        } else {
            query[key] = text;
        }
    }
    return query;
}
