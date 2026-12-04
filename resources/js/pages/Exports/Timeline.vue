<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ExportHistory from '@/components/exports/ExportHistory.vue';
import { type ExportRow, rebuild, timelineRow } from '@/components/exports/rows';
import { useJobPolling } from '@/components/exports/useJobs';
import CeilingPicker from '@/components/markings/CeilingPicker.vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { plural } from '@/lib/format';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ timeline: App.Data.TimelineExportPageData }>();

const page = usePage();
const code = computed(() => (page.props.incident as App.Data.IncidentContextData).incident.code);

const formats = [
    { value: 'pdf', title: 'PDF', hint: 'Printable Timeline with Citation footnotes' },
    { value: 'csv', title: 'CSV', hint: 'One row per Event, formulas defused' },
    { value: 'json', title: 'JSON', hint: 'Events with links and Citations' },
    { value: 'stix', title: 'STIX 2.1 bundle', hint: 'Accepted, Supported records only, application/stix+json' },
];
const format = ref('pdf');
const ceiling = ref<string>(props.timeline.default_ceiling);
const rows = ref<ExportRow[]>(props.timeline.exports.map((e) => timelineRow(code.value, e)));
const failure = ref('');
const busy = ref(false);
const ready = ref<ExportRow | null>(null);

const chips = computed(() =>
    Object.entries(props.timeline.filters).flatMap(([key, value]) => (Array.isArray(value) ? value : [value]).map((item) => `${key.replaceAll('_', ' ')}: ${String(item)}`)),
);

function merge(row: ExportRow, job: unknown): void {
    const next = rebuild('timeline', code.value, job);
    rows.value.splice(rows.value.findIndex((r) => r.key === row.key), 1, next);
    if (next.status === 'succeeded' && ready.value?.key === next.key) {
        ready.value = next;
    }
}
useJobPolling(rows, merge);

async function start(): Promise<void> {
    failure.value = '';
    busy.value = true;
    try {
        const job = await api.post<App.Data.TimelineExportData>(`/api/incidents/${code.value}/timeline/exports`, { format: format.value, ceiling: ceiling.value, filters: props.timeline.filters });
        const row = timelineRow(code.value, job);
        rows.value.unshift(row);
        ready.value = row;
    } catch (error) {
        failure.value = error instanceof ApiError || error instanceof Error ? error.message : 'The export was not started.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Timeline', href: incidentPath(code, 'timeline') }, { label: 'Export' }]" title="Export Timeline">
        <template #meta>
            <span>{{ code }}</span>
            <span class="sep" />
            <span>Exports the Events matched by the current filter</span>
        </template>
    </PageHeader>

    <Panel title="New export" class="gap">
        <div class="stack lg">
            <fieldset class="field plain">
                <legend class="label">Format</legend>
                <div class="grid-3 four">
                    <Choice v-for="item in formats" :key="item.value" v-model="format" name="format" :value="item.value">
                        <template #title>{{ item.title }}</template>
                        {{ item.hint }}
                    </Choice>
                </div>
            </fieldset>

            <CeilingPicker v-model="ceiling" :incident-default="timeline.default_ceiling" :columns="5" :hint="`Records above the ceiling are left out and counted. Restricted Evidence is never exported, not even its code or hash. Defaults to the Incident default, TLP:${timeline.default_ceiling}.`" />

            <div>
                <div class="label">Current filter</div>
                <div class="row row--wrap">
                    <template v-if="chips.length > 0"><span v-for="chip in chips" :key="chip" class="filter-chip is-set">{{ chip }}</span></template>
                    <span v-else class="small muted">No filter: every Event is exported.</span>
                    <a class="small" :href="incidentPath(code, 'timeline')">Change filter</a>
                </div>
            </div>
        </div>
        <template #foot>
            <span class="small muted grow">Clock Skew is applied to times; recorded times stay in the file.</span>
            <Btn variant="primary" icon="export" :disabled="busy" @click="start">Export Timeline</Btn>
        </template>
    </Panel>

    <Alert v-if="failure" tone="bad" role="alert" class="gap"><p>{{ failure }}</p></Alert>
    <Alert v-if="ready && ready.status === 'succeeded'" tone="ok" role="status" class="gap">
        <p>
            <b>Export ready: {{ ready.objects }}, {{ plural(ready.leftOut ?? 0, 'record') }} left out above TLP:{{ ready.ceiling }}</b>
            (Restricted Evidence is never exported). The file SHA-256 is recorded in the audit log.
        </p>
        <template #action><a class="btn btn--sm" :href="`${ready.url}/download`" download><Icon name="download" />Download</a></template>
    </Alert>

    <div class="section-title"><h2>Export jobs</h2></div>
    <ExportHistory v-if="rows.length > 0" :rows="rows" :caption="`Timeline export jobs for ${code}`" compact />
    <p v-else class="muted">No Timeline export has been requested for {{ code }}.</p>
</template>

<style scoped>
.gap {
    margin-bottom: 20px;
}
.plain {
    border: 0;
    padding: 0;
    margin: 0;
}
.plain legend {
    padding: 0;
    margin-bottom: 6px;
}
.four {
    grid-template-columns: repeat(4, 1fr);
}
@media (max-width: 1100px) {
    .four {
        grid-template-columns: repeat(2, 1fr);
    }
}
</style>
