<script setup lang="ts">
import { computed, ref } from 'vue';
import ExportHistory from '@/components/exports/ExportHistory.vue';
import { bundleRow, countsOf, type ExportRow, type ExportType, historyOf, stixRow, TYPE_LABELS } from '@/components/exports/rows';
import { useJobPolling } from '@/components/exports/useJobs';
import CeilingPicker from '@/components/markings/CeilingPicker.vue';
import type { Tlp } from '@/components/markings/markings';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api } from '@/lib/api';
import { errorMessage, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ exports: App.Data.ExportsPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);

const rows = ref<ExportRow[]>(historyOf(code.value, props.exports));
const ceiling = ref<Tlp>(props.exports.default_ceiling);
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

const polling = useJobPolling(rows, (next) => {
    if (next.type === 'stix' && next.status === 'succeeded') {
        ready.value = next;
    }
});

async function start(type: 'stix' | 'bundle'): Promise<void> {
    failure.value = '';
    busy.value = type;
    try {
        if (type === 'stix') {
            const job = await api.post<App.Data.StixExportData>(`/api/incidents/${code.value}/stix-exports`, { ceiling: ceiling.value, name_individuals: nameIndividuals.value });
            rows.value.unshift(stixRow(code.value, job));
            polling.start();
        } else {
            const job = await api.post<App.Data.BundleExportData>(`/api/incidents/${code.value}/bundle-exports`);
            rows.value.unshift(bundleRow(code.value, job));
            polling.start();
        }
    } catch (error) {
        failure.value = errorMessage(error);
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

    <div class="grid-2 panels-equal top mb-0">
        <Panel title="STIX 2.1 export">
            <template #head><Badge tone="info" icon="eye">Viewer and above</Badge></template>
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

    <Alert v-if="failure || polling.failed.value" tone="bad" role="alert" class="mb-20"><p>{{ failure || polling.failed.value }}</p></Alert>
    <Alert v-if="ready" tone="ok" role="status" class="mb-20">
        <p>
            <b>STIX export ready: {{ plural(ready.leftOut ?? 0, 'record') }} left out, {{ plural(ready.withheld ?? 0, 'Citation') }} withheld.</b>
            Records above TLP:{{ ready.ceiling }} were counted, not written. Citations of Restricted Evidence were dropped.
        </p>
        <template #action><Btn size="sm" icon="download" download :href="`${ready.url}/download`">Download</Btn></template>
    </Alert>

    <div class="section-title"><h2>Export history</h2></div>
    <EmptyState v-if="rows.length === 0" icon="export" title="No exports yet" :level="3">Nothing has been exported from {{ code }}. Exports you start above appear here.</EmptyState>
    <template v-else>
        <div class="toolbar"><Segmented v-model="filter" :options="options" label="Export type" /></div>
        <ExportHistory v-if="shown.length > 0" :rows="shown" :caption="`Export history of ${code}`" />
        <p v-else class="muted">No exports of this type yet.</p>
    </template>
</template>

<style scoped>
.top {
    margin-bottom: 24px;
    align-items: stretch;
}
.gap {
    margin-bottom: 20px;
}
.off {
    opacity: 0.6;
    cursor: not-allowed;
}
</style>
