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
}

export const TYPE_LABELS: Record<ExportType, string> = {
    stix: 'STIX',
    bundle: 'Import Bundle',
    timeline: 'Timeline',
    report: 'Report',
};

const plural = (n: number, one: string, many: string): string => `${n} ${n === 1 ? one : many}`;

export function stixRow(incident: string, e: App.Data.StixExportData): ExportRow {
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
        url: `/api/incidents/${incident}/stix-exports/${e.id}`,
    };
}

export function bundleRow(incident: string, e: App.Data.BundleExportData): ExportRow {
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
        url: `/api/incidents/${incident}/bundle-exports/${e.id}`,
    };
}

export function timelineRow(incident: string, e: App.Data.TimelineExportData): ExportRow {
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
        url: `/api/incidents/${incident}/timeline/exports/${e.id}`,
    };
}

export function reportRow(incident: string, e: App.Data.ReportExportData): ExportRow {
    return {
        key: `report:${e.id}`,
        type: 'report',
        label: `Report ${e.format === 'pdf' ? 'PDF' : 'Markdown'}`,
        sub: e.report,
        by: e.exported_by,
        at: e.requested_at,
        ceiling: null,
        status: e.status,
        objects: null,
        leftOut: null,
        withheld: null,
        sha256: e.sha256,
        error: e.error,
        url: `/api/incidents/${incident}/reports/${e.report}/exports/${e.id}`,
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

/** Rebuilds a row from a freshly read job of the same type (the API answers each type's own Data shape). */
export function rebuild(type: ExportType, incident: string, job: unknown): ExportRow {
    switch (type) {
        case 'stix':
            return stixRow(incident, job as App.Data.StixExportData);
        case 'bundle':
            return bundleRow(incident, job as App.Data.BundleExportData);
        case 'timeline':
            return timelineRow(incident, job as App.Data.TimelineExportData);
        case 'report':
            return reportRow(incident, job as App.Data.ReportExportData);
    }
}
