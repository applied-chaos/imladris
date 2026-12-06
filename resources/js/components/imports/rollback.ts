import { humanise, plural } from '@/lib/format';

export type RollbackPreview = App.Data.RollbackPreviewData | App.Data.DependentRollbackPreviewData;

export function countsLine(counts: Record<string, number>): string {
    const parts = Object.entries(counts).map(([type, n]) =>
        plural(n, humanise(type).toLowerCase()),
    );
    return parts.length === 0 ? 'nothing' : parts.join(', ');
}

export function isDependentPreview(
    preview: RollbackPreview,
): preview is App.Data.DependentRollbackPreviewData {
    return 'blockers' in preview;
}

export function canConfirm(
    typed: string,
    code: string,
    preview: RollbackPreview | null,
    busy: boolean,
): boolean {
    if (typed !== code || preview === null || busy) return false;
    return !isDependentPreview(preview) || preview.blockers.length === 0;
}
