<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { omittedLines, splitTimeline } from '@/components/lifecycle/report';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { pathFor } from '@/lib/codes';
import * as states from '@/lib/states';
import { incidentStatus } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ reports: App.Data.ReportsPageData }>();

const page = usePage();
const incident = computed(() => (page.props.incident as App.Data.IncidentContextData).incident);
const base = computed(() => `/api/incidents/${incident.value.code}/reports`);
const report = computed(() => props.reports.report);
const content = computed(() => report.value?.content ?? null);
const approved = computed(() => report.value?.status === 'approved');
const split = computed(() => (content.value === null ? { events: [], statusChanges: [] } : splitTimeline(content.value)));
const left = computed(() => (content.value === null ? [] : omittedLines(content.value.omitted)));
const refutes = computed(() => (content.value?.footnotes ?? []).filter((note) => note.stance === 'refutes').length);
const evidenceNotes = computed(() => (content.value?.footnotes ?? []).filter((note) => note.kind === 'evidence').length);

const ceiling = ref<string>(props.reports.default_ceiling);
const busy = ref(false);
const failure = ref('');
const exports = ref<App.Data.ReportExportData[]>(props.reports.exports);
const timers = new Set<number>();
onBeforeUnmount(() => {
    for (const timer of timers) {
        window.clearTimeout(timer);
    }
});

function reportUrl(code: string): string {
    return `/incidents/${incident.value.code}/reports/${code}`;
}

function fail(error: unknown, fallback: string): void {
    failure.value = isStale<App.Data.ReportData>(error)
        ? 'Someone changed this Report first. The page has been refreshed.'
        : error instanceof ApiError
          ? error.message
          : fallback;
    if (isStale<App.Data.ReportData>(error)) {
        router.reload();
    }
}

async function generate(): Promise<void> {
    busy.value = true;
    failure.value = '';
    try {
        const created = await api.post<App.Data.ReportData>(base.value, { ceiling: ceiling.value });
        toast(`${created.code} generated as a draft.`);
        router.visit(reportUrl(created.code));
    } catch (error) {
        fail(error, 'The Report was not generated.');
    } finally {
        busy.value = false;
    }
}

async function approve(): Promise<void> {
    if (report.value === null) {
        return;
    }
    busy.value = true;
    failure.value = '';
    try {
        await api.post(`${base.value}/${report.value.code}/approve`, { version: report.value.version });
        toast(`${report.value.code} approved.`);
        router.reload();
    } catch (error) {
        fail(error, 'The Report was not approved.');
    } finally {
        busy.value = false;
    }
}

function follow(row: App.Data.ReportExportData): void {
    const index = exports.value.findIndex((item) => item.id === row.id);
    if (index === -1) {
        exports.value = [row, ...exports.value];
    } else {
        exports.value = exports.value.map((item) => (item.id === row.id ? row : item));
    }
    if (row.status === 'queued' || row.status === 'running') {
        const timer = window.setTimeout(async () => {
            timers.delete(timer);
            try {
                follow(await api.get<App.Data.ReportExportData>(`${base.value}/${row.report}/exports/${row.id}`));
            } catch (error) {
                fail(error, 'The export could not be followed.');
            }
        }, 1000);
        timers.add(timer);
    }
}
for (const row of props.reports.exports) {
    if (row.status === 'queued' || row.status === 'running') {
        follow(row);
    }
}

async function exportAs(format: 'markdown' | 'pdf'): Promise<void> {
    if (report.value === null) {
        return;
    }
    busy.value = true;
    failure.value = '';
    try {
        follow(await api.post<App.Data.ReportExportData>(`${base.value}/${report.value.code}/exports`, { format }));
    } catch (error) {
        fail(error, 'The export was not started.');
    } finally {
        busy.value = false;
    }
}

const downloadUrl = (row: App.Data.ReportExportData): string => `${base.value}/${row.report}/exports/${row.id}/download`;
const sizeLabel = (bytes: number | null): string => (bytes === null ? '' : bytes >= 1024 ** 2 ? `${(bytes / 1024 ** 2).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
function print(): void {
    window.print();
}
const label = (value: string): string => value.charAt(0).toUpperCase() + value.slice(1);
const tabs = computed(() => props.reports.reports.map((row) => ({ code: row.code, status: row.status })));
</script>

<template>
    <div v-if="report === null || content === null" class="split">
        <div>
            <PageHeader :crumbs="[{ label: 'Report' }]" title="Incident Report" />
            <Alert v-if="failure" tone="bad" role="alert" class="gap"><p>{{ failure }}</p></Alert>
            <Panel>
                <EmptyState title="No Report yet" icon="report">
                    A Report is built from the accepted, Supported Findings and Events. Generate a draft, then a Lead approves it so it can be exported.
                    <template v-if="reports.can_generate" #action>
                        <div class="row gen">
                        <label class="sr" for="first-ceiling">Export Ceiling</label>
                        <select id="first-ceiling" v-model="ceiling" class="select auto">
                            <option v-for="tlp in reports.ceilings" :key="tlp" :value="tlp">Ceiling TLP:{{ tlp }}{{ tlp === reports.default_ceiling ? ' (Incident default)' : '' }}</option>
                        </select>
                        <Btn variant="primary" icon="refresh" :disabled="busy" @click="generate">Generate draft</Btn>
                        </div>
                    </template>
                </EmptyState>
            </Panel>
        </div>
    </div>
    <div v-else class="split">
        <div>
            <PageHeader :crumbs="[{ label: 'Report', href: `/incidents/${incident.code}/reports` }, { label: report.code }]">
                <template #title><span class="code">{{ report.code }}</span>Incident Report</template>
                <template #meta>
                    <Badge :tone="approved ? 'ok' : 'warn'" :icon="approved ? 'check' : 'pencil'">{{ approved ? 'Approved' : 'Draft' }}</Badge>
                    <span>Export Ceiling <Icon name="ceiling" size="sm" /> <span class="markings"><MarkingBadge kind="TLP" :value="content.ceiling" /></span></span>
                    <span>Generated <Time :at="report.generated_at" suffix /></span>
                    <Author :username="report.generated_by" />
                </template>
                <template #actions>
                    <Btn icon="printer" @click="print">Print</Btn>
                    <Btn v-if="reports.can_approve && !approved" variant="primary" icon="check" :disabled="busy" @click="approve">Approve {{ report.code }}</Btn>
                </template>
            </PageHeader>
            <div v-if="tabs.length > 1" class="tabs no-print" role="tablist" aria-label="Reports">
                <button v-for="tab in tabs" :key="tab.code" type="button" role="tab" :aria-selected="tab.code === report.code" :tabindex="tab.code === report.code ? 0 : -1" @click="router.visit(reportUrl(tab.code))">
                    {{ tab.code }} <span class="count">{{ label(tab.status) }}</span>
                </button>
            </div>
            <Alert v-if="failure" tone="bad" role="alert" class="gap"><p>{{ failure }}</p></Alert>
            <Alert tone="warn" icon="lock" role="note" class="gap">
                <p><b>Highest TLP included: TLP:{{ content.banner }}.</b> Handle the exported file as TLP:{{ content.banner }}. The banner follows the most restricted record in the Report.</p>
            </Alert>
            <Panel v-if="left.length > 0" title="Left out of this draft" class="gap no-print">
                <template #head><span class="small muted">Counts only, never content</span></template>
                <div class="small"><p v-for="line in left" :key="line">{{ line }}</p></div>
            </Panel>
            <Panel title="Actions" class="gap no-print">
                <div class="row row--wrap">
                    <Btn icon="download" :disabled="!approved || !reports.can_export || busy" @click="exportAs('markdown')">Export Markdown</Btn>
                    <Btn icon="download" :disabled="!approved || !reports.can_export || busy" @click="exportAs('pdf')">Export PDF</Btn>
                    <span v-if="!approved" class="small muted"><Icon name="info" size="sm" /> Exports need an approved Report.<template v-if="reports.can_approve"> Approve {{ report.code }} first (Lead).</template></span>
                </div>
                <ul v-if="exports.length > 0" class="exports" aria-label="Exports of this Report">
                    <li v-for="row in exports" :key="row.id" class="row row--wrap">
                        <span class="mono">{{ row.format === 'pdf' ? 'PDF' : 'Markdown' }}</span>
                        <StateBadge :table="states.job" :state="row.status" />
                        <template v-if="row.status === 'succeeded' && row.sha256 !== null">
                            <Hash :value="row.sha256" />
                            <span class="small muted">{{ sizeLabel(row.size_bytes) }}</span>
                            <a class="btn btn--sm" :href="downloadUrl(row)" download><Icon name="download" />Download</a>
                        </template>
                        <span v-if="row.status === 'failed'" class="small error-text">{{ row.error ?? 'The export failed.' }}</span>
                        <span class="small muted grow"><Time :at="row.requested_at" suffix /> · <Author :username="row.exported_by" /></span>
                    </li>
                </ul>
                <template v-if="reports.can_generate">
                    <hr class="divider" />
                    <div class="row row--wrap">
                        <label class="sr" for="new-ceiling">Export Ceiling for a new draft</label>
                        <select id="new-ceiling" v-model="ceiling" class="select auto">
                            <option v-for="tlp in reports.ceilings" :key="tlp" :value="tlp">Ceiling TLP:{{ tlp }}{{ tlp === reports.default_ceiling ? ' (Incident default)' : '' }}</option>
                        </select>
                        <Btn icon="refresh" :disabled="busy" @click="generate">Generate new draft</Btn>
                        <span class="small muted">A new draft is built from the current records; records above the ceiling are left out and counted.</span>
                    </div>
                </template>
            </Panel>
            <article class="panel" aria-label="Report body">
                <div class="panel-head"><h2>Incident Report: {{ content.incident_title }}</h2><span class="markings"><MarkingBadge kind="TLP" :value="content.banner" /></span></div>
                <div class="panel-body prose">
                    <p class="small muted">{{ content.incident_code }} · {{ incidentStatus[content.incident_status].label }} · Approved by: {{ report.approved_by ?? 'pending Lead' }}<template v-if="report.approved_at"> (<Time :at="report.approved_at" suffix />)</template></p>
                    <h3>Summary</h3>
                    <p>{{ content.summary }}<sup v-for="n in content.summary_footnotes" :key="`s${n}`"><a :id="`r-s${n}`" :href="`#fn${n}`">{{ n }}</a></sup></p>
                    <h3>Findings</h3>
                    <p v-if="content.findings.length === 0" class="muted">No Finding is accepted and Supported yet.</p>
                    <p v-for="finding in content.findings" :key="finding.code">
                        <a class="code" :href="pathFor(incident.code, finding.code)">{{ finding.code }}</a> {{ finding.text }}<sup v-for="n in finding.footnotes" :key="n"><a :href="`#fn${n}`">{{ n }}</a></sup>
                        <span v-if="finding.detail !== ''" class="detail">{{ finding.detail }}</span>
                    </p>
                    <h3>Timeline of accepted Events</h3>
                    <p v-if="split.events.length === 0" class="muted">No Event is accepted and Supported yet.</p>
                    <DataTable v-else :caption="`Accepted Events in ${report.code}`">
                        <template #head><tr><th scope="col">Time (UTC)</th><th scope="col">Event</th><th scope="col">Description</th><th scope="col">Citations</th></tr></template>
                        <tr v-for="event in split.events" :key="event.code">
                            <td class="nowrap"><Time v-if="event.time" :at="event.time" /></td>
                            <td><a class="code" :href="pathFor(incident.code, event.code)">{{ event.code }}</a></td>
                            <td class="wrap">{{ event.text }}<span v-if="event.detail !== ''" class="detail">{{ event.detail }}</span></td>
                            <td><sup v-for="n in event.footnotes" :key="n"><a :href="`#fn${n}`">{{ n }}</a></sup></td>
                        </tr>
                    </DataTable>
                    <template v-if="split.statusChanges.length > 0">
                        <h3>Status changes</h3>
                        <p v-for="change in split.statusChanges" :key="change.code">
                            <Time v-if="change.time" :at="change.time" suffix />: {{ change.text }}<sup v-for="n in change.footnotes" :key="n"><a :href="`#fn${n}`">{{ n }}</a></sup>
                        </p>
                    </template>
                    <h3>Footnotes</h3>
                    <ol class="fn-list">
                        <li v-for="note in content.footnotes" :id="`fn${note.n}`" :key="note.n">
                            <span class="mono">{{ note.n }}.</span>
                            <div>
                                <a v-if="note.kind === 'evidence'" class="code" :href="pathFor(incident.code, note.reference)">{{ note.reference }}</a>
                                <span v-else class="code">{{ note.reference }}</span>
                                <StateBadge :table="states.stance" v-if="note.stance === 'supports' || note.stance === 'refutes' || note.stance === 'context'" :state="note.stance" />
                                <Hash v-if="note.sha256 !== ''" :value="note.sha256" />
                                <span class="sub small muted">{{ note.title }}<template v-if="note.locator !== ''"> · {{ note.locator }}</template><template v-if="note.excerpt !== ''"> · <span class="mono">{{ note.excerpt }}</span></template><template v-if="note.via !== ''"> · cited by {{ note.via }}</template></span>
                            </div>
                        </li>
                    </ol>
                </div>
            </article>
        </div>
        <aside class="aside no-print" aria-label="Report details">
            <Panel title="Reports" bare>
                <DataTable :caption="`Reports for ${incident.code}`">
                    <template #head><tr><th scope="col">Report</th><th scope="col">Status</th></tr></template>
                    <tr v-for="row in reports.reports" :key="row.code" :class="{ 'is-selected': row.code === report.code }">
                        <td><a class="code" :href="reportUrl(row.code)" @click.prevent="router.visit(reportUrl(row.code))">{{ row.code }}</a><span class="sub"><Time :at="row.generated_at" /></span></td>
                        <td>
                            <Badge :tone="row.status === 'approved' ? 'ok' : 'warn'" :icon="row.status === 'approved' ? 'check' : 'pencil'">{{ label(row.status) }}</Badge>
                            <span v-if="row.approved_by" class="sub">{{ row.approved_by }}</span>
                        </td>
                    </tr>
                </DataTable>
            </Panel>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Export Ceiling</dt><dd><MarkingBadge kind="TLP" :value="content.ceiling" /></dd>
                    <dt>Included</dt><dd>{{ content.findings.length }} Findings, {{ split.events.length }} Events, {{ split.statusChanges.length }} status changes</dd>
                    <dt>Footnotes</dt><dd>{{ evidenceNotes }} Evidence, {{ refutes }} refutes</dd>
                    <dt>Version</dt><dd class="mono">{{ report.version }}</dd>
                </dl>
            </Panel>
            <Panel title="Before approving">
                <div class="small prose"><p>Content never changes after generation. Regenerate for a new draft.<template v-if="refutes > 0"> {{ refutes }} {{ refutes === 1 ? 'footnote refutes' : 'footnotes refute' }} a statement; answer {{ refutes === 1 ? 'it' : 'them' }} before approval.</template></p></div>
            </Panel>
        </aside>
    </div>
</template>

<style scoped>
.split { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 24px; align-items: start; }
.gap { margin-bottom: 16px; }
.aside { position: sticky; top: 76px; display: flex; flex-direction: column; gap: 16px; }
.auto { width: auto; }
.gen { justify-content: center; margin-top: 12px; }
.exports { list-style: none; margin: 12px 0 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.sub { display: block; }
.detail { display: block; font-size: var(--t-xs); color: var(--text-3); }
.prose h3 { margin: 22px 0 6px; padding-bottom: 4px; border-bottom: 1px solid var(--line); }
.prose h3:first-of-type { margin-top: 12px; }
.fn-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.fn-list li { display: grid; grid-template-columns: 24px 1fr; gap: 8px; font-size: var(--t-sm); }
sup + sup::before { content: ","; }
.aside :deep(.table-wrap) { border: 0; }
@media (max-width: 1100px) { .split { grid-template-columns: 1fr; } .aside { position: static; } }
@media print {
    .split { display: block; }
    .split .no-print { display: none; }
}
</style>
