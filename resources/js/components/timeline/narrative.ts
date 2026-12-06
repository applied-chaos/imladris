/** Day groups, gap rows and range lengths of the narrative Timeline view, all from one pass over the Events. */

import type { IconId } from '@/components/ui/icons';

export const GAP_MINUTES = 90;

export const kindIcon: Record<App.Timeline.EventKind, IconId> = {
    authentication: 'key',
    execution: 'terminal',
    network: 'globe',
    file: 'file',
    other: 'info',
    incident_status: 'shield',
};

const STATUSES: readonly App.Incidents.IncidentStatus[] = [
    'open',
    'contained',
    'eradicated',
    'recovered',
    'closed',
];

export interface StatusChange {
    from: App.Incidents.IncidentStatus;
    to: App.Incidents.IncidentStatus;
    reason: string;
}

/** Reads the text `StatusChangeText` writes; null for anything else. */
export function parseStatusChange(description: string): StatusChange | null {
    const match = /^Incident status changed from (\w+) to (\w+)(?:: ([\s\S]*))?$/.exec(description);
    const from = STATUSES.find((s) => s === match?.[1]);
    const to = STATUSES.find((s) => s === match?.[2]);
    return from === undefined || to === undefined ? null : { from, to, reason: match?.[3] ?? '' };
}

export type NarrativeEvent = Pick<App.Data.EventData, 'code' | 'time' | 'end_time'>;

export interface RangeInfo {
    end: string;
    length: string;
}

export type NarrativeRow<E extends NarrativeEvent = NarrativeEvent> =
    | { type: 'day'; key: string; label: string; count: number }
    | { type: 'gap'; key: string; minutes: number; label: string }
    | { type: 'event'; key: string; event: E; range: RangeInfo | null };

const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
const MONTHS = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
];
const MINUTE = 60_000;

/** `5 h 21 min`, `2 d`, `under 1 min`. */
export function formatSpan(minutes: number): string {
    if (minutes < 1) {
        return 'under 1 min';
    }
    const whole = Math.round(minutes);
    const parts: [number, string][] = [
        [Math.floor(whole / 1440), 'd'],
        [Math.floor((whole % 1440) / 60), 'h'],
        [whole % 60, 'min'],
    ];
    return parts
        .filter(([n]) => n > 0)
        .map(([n, unit]) => `${n} ${unit}`)
        .join(' ');
}

function dayKey(ms: number): string {
    return new Date(ms).toISOString().slice(0, 10);
}

function dayLabel(ms: number): string {
    const d = new Date(ms);
    return `${WEEKDAYS[d.getUTCDay()]} ${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]}`;
}

function clockOf(ms: number): string {
    return new Date(ms).toISOString().slice(11, 16);
}

function rangeOf(start: number, end: number | null): RangeInfo | null {
    if (end === null || end <= start) {
        return null;
    }
    const sameDay = dayKey(start) === dayKey(end);
    const d = new Date(end);
    const endText = sameDay
        ? clockOf(end)
        : `${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]?.slice(0, 3)} ${clockOf(end)}`;
    return { end: endText, length: formatSpan((end - start) / MINUTE) };
}

/** Events must already be in Timeline order (skew-applied time). Days and times are UTC. */
export function buildNarrative<E extends NarrativeEvent>(events: readonly E[]): NarrativeRow<E>[] {
    const rows: NarrativeRow<E>[] = [];
    let day: Extract<NarrativeRow<E>, { type: 'day' }> | null = null;
    let runsUntil = Number.NEGATIVE_INFINITY;
    for (const event of events) {
        const start = Date.parse(event.time);
        const end = event.end_time === null ? null : Date.parse(event.end_time);
        const minutes = (start - runsUntil) / MINUTE;
        if (rows.length > 0 && minutes > GAP_MINUTES) {
            rows.push({
                type: 'gap',
                key: `gap-${event.code}`,
                minutes,
                label: `${formatSpan(minutes)} with no Events`,
            });
        }
        const key = dayKey(start);
        if (day === null || day.key !== key) {
            day = { type: 'day', key, label: dayLabel(start), count: 0 };
            rows.push(day);
        }
        day.count += 1;
        rows.push({ type: 'event', key: event.code, event, range: rangeOf(start, end) });
        runsUntil = Math.max(runsUntil, start, end ?? start);
    }
    return rows;
}

/** The rows holding the first `count` Events; a heading or gap with no Event after it is dropped. */
export function limitRows<E extends NarrativeEvent>(
    rows: NarrativeRow<E>[],
    count: number,
): NarrativeRow<E>[] {
    let seen = 0;
    for (const [i, row] of rows.entries()) {
        if (row.type === 'event' && ++seen === count) {
            return i === rows.length - 1 ? rows : rows.slice(0, i + 1);
        }
    }
    return rows;
}
