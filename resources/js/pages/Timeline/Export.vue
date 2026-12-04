<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { filterQuery, kindLabel, queryString, rangeLabel } from '@/components/timeline/query';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import JobBadge from '@/components/ui/JobBadge.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { plural } from '@/lib/format';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.TimelineExportPageData }>();

const incident = computed(() => (usePage().props.incident as App.Data.IncidentContextData).incident);
const code = computed(() => incident.value.code);
const apiBase = computed(() => `/api/incidents/${code.value}/timeline/exports`);
const back = computed(() => `/incidents/${code.value}/timeline${queryString(filterQuery(props.page.filter, props.page.columns))}`);

const formats: { value: App.Timeline.ExportFormat; label: string; note: string }[] = [
    { value: 'pdf', label: 'PDF', note: 'Printable Timeline with Citation footnotes' },
    { value: 'csv', label: 'CSV', note: 'One row per Event, formulas defused' },
    { value: 'json', label: 'JSON', note: 'Events with links and Citations' },
    { value: 'stix', label: 'STIX 2.1 bundle', note: 'Accepted, Supported records only, application/stix+json' },
];
const ceilings: { value: App.Records.Tlp; note: string }[] = [
    { value: 'CLEAR', note: 'Disclosure is not limited' },
    { value: 'GREEN', note: 'Community' },
    { value: 'AMBER', note: 'Incident default' },
    { value: 'AMBER+STRICT', note: 'Organisation only' },
    { value: 'RED', note: 'Named recipients' },
];
const formatLabel = (format: string): string => formats.find((f) => f.value === format)?.label ?? format;

const format = ref<string>('pdf');
const ceiling = ref<string>(props.page.default_ceiling);
const exports = ref<App.Data.TimelineExportData[]>([...props.page.exports]);
const requested = ref<string | null>(null);
const error = ref<string | null>(null);
const sending = ref(false);

const chips = computed(() => {
    const f = props.page.filter;
    const label = (s: string): string => s.charAt(0).toUpperCase() + s.slice(1);
    return [
        f.text !== '' ? `Search: ${f.text}` : '',
        f.host.length > 0 ? `Host: ${f.host.join(', ')}` : '',
        f.user_account.length > 0 ? `User Account: ${f.user_account.join(', ')}` : '',
        f.kind !== null ? `Kind: ${kindLabel(f.kind)}` : '',
        f.attack_pattern !== '' ? `ATT&CK id: ${f.attack_pattern}` : '',
        f.review_state.length > 0 ? `Review State: ${f.review_state.map(label).join(', ')}` : '',
        f.citations !== 'all' ? `Citations: ${f.citations === 'cites' ? 'Cited' : 'Uncited'}` : '',
        f.time_from !== null || f.time_to !== null ? rangeLabel(f) : '',
    ].filter((chip) => chip !== '');
});

const ready = computed(() => exports.value.find((e) => e.id === requested.value && e.status === 'succeeded') ?? null);
const failed = computed(() => exports.value.find((e) => e.id === requested.value && e.status === 'failed') ?? null);
const busy = computed(() => exports.value.some((e) => e.status === 'queued' || e.status === 'running'));

let timer: ReturnType<typeof setInterval> | undefined;
async function refresh(): Promise<void> {
    exports.value = await api.get<App.Data.TimelineExportData[]>(apiBase.value);
    if (!busy.value) {
        clearInterval(timer);
        timer = undefined;
    }
}
function poll(): void {
    timer ??= setInterval(() => void refresh().catch(() => undefined), 1500);
}
if (busy.value) {
    poll();
}
onBeforeUnmount(() => clearInterval(timer));

async function start(): Promise<void> {
    error.value = null;
    sending.value = true;
    try {
        const job = await api.post<App.Data.TimelineExportData>(apiBase.value, {
            format: format.value,
            ceiling: ceiling.value,
            filters: props.page.filter,
            columns: props.page.columns,
        });
        requested.value = job.id;
        exports.value = [job, ...exports.value.filter((e) => e.id !== job.id)];
        poll();
    } catch (e) {
        error.value = e instanceof ApiError ? e.message : 'The export was not requested.';
    } finally {
        sending.value = false;
    }
}

async function copy(text: string): Promise<void> {
    await navigator.clipboard.writeText(text);
    toast('SHA-256 copied.');
}
const downloadUrl = (id: string): string => `${apiBase.value}/${id}/download`;
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Timeline', href: back }, { label: 'Export' }]" title="Export Timeline">
        <template #meta><span>{{ code }}</span><span class="sep"></span><span>Exports the Events matched by the current filter</span></template>
    </PageHeader>

    <Panel title="New export" style="margin-bottom: 20px">
        <form class="stack lg" @submit.prevent="start">
            <fieldset class="field" style="border: 0; padding: 0; margin: 0">
                <legend class="label" style="margin-bottom: 6px">Format</legend>
                <div class="grid-3 choices choices-4">
                    <Choice v-for="f in formats" :key="f.value" v-model="format" name="fmt" :value="f.value"><template #title>{{ f.label }}</template>{{ f.note }}</Choice>
                </div>
            </fieldset>

            <fieldset class="field" style="border: 0; padding: 0; margin: 0" aria-describedby="ceiling-hint">
                <legend class="label" style="margin-bottom: 6px">Export Ceiling</legend>
                <div class="grid-3 choices choices-5">
                    <Choice v-for="c in ceilings" :key="c.value" v-model="ceiling" name="ceil" :value="c.value">
                        <template #title><MarkingBadge kind="TLP" :value="c.value" /></template>{{ c.value === page.default_ceiling ? 'Incident default' : c.note }}
                    </Choice>
                </div>
                <span id="ceiling-hint" class="hint">Records above the ceiling are left out and counted. Restricted Evidence is never exported, not even its code or hash. Defaults to the Incident default, TLP:{{ page.default_ceiling }}.</span>
            </fieldset>

            <div>
                <div class="label" style="margin-bottom: 6px">Current filter</div>
                <div class="row row--wrap">
                    <span v-for="chip in chips" :key="chip" class="filter-chip is-set">{{ chip }}</span>
                    <span v-if="chips.length === 0" class="small muted">No filter</span>
                    <span class="small muted">{{ page.matched }} of {{ page.total }} Events match</span>
                    <a class="small" :href="back">Change filter</a>
                </div>
            </div>
            <Alert v-if="error" tone="bad" role="alert">{{ error }}</Alert>
        </form>
        <template #foot>
            <span class="small muted grow">Clock Skew is applied to times; recorded times stay in the file.</span>
            <Btn variant="primary" icon="export" :disabled="sending" @click="start">Export {{ plural(page.matched, 'Event') }}</Btn>
        </template>
    </Panel>

    <Alert v-if="ready" tone="ok" role="status" style="margin-bottom: 20px">
        <p><b>Export ready: {{ plural(ready.event_count ?? 0, 'Event') }}, {{ plural(ready.omitted_above_ceiling ?? 0, 'record') }} left out above TLP:{{ ready.ceiling }}</b> (Restricted Evidence is never exported). The file SHA-256 is recorded in the audit log.</p>
        <template #action><a class="btn btn--sm" :href="downloadUrl(ready.id)"><Icon name="download" />Download</a></template>
    </Alert>
    <Alert v-else-if="failed" tone="bad" role="alert" style="margin-bottom: 20px"><p><b>The export failed.</b> {{ failed.error }}</p></Alert>

    <div class="section-title" style="margin-top: 0"><h2>Export jobs</h2></div>
    <DataTable v-if="exports.length > 0" :caption="`Timeline export jobs for ${code}`">
        <template #head>
            <tr><th scope="col">Format</th><th scope="col">Ceiling</th><th scope="col">Status</th><th scope="col" class="num">Events</th><th scope="col" class="num">Left out</th><th scope="col">SHA-256</th><th scope="col" class="num">File</th></tr>
        </template>
        <tr v-for="e in exports" :key="e.id">
            <td>{{ formatLabel(e.format) }}<span class="sub">Requested <Time :at="e.requested_at" suffix /> by {{ e.exported_by }}</span></td>
            <td><MarkingBadge kind="TLP" :value="e.ceiling" /></td>
            <td><JobBadge :state="e.status" /><span v-if="e.error" class="sub">{{ e.error }}</span></td>
            <td class="num">{{ e.event_count }}</td>
            <td class="num">{{ e.omitted_above_ceiling }}</td>
            <td>
                <span v-if="e.sha256" class="copy"><Hash :value="e.sha256" :length="6" /><button type="button" aria-label="Copy SHA-256" @click="copy(e.sha256)"><Icon name="copy" size="sm" /></button></span>
                <span v-else class="muted">pending</span>
            </td>
            <td class="num"><a v-if="e.status === 'succeeded'" class="btn btn--sm" :href="downloadUrl(e.id)"><Icon name="download" />Download</a><Btn v-else size="sm" disabled>Download</Btn></td>
        </tr>
    </DataTable>
    <p v-else class="muted small">No exports yet.</p>
</template>

<style scoped>
.choices { gap: 12px; }
.choices-4 { grid-template-columns: repeat(4, 1fr); }
.choices-5 { grid-template-columns: repeat(5, 1fr); }
@media (max-width: 1100px) {
    .choices-4, .choices-5 { grid-template-columns: repeat(2, 1fr); }
}
</style>
