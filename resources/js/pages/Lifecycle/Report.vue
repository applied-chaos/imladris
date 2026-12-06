<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { isSettled } from '@/components/exports/rows';
import ReportSelection from '@/components/lifecycle/ReportSelection.vue';
import { omittedLines, splitTimeline } from '@/components/lifecycle/report';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import type { Tlp } from '@/components/markings/markings';
import Markdown from '@/components/text/Markdown.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api, isStale } from '@/lib/api';
import { pathFor } from '@/lib/codes';
import type { ConflictField } from '@/lib/conflict';
import { capitalise, errorMessage, formatBytes, plural } from '@/lib/format';
import { usePolling } from '@/lib/polling';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { incidentStatus } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ reports: App.Data.ReportsPageData }>();

const incident = useIncident();
const base = computed(() => `/api/incidents/${incident.value.code}/reports`);
const report = computed(() => props.reports.report);
const content = computed(() => report.value?.content ?? null);
const approved = computed(() => report.value?.status === 'approved');
const html = computed(() => props.reports.html ?? { summary_html: '', statements: [] });
const detailHtml = (code: string): string => html.value.statements.find((s) => s.code === code)?.detail_html ?? '';
const split = computed(() => (content.value === null ? { events: [], statusChanges: [] } : splitTimeline(content.value)));
const left = computed(() => (content.value === null ? [] : omittedLines(content.value.omitted)));
const refutes = computed(() => (content.value?.footnotes ?? []).filter((note) => note.stance === 'refutes').length);
const evidenceNotes = computed(() => (content.value?.footnotes ?? []).filter((note) => note.kind === 'evidence').length);

const ceiling = ref<Tlp>(props.reports.default_ceiling);
const busy = ref(false);
const failure = ref('');
const exports = ref<App.Data.ReportExportData[]>(props.reports.exports);
const exportPolling = usePolling(
    async () => {
        const pending = exports.value.filter((row) => !isSettled(row.status));
        const fresh = await Promise.all(pending.map((row) => api.get<App.Data.ReportExportData>(`${base.value}/${row.report}/exports/${row.id}`)));
        exports.value = exports.value.map((row) => fresh.find((next) => next.id === row.id) ?? row);
        return exports.value.every((row) => isSettled(row.status));
    },
    { intervalMs: 1000, maxTries: 300 },
);
if (exports.value.some((row) => !isSettled(row.status))) {
    exportPolling.start();
}

function reportUrl(code: string): string {
    return `/incidents/${incident.value.code}/reports/${code}`;
}

const approveFields: ConflictField<'status' | 'approved_by'>[] = [
    { key: 'status', label: 'Status', format: (v) => (typeof v === 'string' ? capitalise(v) : '') },
    { key: 'approved_by', label: 'Approved by' },
];
const approveConflict = ref<App.Data.ReportData | null>(null);

function fail(error: unknown): void {
    failure.value = errorMessage(error);
}

const selecting = ref(false);

async function generate(body: { ceiling: string; exclude: string[]; events: App.Reports.Selection.EventsMode; finding_order: string[]; layout: App.Reports.Selection.EventsLayout }): Promise<void> {
    busy.value = true;
    failure.value = '';
    try {
        const created = await api.post<App.Data.ReportData>(base.value, body);
        toast(`${created.code} generated as a draft.`);
        router.visit(reportUrl(created.code));
    } catch (error) {
        fail(error);
    } finally {
        busy.value = false;
    }
}

async function approve(version?: number): Promise<void> {
    if (report.value === null) {
        return;
    }
    busy.value = true;
    failure.value = '';
    try {
        await api.post(`${base.value}/${report.value.code}/approve`, { version: version ?? report.value.version });
        toast(`${report.value.code} approved.`);
        router.reload();
    } catch (error) {
        if (isStale<App.Data.ReportData>(error)) {
            approveConflict.value = error.body.current;
        } else {
            fail(error);
        }
    } finally {
        busy.value = false;
    }
}

function follow(row: App.Data.ReportExportData): void {
    exports.value = [row, ...exports.value.filter((item) => item.id !== row.id)];
    if (!isSettled(row.status)) {
        exportPolling.start();
    }
}

async function exportAs(format: App.Reports.ReportFormat): Promise<void> {
    if (report.value === null) {
        return;
    }
    busy.value = true;
    failure.value = '';
    try {
        follow(await api.post<App.Data.ReportExportData>(`${base.value}/${report.value.code}/exports`, { format }));
    } catch (error) {
        fail(error);
    } finally {
        busy.value = false;
    }
}

const downloadUrl = (row: App.Data.ReportExportData): string => `${base.value}/${row.report}/exports/${row.id}/download`;
function print(): void {
    window.print();
}
const tabs = computed(() => props.reports.reports.map((row) => ({ code: row.code, status: row.status })));
</script>

<template>
    <div v-if="report === null || content === null" class="main--narrow">
        <div>
            <PageHeader title="Incident Report" />
            <Alert v-if="failure || exportPolling.failed.value" tone="bad" role="alert" class="mb-16"><p>{{ failure || exportPolling.failed.value }}</p></Alert>
            <ReportSelection v-if="selecting" :base="base" :ceiling="ceiling" :busy="busy" @generate="generate" @cancel="selecting = false" />
            <Panel>
                <EmptyState title="No Report yet" icon="report">
                    A Report is built from the accepted, Supported Findings and Events. Generate a draft, then a Lead approves it so it can be exported.
                    <template v-if="reports.can_generate" #action>
                        <div class="row gen">
                            <Field v-slot="{ id }" label="Export Ceiling">
                                <select :id="id" v-model="ceiling" class="select w-auto">
                                    <option v-for="tlp in reports.ceilings" :key="tlp" :value="tlp">TLP:{{ tlp }}{{ tlp === reports.default_ceiling ? ' (Incident default)' : '' }}</option>
                                </select>
                            </Field>
                            <Btn variant="primary" icon="plus" :disabled="busy" @click="selecting = true">Generate draft</Btn>
                        </div>
                    </template>
                </EmptyState>
            </Panel>
        </div>
    </div>
    <div v-else class="split">
        <div>
            <PageHeader :crumbs="[{ label: 'Report', href: `/incidents/${incident.code}/reports` }, { label: report.code }]" :code="report.code" title="Incident Report">
                <template #meta>
                    <Badge :tone="approved ? 'ok' : 'warn'" :icon="approved ? 'check' : 'pencil'">{{ approved ? 'Approved' : 'Draft' }}</Badge>
                    <span>Export Ceiling <Icon name="ceiling" size="sm" /> <span class="markings"><MarkingBadge kind="TLP" :value="content.ceiling" /></span></span>
                    <span>Generated <Time :at="report.generated_at" suffix /></span>
                    <Author :username="report.generated_by" />
                </template>
                <template #actions>
                    <Btn icon="printer" @click="print">Print</Btn>
                    <Btn v-if="reports.can_approve && !approved" variant="primary" icon="check" :disabled="busy" @click="approve()">Approve {{ report.code }}</Btn>
                </template>
            </PageHeader>
            <nav v-if="tabs.length > 1" class="tabs no-print" aria-label="Reports">
                <Link v-for="tab in tabs" :key="tab.code" :href="reportUrl(tab.code)" :aria-current="tab.code === report.code ? 'page' : undefined">
                    {{ tab.code }} <span class="count">{{ capitalise(tab.status) }}</span>
                </Link>
            </nav>
            <Alert v-if="failure || exportPolling.failed.value" tone="bad" role="alert" class="mb-16"><p>{{ failure || exportPolling.failed.value }}</p></Alert>
            <Alert tone="warn" icon="lock" role="note" class="mb-16">
                <p><b>Highest TLP included: TLP:{{ content.banner }}.</b> Handle the exported file as TLP:{{ content.banner }}. The banner follows the most restricted record in the Report.</p>
            </Alert>
            <Panel v-if="left.length > 0" title="Left out of this draft" class="mb-16 no-print">
                <template #head><span class="small muted">Counts only, never content</span></template>
                <div class="small"><p v-for="line in left" :key="line">{{ line }}</p></div>
            </Panel>
            <Panel title="Actions" class="mb-16 no-print">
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
                            <span class="small muted">{{ row.size_bytes === null ? '' : formatBytes(row.size_bytes) }}</span>
                            <Btn size="sm" icon="download" download :href="downloadUrl(row)">Download</Btn>
                        </template>
                        <span v-if="row.status === 'failed'" class="small error-text">{{ row.error ?? 'The export failed.' }}</span>
                        <span class="small muted">Ceiling TLP:{{ row.ceiling }}, {{ row.omitted_above_ceiling }} left out, {{ plural(row.citations_withheld, 'Citation') }} withheld</span>
                        <span class="small muted grow"><Time :at="row.requested_at" suffix /> · <Author :username="row.exported_by" /></span>
                    </li>
                </ul>
                <template v-if="reports.can_generate">
                    <hr class="divider" />
                    <div class="row row--wrap gen-row">
                        <Field v-slot="{ id }" label="Export Ceiling">
                            <select :id="id" v-model="ceiling" class="select w-auto">
                                <option v-for="tlp in reports.ceilings" :key="tlp" :value="tlp">TLP:{{ tlp }}{{ tlp === reports.default_ceiling ? ' (Incident default)' : '' }}</option>
                            </select>
                        </Field>
                        <Btn icon="plus" :disabled="busy" @click="selecting = true">Generate new draft</Btn>
                        <span class="small muted">A new draft is built from the current records; records above the ceiling are left out and counted.</span>
                    </div>
                </template>
            </Panel>
            <ReportSelection v-if="selecting" :base="base" :ceiling="ceiling" :busy="busy" @generate="generate" @cancel="selecting = false" />
            <article class="panel" aria-label="Report body">
                <div class="panel-head"><h2>Incident Report: {{ content.incident_title }}</h2><span class="markings"><MarkingBadge kind="TLP" :value="content.banner" /></span></div>
                <div class="panel-body prose">
                    <p class="small muted">{{ content.incident_code }} · {{ incidentStatus[content.incident_status].label }} · Approved by: {{ report.approved_by ?? 'pending Lead' }}<template v-if="report.approved_at"> (<Time :at="report.approved_at" suffix />)</template></p>
                    <h3>Summary</h3>
                    <Markdown :html="html.summary_html" /><p v-if="content.summary_footnotes.length > 0">Sources:<sup v-for="n in content.summary_footnotes" :key="`s${n}`"><a :id="`r-s${n}`" :href="`#fn${n}`">{{ n }}</a></sup></p>
                    <h3>Findings</h3>
                    <p v-if="content.findings.length === 0" class="muted">No Finding is accepted and Supported yet.</p>
                    <div v-for="finding in content.findings" :key="finding.code" class="statement">
                        <p><a class="code" :href="pathFor(incident.code, finding.code)">{{ finding.code }}</a> {{ finding.text }}<sup v-for="n in finding.footnotes" :key="n"><a :href="`#fn${n}`">{{ n }}</a></sup></p>
                        <Markdown v-if="finding.detail !== ''" :html="detailHtml(finding.code)" />
                    </div>
                    <h3>Timeline of accepted Events</h3>
                    <p v-if="split.events.length === 0" class="muted">No Event is accepted and Supported yet.</p>
                    <DataTable v-else :caption="`Accepted Events in ${report.code}`">
                        <template #head><tr><th scope="col">Time (UTC)</th><th scope="col">Event</th><th scope="col">Title</th><th scope="col">Citations</th></tr></template>
                        <tr v-for="event in split.events" :key="event.code">
                            <td class="nowrap"><Time v-if="event.time" :at="event.time" /></td>
                            <td><a class="code" :href="pathFor(incident.code, event.code)">{{ event.code }}</a></td>
                            <td class="wrap"><b>{{ event.title }}</b><span v-if="event.context !== ''" class="detail">{{ event.context }}</span><Markdown v-if="event.detail !== ''" :html="detailHtml(event.code)" /></td>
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
                            <Badge :tone="row.status === 'approved' ? 'ok' : 'warn'" :icon="row.status === 'approved' ? 'check' : 'pencil'">{{ capitalise(row.status) }}</Badge>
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
    <ConflictDialog
        v-if="approveConflict && report"
        open
        noun="Report"
        :code="report.code"
        :fields="approveFields"
        :base="{ status: report.status, approved_by: report.approved_by }"
        :mine="{ status: 'approved', approved_by: null }"
        :current="{ status: approveConflict.status, approved_by: approveConflict.approved_by }"
        :base-version="report.version"
        :current-version="approveConflict.version"
        :current-by="approveConflict.approved_by ?? undefined"
        :current-at="approveConflict.approved_at ?? undefined"
        @reapply="(_, version) => { approveConflict = null; void approve(version); }"
        @keep="approveConflict = null; router.reload()"
        @close="approveConflict = null"
    />
</template>

<style scoped>
.split { display: grid; grid-template-columns: minmax(0, 1fr) var(--aside-w); gap: 24px; align-items: start; }
.aside { position: sticky; top: 76px; display: flex; flex-direction: column; gap: 16px; }
.gen { justify-content: center; align-items: flex-end; margin-top: 12px; text-align: left; }
.gen-row { align-items: flex-end; }
.gen :deep(.btn .icon), .gen-row :deep(.btn .icon) { width: 16px; height: 16px; color: inherit; }
.exports { list-style: none; margin: 12px 0 0; padding: 0; display: flex; flex-direction: column; gap: 8px; }
.sub { display: block; }
.statement + .statement { margin-top: 8px; }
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
