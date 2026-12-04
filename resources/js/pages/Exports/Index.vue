<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ExportHistory from '@/components/exports/ExportHistory.vue';
import { bundleRow, countsOf, type ExportRow, type ExportType, historyOf, rebuild, stixRow, TYPE_LABELS } from '@/components/exports/rows';
import { useJobPolling } from '@/components/exports/useJobs';
import CeilingPicker from '@/components/markings/CeilingPicker.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { plural } from '@/lib/format';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ exports: App.Data.ExportsPageData }>();

const page = usePage();
const code = computed(() => (page.props.incident as App.Data.IncidentContextData).incident.code);

const rows = ref<ExportRow[]>(historyOf(code.value, props.exports));
const ceiling = ref<string>(props.exports.default_ceiling);
const nameIndividuals = ref(false);
const filter = ref<'all' | ExportType>('all');
const failure = ref('');
const busy = ref<'stix' | 'bundle' | null>(null);
const ready = ref<ExportRow | null>(null);

const counts = computed(() => countsOf(rows.value));
const options = computed(() => [
    { value: 'all', label: 'All', count: rows.value.length },
    ...(Object.keys(TYPE_LABELS) as ExportType[]).map((type) => ({ value: type, label: TYPE_LABELS[type], count: counts.value[type] })),
]);
const shown = computed(() => (filter.value === 'all' ? rows.value : rows.value.filter((row) => row.type === filter.value)));

function merge(row: ExportRow, job: unknown): void {
    const next = rebuild(row.type, code.value, job);
    const index = rows.value.findIndex((r) => r.key === row.key);
    rows.value.splice(index, 1, next);
    if (next.type === 'stix' && next.status === 'succeeded') {
        ready.value = next;
    }
}
useJobPolling(rows, merge);

async function start(type: 'stix' | 'bundle'): Promise<void> {
    failure.value = '';
    busy.value = type;
    try {
        if (type === 'stix') {
            const job = await api.post<App.Data.StixExportData>(`/api/incidents/${code.value}/stix-exports`, { ceiling: ceiling.value, name_individuals: nameIndividuals.value });
            rows.value.unshift(stixRow(code.value, job));
        } else {
            const job = await api.post<App.Data.BundleExportData>(`/api/incidents/${code.value}/bundle-exports`);
            rows.value.unshift(bundleRow(code.value, job));
        }
    } catch (error) {
        failure.value = error instanceof ApiError || error instanceof Error ? error.message : 'The export was not started.';
    } finally {
        busy.value = null;
    }
}
</script>

<template>
    <PageHeader title="Exports">
        <template #meta>
            <span>{{ code }}</span>
            <span class="sep" />
            <span>Exports keep working while the Incident is closed</span>
        </template>
    </PageHeader>

    <div class="grid-2 top">
        <Panel title="STIX 2.1 export">
            <template #head><span class="small muted">All people, Viewer and above</span></template>
            <div class="stack">
                <p class="small muted">Accepted claims only. Findings and Verdicts must also be Supported. Reference Data keeps its STIX ids.</p>
                <CeilingPicker v-model="ceiling" :incident-default="exports.default_ceiling" :columns="2" hint="Records above the ceiling are left out and counted. Restricted Evidence is never exported." />
                <div class="field">
                    <label class="row" :class="{ off: !exports.can_name_individuals }">
                        <input v-model="nameIndividuals" type="checkbox" :disabled="!exports.can_name_individuals" aria-describedby="ni-why" />
                        <span class="label">Name individuals</span>
                    </label>
                    <span id="ni-why" class="hint row"><Icon v-if="!exports.can_name_individuals" name="lock" size="sm" />{{ exports.can_name_individuals ? 'Authors are named instead of the organisation. Agents still export as system identities.' : 'Only a Lead can name people. Authors export as the organisation, Agents as system identities.' }}</span>
                </div>
            </div>
            <template #foot><Btn variant="primary" icon="export" :disabled="busy !== null" @click="start('stix')">Export STIX 2.1</Btn></template>
        </Panel>

        <Panel title="Import Bundle export">
            <template #head><Badge tone="info" icon="key">Lead only</Badge></template>
            <div class="stack">
                <p class="small muted">Writes the whole Incident as a v2.0 Import Bundle that another Incident can import. Evidence bytes, status Events, tombstones and Merge duplicate-of Relationships are left out.</p>
                <Alert tone="warn">
                    <p><b>No Export Ceiling applies.</b> Every record keeps its Review State and its effective TLP and PAP, and Restricted Evidence is cited by code and hash only. Share the file only as widely as the strictest marking allows.</p>
                </Alert>
                <div class="field">
                    <span class="label">Export Ceiling</span>
                    <span class="hint">Not offered. The bundle is a full copy of what the format can carry, so no record is held back for its marking.</span>
                </div>
                <Alert v-if="!exports.can_bundle" tone="info" icon="lock"><p>Only a Lead who is a person can export an Import Bundle.</p></Alert>
            </div>
            <template #foot><Btn icon="export" :disabled="!exports.can_bundle || busy !== null" @click="start('bundle')">Export Import Bundle</Btn></template>
        </Panel>
    </div>

    <Alert v-if="failure" tone="bad" role="alert" class="gap"><p>{{ failure }}</p></Alert>
    <Alert v-if="ready" tone="ok" role="status" class="gap">
        <p>
            <b>STIX export ready: {{ plural(ready.leftOut ?? 0, 'record') }} left out, {{ plural(ready.withheld ?? 0, 'Citation') }} withheld.</b>
            Records above TLP:{{ ready.ceiling }} were counted, not written. Citations of Restricted Evidence were dropped.
        </p>
        <template #action><a class="btn btn--sm" :href="`${ready.url}/download`" download><Icon name="download" />Download</a></template>
    </Alert>

    <div class="section-title"><h2>Export history</h2></div>
    <div class="toolbar"><Segmented v-model="filter" :options="options" label="Export type" /></div>
    <ExportHistory v-if="shown.length > 0" :rows="shown" :caption="`Export history of ${code}`" />
    <p v-else class="muted">Nothing has been exported from {{ code }} yet.</p>
</template>

<style scoped>
.top {
    margin-bottom: 24px;
    align-items: start;
}
.gap {
    margin-bottom: 20px;
}
.off {
    opacity: 0.6;
    cursor: not-allowed;
}
</style>
