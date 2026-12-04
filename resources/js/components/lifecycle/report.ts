type Content = App.Data.ReportContentData;
type Statement = App.Data.ReportStatementData;

export interface Split {
    events: Statement[];
    statusChanges: Statement[];
}

/** Status changes are the timeline statements footnoted only to an audit entry (`kind: audit`), never to Evidence. */
export function splitTimeline(content: Content): Split {
    const audit = new Set(
        content.footnotes.filter((note) => note.kind === 'audit').map((note) => note.n),
    );
    const isStatus = (statement: Statement): boolean =>
        statement.footnotes.length > 0 && statement.footnotes.every((n) => audit.has(n));
    return {
        events: content.timeline.filter((s) => !isStatus(s)),
        statusChanges: content.timeline.filter(isStatus),
    };
}

/** Counts shown as "3 Findings left out: 2 unsupported, 1 proposed"; empty when nothing was left out. */
export function omittedLines(omitted: App.Data.ReportOmittedData): string[] {
    const part = (count: number, label: string): string | null =>
        count === 0 ? null : `${count} ${label}`;
    const join = (parts: (string | null)[]): string => parts.filter((p) => p !== null).join(', ');
    const findings =
        omitted.findings_not_supported + omitted.findings_refuted + omitted.findings_unreviewed;
    const events = omitted.events_not_supported + omitted.events_unreviewed;
    const lines: string[] = [];
    if (findings > 0) {
        lines.push(
            `${findings} ${findings === 1 ? 'Finding' : 'Findings'} left out: ${join([part(omitted.findings_not_supported, 'unsupported'), part(omitted.findings_refuted, 'refuted'), part(omitted.findings_unreviewed, 'proposed')])}.`,
        );
    }
    if (events > 0) {
        lines.push(
            `${events} ${events === 1 ? 'Event' : 'Events'} left out: ${join([part(omitted.events_not_supported, 'unsupported'), part(omitted.events_unreviewed, 'proposed')])}.`,
        );
    }
    if (omitted.above_ceiling > 0) {
        lines.push(
            `${omitted.above_ceiling} ${omitted.above_ceiling === 1 ? 'statement' : 'statements'} above the ceiling.`,
        );
    }
    if (omitted.citations_withheld > 0) {
        lines.push(
            `${omitted.citations_withheld} ${omitted.citations_withheld === 1 ? 'Citation' : 'Citations'} withheld (Restricted Evidence or above the ceiling).`,
        );
    }
    return lines;
}
