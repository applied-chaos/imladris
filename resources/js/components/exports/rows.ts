import { api } from '@/lib/api';
import { plural } from '@/lib/format';

export type ExportType = 'stix' | 'bundle' | 'timeline' | 'report';

type Status = App.Timeline.ExportStatus;

/** One line of the export history, whichever kind of export it is. */
export interface ExportRow {
    key: string;
    type: ExportType;
    label: string;
    sub: string;
    by: string;
    at: string;
    ceiling: string | null;
    status: Status;
    objects: string | null;
    leftOut: number | null;
    withheld: number | null;
    sha256: string | null;
    error: string | null;
    /** `GET` returns the job; `<url>/download` the file. */
    url: string;
    /** Reads the job again and returns the row rebuilt from it, so the poller never sees an untyped body. */
    refresh: () => Promise<ExportRow>;
}

export const TYPE_LABELS: Record<ExportType, string> = {
    stix: 'STIX',
    bundle: 'Import Bundle',
    timeline: 'Timeline',
    report: 'Report',
};

export function stixRow(incident: string, e: App.Data.StixExportData): ExportRow {
    const url = `/api/incidents/${incident}/stix-exports/${e.id}`;
    return {
        key: `stix:${e.id}`,
        type: 'stix',
        label: 'STIX 2.1',
        sub: e.name_individuals ? 'Individuals named' : '',
        by: e.exported_by,
        at: e.requested_at,
        ceiling: e.ceiling,
        status: e.status,
        objects: e.object_count === null ? null : String(e.object_count),
        leftOut: e.omitted_above_ceiling,
        withheld: e.citations_withheld,
        sha256: e.sha256,
        error: e.error,
        url,
        refresh: async () => stixRow(incident, await api.get<App.Data.StixExportData>(url)),
    };
}

export function bundleRow(incident: string, e: App.Data.BundleExportData): ExportRow {
    const url = `/api/incidents/${incident}/bundle-exports/${e.id}`;
    return {
        key: `bundle:${e.id}`,
        type: 'bundle',
        label: 'Import Bundle',
        sub: e.withheld_evidence
            ? `${plural(e.withheld_evidence, 'Evidence item', 'Evidence items')} withheld`
            : '',
        by: e.exported_by,
        at: e.requested_at,
        ceiling: null,
        status: e.status,
        objects: e.record_count === null ? null : String(e.record_count),
        leftOut: e.withheld_evidence,
        withheld: e.withheld_citations,
        sha256: e.sha256,
        error: e.error,
        url,
        refresh: async () => bundleRow(incident, await api.get<App.Data.BundleExportData>(url)),
    };
}

export function timelineRow(incident: string, e: App.Data.TimelineExportData): ExportRow {
    const url = `/api/incidents/${incident}/timeline/exports/${e.id}`;
    return {
        key: `timeline:${e.id}`,
        type: 'timeline',
        label: `Timeline ${e.format === 'stix' ? 'STIX' : e.format.toUpperCase()}`,
        sub: '',
        by: e.exported_by,
        at: e.requested_at,
        ceiling: e.ceiling,
        status: e.status,
        objects: e.event_count === null ? null : plural(e.event_count, 'Event', 'Events'),
        leftOut: e.omitted_above_ceiling,
        withheld: null,
        sha256: e.sha256,
        error: e.error,
        url,
        refresh: async () => timelineRow(incident, await api.get<App.Data.TimelineExportData>(url)),
    };
}

export function reportRow(incident: string, e: App.Data.ReportExportData): ExportRow {
    const url = `/api/incidents/${incident}/reports/${e.report}/exports/${e.id}`;
    return {
        key: `report:${e.id}`,
        type: 'report',
        label: `Report ${e.format === 'pdf' ? 'PDF' : 'Markdown'}`,
        sub: e.report,
        by: e.exported_by,
        at: e.requested_at,
        ceiling: e.ceiling,
        status: e.status,
        objects: null,
        leftOut: e.omitted_above_ceiling,
        withheld: e.citations_withheld,
        sha256: e.sha256,
        error: e.error,
        url,
        refresh: async () => reportRow(incident, await api.get<App.Data.ReportExportData>(url)),
    };
}

export function historyOf(incident: string, page: App.Data.ExportsPageData): ExportRow[] {
    return [
        ...page.stix.map((e) => stixRow(incident, e)),
        ...page.bundles.map((e) => bundleRow(incident, e)),
        ...page.timeline.map((e) => timelineRow(incident, e)),
        ...page.reports.map((e) => reportRow(incident, e)),
    ].sort((a, b) => b.at.localeCompare(a.at));
}

export const isSettled = (status: Status): boolean => status === 'succeeded' || status === 'failed';

/** Counts per type, for the filter chips. */
export function countsOf(rows: ExportRow[]): Record<ExportType, number> {
    const out: Record<ExportType, number> = { stix: 0, bundle: 0, timeline: 0, report: 0 };
    for (const row of rows) {
        out[row.type] += 1;
    }
    return out;
}

/** Swaps a refreshed row in; a row that has gone from the list is left alone. */
export function replaceRow(rows: ExportRow[], next: ExportRow): void {
    const index = rows.findIndex((row) => row.key === next.key);
    if (index !== -1) {
        rows.splice(index, 1, next);
    }
}
