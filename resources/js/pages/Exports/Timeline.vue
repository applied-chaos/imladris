<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ExportHistory from '@/components/exports/ExportHistory.vue';
import { type ExportRow, timelineRow } from '@/components/exports/rows';
import { useJobPolling } from '@/components/exports/useJobs';
import CeilingPicker from '@/components/markings/CeilingPicker.vue';
import type { Tlp } from '@/components/markings/markings';
import { exportFilter, filterQuery, filterTerms, queryString } from '@/components/timeline/query';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { errorMessage, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ timeline: App.Data.TimelineExportPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);

type Format = App.Timeline.ExportFormat;
const formats: { value: Format; title: string; hint: string }[] = [
    { value: 'pdf', title: 'PDF', hint: 'Printable Timeline with Citation footnotes' },
    { value: 'csv', title: 'CSV', hint: 'One row per Event, formulas defused' },
    { value: 'json', title: 'JSON', hint: 'Events with links and Citations' },
    { value: 'stix', title: 'STIX 2.1 bundle', hint: 'Accepted, Supported records only, application/stix+json' },
];
const format = ref<Format>('pdf');
const ceiling = ref<Tlp>(props.timeline.default_ceiling);
const rows = ref<ExportRow[]>(props.timeline.exports.map((e) => timelineRow(code.value, e)));
const failure = ref('');
const busy = ref(false);
const ready = ref<ExportRow | null>(null);

const filter = computed(() => exportFilter(props.timeline.filters));
const chips = computed(() => filterTerms(filter.value));
const page = usePage();
/** Back to the Timeline with the same filter and columns. */
const timelineHref = computed(() => {
    const columns = new URLSearchParams(page.url.split('?')[1] ?? '').getAll('columns[]');
    return `${incidentPath(code.value, 'timeline')}${queryString(filterQuery(filter.value, columns))}`;
});

const polling = useJobPolling(rows, (next) => {
    if (ready.value?.key === next.key) {
        ready.value = next;
    }
});

async function start(): Promise<void> {
    failure.value = '';
    busy.value = true;
    try {
        const job = await api.post<App.Data.TimelineExportData>(`/api/incidents/${code.value}/timeline/exports`, { format: format.value, ceiling: ceiling.value, filters: props.timeline.filters });
        const row = timelineRow(code.value, job);
        rows.value.unshift(row);
        ready.value = row;
        polling.start();
    } catch (error) {
        failure.value = errorMessage(error);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Timeline', href: timelineHref }, { label: 'Export' }]" title="Export Timeline">
        <template #meta>
            <span>{{ code }}</span>
            <span class="sep" />
            <span>Exports the Events matched by the current filter</span>
        </template>
    </PageHeader>

    <Panel title="New export" class="mb-20">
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
                    <Link class="small" :href="timelineHref">Change filter</Link>
                </div>
            </div>
        </div>
        <template #foot>
            <span class="small muted grow">Clock Skew is applied to times; recorded times stay in the file.</span>
            <Btn variant="primary" icon="export" :disabled="busy" @click="start">Export Timeline</Btn>
        </template>
    </Panel>

    <Alert v-if="failure || polling.failed.value" tone="bad" role="alert" class="mb-20"><p>{{ failure || polling.failed.value }}</p></Alert>
    <Alert v-if="ready && ready.status === 'succeeded'" tone="ok" role="status" class="mb-20">
        <p>
            <b>Export ready: {{ ready.objects }}, {{ plural(ready.leftOut ?? 0, 'record') }} left out above TLP:{{ ready.ceiling }}</b>
            (Restricted Evidence is never exported). The file SHA-256 is recorded in the audit log.
        </p>
        <template #action><Btn size="sm" icon="download" download :href="`${ready.url}/download`">Download</Btn></template>
    </Alert>

    <div class="section-title"><h2>Export jobs</h2></div>
    <ExportHistory v-if="rows.length > 0" :rows="rows" :caption="`Timeline export jobs for ${code}`" compact />
    <p v-else class="muted">No Timeline export has been requested for {{ code }}.</p>
</template>

<style scoped>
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
