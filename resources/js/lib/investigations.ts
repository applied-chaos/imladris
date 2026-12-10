import type { Tone } from '@/components/ui/Badge.vue';
import type { IconId } from '@/components/ui/icons';
import { formatUtc } from '@/lib/format';

export const statusLabels: Record<App.Investigations.InvestigationStatus, string> = {
    open: 'Open',
    paused: 'Paused',
    concluded: 'Concluded',
};

export const statusTones: Record<App.Investigations.InvestigationStatus, Tone> = {
    open: 'info',
    paused: 'warn',
    concluded: 'ok',
};

export const questionLabels: Record<App.Investigations.OpenQuestionStatus, string> = {
    open: 'Open',
    answered: 'Answered',
    dropped: 'Dropped',
};

export const questionTones: Record<App.Investigations.OpenQuestionStatus, Tone> = {
    open: 'info',
    answered: 'ok',
    dropped: 'plain',
};

export const questionIcons: Partial<Record<App.Investigations.OpenQuestionStatus, IconId>> = {
    dropped: 'x',
};

export function investigationHref(incident: string, investigation: string): string {
    return `/incidents/${incident}/investigations/${investigation}`;
}

/** The window an Investigation covers; an open end is unbounded, never filled in. */
export function windowText(window: {
    window_from: string | null;
    window_until: string | null;
}): string {
    const { window_from: from, window_until: until } = window;
    if (from === null && until === null) {
        return 'Any time';
    }
    return `${from === null ? 'Earliest' : formatUtc(from)} to ${until === null ? 'now' : formatUtc(until)}`;
}
