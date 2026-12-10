/** `2026-12-03 08:47`, UTC, as the mockups print times. */
export function formatUtc(iso: string): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return iso;
    }
    return date.toISOString().slice(0, 16).replace('T', ' ');
}

/**
 * An occurrence's time: one instant, or `A to B`. `unknown` is what no time at all reads as; with `openEnded` a missing
 * end is said to be unknown instead of collapsing to the other end.
 */
export function formatInterval(
    time: { earliest: string | null; latest: string | null },
    options: { unknown?: string; openEnded?: boolean } = {},
): string {
    const { earliest, latest } = time;
    if (earliest === null && latest === null) {
        return options.unknown ?? 'Time unknown';
    }
    if (earliest === latest || ((earliest === null || latest === null) && !options.openEnded)) {
        return formatUtc((earliest ?? latest) as string);
    }
    if (earliest === null) {
        return `Until ${formatUtc(latest as string)}, start unknown`;
    }
    if (latest === null) {
        return `From ${formatUtc(earliest)}, end unknown`;
    }
    return `${formatUtc(earliest)} to ${formatUtc(latest)}`;
}

export function formatDate(iso: string): string {
    return formatUtc(iso).slice(0, 10);
}

/** `2026-12-03 07:30` or ISO-like text typed as UTC to the offset-carrying ISO string the API requires; null when unreadable. */
export function parseUtc(text: string): string | null {
    const match = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(?::(\d{2}))?Z?$/.exec(text.trim());
    if (match === null) {
        return null;
    }
    const iso = `${match[1]}T${match[2]}:${match[3] ?? '00'}Z`;
    return Number.isNaN(new Date(iso).getTime()) ? null : iso;
}

/** A typed `YYYY-MM-DD` calendar date; false for anything else, including impossible days. */
export function isIsoDate(text: string): boolean {
    return (
        /^\d{4}-\d{2}-\d{2}$/.test(text) && !Number.isNaN(new Date(`${text}T00:00:00Z`).getTime())
    );
}

export function initials(username: string): string {
    const parts = username.split(/[.\-_@ ]+/).filter((part) => part !== '');
    const first = parts[0]?.[0] ?? '?';
    const second = parts[1]?.[0] ?? parts[0]?.[1] ?? '';
    return (first + second).toUpperCase();
}

export function expiresIn(iso: string, now: Date = new Date()): string {
    const days = Math.round((new Date(iso).getTime() - now.getTime()) / 86_400_000);
    if (days < 0) {
        return days === -1 ? '1 day ago' : `${-days} days ago`;
    }
    return days === 1 ? 'in 1 day' : `in ${days} days`;
}

export function plural(count: number, one: string, many = `${one}s`): string {
    return `${count} ${count === 1 ? one : many}`;
}

export function capitalise(text: string): string {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

/** `snake_case` to `Snake case`. */
export function humanise(text: string): string {
    return capitalise(text.replaceAll('_', ' '));
}

/** Decimal units, matching the 64 MB upload threshold the server states. */
export function formatBytes(bytes: number): string {
    if (bytes < 1000) {
        return `${bytes} B`;
    }
    const units = ['KB', 'MB', 'GB', 'TB'];
    let value = bytes / 1000;
    let unit = 0;
    while (value >= 1000 && unit < units.length - 1) {
        value /= 1000;
        unit += 1;
    }
    return `${value >= 100 || Number.isInteger(value) ? value.toFixed(0) : value.toFixed(1)} ${units[unit]}`;
}

export function errorMessage(error: unknown): string {
    return error instanceof Error ? error.message : String(error);
}
