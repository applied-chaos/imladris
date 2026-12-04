/** `2026-12-03 08:47`, UTC, as the mockups print times. */
export function formatUtc(iso: string): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return iso;
    }
    return date.toISOString().slice(0, 16).replace('T', ' ');
}

export function formatDate(iso: string): string {
    return formatUtc(iso).slice(0, 10);
}

export function initials(username: string): string {
    const parts = username.split(/[.\-_@ ]+/).filter((part) => part !== '');
    const first = parts[0]?.[0] ?? '?';
    const second = parts[1]?.[0] ?? parts[0]?.[1] ?? '';
    return (first + second).toUpperCase();
}

export function expiresIn(iso: string, now: Date = new Date()): string {
    const days = Math.round((new Date(iso).getTime() - now.getTime()) / 86_400_000);
    return days === 1 ? 'in 1 day' : `in ${days} days`;
}

export function plural(count: number, one: string, many = `${one}s`): string {
    return `${count} ${count === 1 ? one : many}`;
}
