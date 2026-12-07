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

export function parseStatusChange(description: string): StatusChange | null {
    const match = /^Incident status changed from (\w+) to (\w+)(?:: ([\s\S]*))?$/.exec(description);
    const from = STATUSES.find((s) => s === match?.[1]);
    const to = STATUSES.find((s) => s === match?.[2]);
    return from === undefined || to === undefined ? null : { from, to, reason: match?.[3] ?? '' };
}

export type NarrativeEvent = Pick<App.Data.EventData, 'code' | 'time' | 'end_time'>;

export interface RangeInfo {
    end: string;
    /** End as HH:MM only, for one-line rows. */
    clock: string;
    length: string;
}

export type NarrativeRow<E extends NarrativeEvent = NarrativeEvent> =
    | { type: 'day'; key: string; label: string; count: number }
    | { type: 'gap'; key: string; minutes: number; label: string }
    | { type: 'event'; key: string; event: E; range: RangeInfo | null };

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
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
    return `${WEEKDAYS[d.getUTCDay()]} ${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]?.slice(0, 3)} ${d.getUTCFullYear()}`;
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
    return { end: endText, clock: clockOf(end), length: formatSpan((end - start) / MINUTE) };
}

/** Callers must pass Events already in Timeline order. */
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

/** Events whose span is longer than this are ongoing windows, drawn in their own band. */
export const ONGOING_MINUTES = 60;

export function isOngoing(e: NarrativeEvent): boolean {
    return (
        e.end_time !== null &&
        Date.parse(e.end_time) - Date.parse(e.time) > ONGOING_MINUTES * MINUTE
    );
}

/** Splits Events, keeping Timeline order, into ongoing windows and the rest. */
export function splitOngoing<E extends NarrativeEvent>(
    events: readonly E[],
): { windows: E[]; points: E[] } {
    const windows: E[] = [];
    const points: E[] = [];
    for (const e of events) {
        (isOngoing(e) ? windows : points).push(e);
    }
    return { windows, points };
}

/** `5 Dec 17:00` in UTC. */
export function shortStamp(ms: number): string {
    const d = new Date(ms);
    return `${d.getUTCDate()} ${MONTHS[d.getUTCMonth()]?.slice(0, 3)} ${clockOf(ms)}`;
}

export interface BandBar<E> {
    event: E;
    /** Percent of the axis. */
    left: number;
    width: number;
    label: string;
}

export interface Band<E> {
    /** The windows' own span, as `5 Dec 17:00 to 6 Dec 15:02`. */
    label: string;
    bars: BandBar<E>[];
    ticks: { left: number; label: string }[];
}

/** Bars for each window over the axis of every Event (`all`), so a window shows where it sits in the Incident. */
export function ongoingBand<E extends NarrativeEvent>(
    windows: readonly E[],
    all: readonly NarrativeEvent[],
    tickCount = 4,
): Band<E> | null {
    if (windows.length === 0) {
        return null;
    }
    const startOf = (e: NarrativeEvent): number => Date.parse(e.time);
    const endOf = (e: NarrativeEvent): number =>
        e.end_time === null ? startOf(e) : Date.parse(e.end_time);
    const axisStart = Math.min(...all.map(startOf), ...windows.map(startOf));
    const axisEnd = Math.max(...all.map(endOf), ...windows.map(endOf));
    const span = Math.max(axisEnd - axisStart, MINUTE);
    const pct = (ms: number): number => ((ms - axisStart) / span) * 100;
    const bars = windows.map((event) => {
        const left = pct(startOf(event));
        return {
            event,
            left,
            width: Math.max(pct(endOf(event)) - left, 0.5),
            label: `${shortStamp(startOf(event))} to ${shortStamp(endOf(event))}`,
        };
    });
    const ticks = Array.from({ length: tickCount }, (_, i) => {
        const at = axisStart + (span * i) / (tickCount - 1);
        return { left: (i / (tickCount - 1)) * 100, label: shortStamp(at) };
    });
    const first = Math.min(...windows.map(startOf));
    const last = Math.max(...windows.map(endOf));
    return { label: `${shortStamp(first)} to ${shortStamp(last)}`, bars, ticks };
}

/** `Sat 5 Dec 2026 21:31:47` in UTC; seconds only at second precision. */
export function fullStamp(iso: string, seconds = true): string {
    const ms = Date.parse(iso);
    const time = new Date(ms).toISOString().slice(11, seconds ? 19 : 16);
    return `${dayLabel(ms)} ${time}`;
}

/** The raw end the source clock recorded: the shown end minus the Clock Skew that shifted both ends. */
export function recordedEnd(end: string | null, offsetSeconds: number): string | null {
    return end === null
        ? null
        : `${new Date(Date.parse(end) - offsetSeconds * 1000).toISOString().slice(0, 19)}Z`;
}
