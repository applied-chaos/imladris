export interface NvdFeed {
    name: string;
    sha256: string;
    last_modified: string | null;
    cve_count: number;
    fetched_at: string;
}

export interface NvdRun {
    id: number;
    status: 'queued' | 'running' | 'succeeded' | 'failed';
    started_at: string;
    finished_at: string | null;
    message: string | null;
}

export interface NvdStatus {
    cve_count: number;
    feeds: NvdFeed[];
    last_run: NvdRun | null;
    items_created: number;
    items_updated: number;
}

export type KevFilter = 'any' | 'yes' | 'no';

export interface VulnerabilityFilters {
    cvssMin: string;
    cvssMax: string;
    kev: KevFilter;
    vulnStatus: string;
}

export const noFilters: VulnerabilityFilters = {
    cvssMin: '',
    cvssMax: '',
    kev: 'any',
    vulnStatus: '',
};

export const runInFlight = (run: NvdRun | null): boolean =>
    run !== null && (run.status === 'queued' || run.status === 'running');

/** Blank or non-numeric scores are left out so the server never sees a half-typed range. */
export function filterParams(filters: VulnerabilityFilters): Record<string, string> {
    const params: Record<string, string> = {};
    for (const [key, raw] of [
        ['cvss_min', filters.cvssMin],
        ['cvss_max', filters.cvssMax],
    ] as const) {
        const value = raw.trim();
        if (value !== '' && Number.isFinite(Number(value))) {
            params[key] = value;
        }
    }
    if (filters.kev !== 'any') {
        params.kev = filters.kev === 'yes' ? 'true' : 'false';
    }
    if (filters.vulnStatus.trim() !== '') {
        params.vuln_status = filters.vulnStatus.trim();
    }
    return params;
}

export const filtersActive = (filters: VulnerabilityFilters): boolean =>
    Object.keys(filterParams(filters)).length > 0;

export function cvssRangeError(filters: VulnerabilityFilters): string | null {
    const { cvss_min: min, cvss_max: max } = filterParams(filters);
    for (const value of [min, max]) {
        if (value !== undefined && (Number(value) < 0 || Number(value) > 10)) {
            return 'CVSS scores run from 0 to 10.';
        }
    }
    return min !== undefined && max !== undefined && Number(min) > Number(max)
        ? 'The lowest score is above the highest.'
        : null;
}

export const runSummary = (run: NvdRun): string =>
    run.status === 'failed' ? (run.message ?? 'The run failed.') : (run.message ?? '');
