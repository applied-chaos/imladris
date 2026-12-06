<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ReportSelection from '@/components/lifecycle/ReportSelection.vue';
import type { Tlp } from '@/components/markings/markings';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api } from '@/lib/api';
import { capitalise, errorMessage } from '@/lib/format';
import { recallList, rememberList } from '@/lib/listMemory';
import { useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ list: App.Data.ReportListPageData }>();

const incidentData = useIncident();
const incident = computed(() => incidentData.value.code);
const base = computed(() => `/api/incidents/${incident.value}/reports`);
const listUrl = computed(() => `/incidents/${incident.value}/reports`);

const statuses = [
    { value: 'draft', label: 'Draft' },
    { value: 'approved', label: 'Approved' },
] as const;
const total = computed(() => Object.values(props.list.counts).reduce((sum, n) => sum + n, 0));
const statusOptions = computed(() => [
    { value: 'all', label: 'All', count: total.value },
    ...statuses.map((s) => ({ ...s, count: props.list.counts[s.value] ?? 0 })),
]);
const status = computed({
    get: () => props.list.status,
    set: (value: string) =>
        router.get(listUrl.value, value === 'all' ? {} : { status: value }, { preserveState: true, preserveScroll: true, replace: true }),
});

const memoryKey = computed(() => `reports:${incident.value}`);
function remember(): void {
    rememberList(memoryKey.value, window.location.pathname + window.location.search, window.scrollY);
}
onMounted(async () => {
    const memory = recallList(memoryKey.value);
    const here = window.location.pathname + window.location.search;
    if (memory !== null && memory.url === here) {
        await nextTick();
        window.scrollTo(0, memory.scroll);
    }
    remember();
    window.addEventListener('scroll', remember, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener('scroll', remember));
watch(() => props.list.status, remember);

const ceiling = ref<Tlp>(props.list.default_ceiling);
const selecting = ref(false);
const busy = ref(false);
const failure = ref('');

async function generate(body: { ceiling: string; exclude: string[]; events: App.Reports.Selection.EventsMode; finding_order: string[]; layout: App.Reports.Selection.EventsLayout }): Promise<void> {
    busy.value = true;
    failure.value = '';
    try {
        const created = await api.post<App.Data.ReportData>(base.value, body);
        toast(`${created.code} generated as a draft.`);
        router.visit(`${listUrl.value}/${created.code}`);
    } catch (error) {
        failure.value = errorMessage(error);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PageHeader title="Incident Reports">
        <template #meta>
            <span>Built from the accepted, Supported Findings and Events; a Lead approves a draft before it can be exported</span>
        </template>
    </PageHeader>

    <Alert v-if="failure" tone="bad" role="alert" class="mb-16"><p>{{ failure }}</p></Alert>

    <Panel v-if="list.can_generate" title="Generate a draft" class="mb-16">
        <div class="row row--wrap gen-row">
            <Field v-slot="{ id }" label="Export Ceiling">
                <select :id="id" v-model="ceiling" class="select w-auto">
                    <option v-for="tlp in list.ceilings" :key="tlp" :value="tlp">TLP:{{ tlp }}{{ tlp === list.default_ceiling ? ' (Incident default)' : '' }}</option>
                </select>
            </Field>
            <Btn variant="primary" icon="plus" :disabled="busy" @click="selecting = true">Generate draft</Btn>
            <span class="small muted">A draft is built from the current records; records above the ceiling are left out and counted.</span>
        </div>
    </Panel>
    <ReportSelection v-if="selecting" :base="base" :ceiling="ceiling" :busy="busy" @generate="generate" @cancel="selecting = false" />

    <EmptyState v-if="total === 0" title="No Report yet" icon="report">
        A Report is built from the accepted, Supported Findings and Events. Generate a draft, then a Lead approves it so it can be exported.
    </EmptyState>
    <template v-else>
        <div class="toolbar">
            <Segmented v-model="status" :options="statusOptions" label="Report status" />
        </div>
        <DataTable :caption="`Reports of ${incident}`">
            <template #head>
                <tr>
                    <th scope="col">Report</th><th scope="col">Status</th><th scope="col">Highest TLP</th>
                    <th scope="col" class="num">Findings</th><th scope="col" class="num">Events</th><th scope="col">Generated</th><th scope="col">Approved</th>
                </tr>
            </template>
            <tr v-for="row in list.reports" :key="row.code">
                <td><Link class="code" :href="`${listUrl}/${row.code}`">{{ row.code }}</Link></td>
                <td><Badge :tone="row.status === 'approved' ? 'ok' : 'warn'" :icon="row.status === 'approved' ? 'check' : 'pencil'">{{ capitalise(row.status) }}</Badge></td>
                <td><span class="markings"><MarkingBadge kind="TLP" :value="row.banner" /></span></td>
                <td class="num">{{ row.finding_count }}</td>
                <td class="num">{{ row.event_count }}</td>
                <td class="nowrap"><Time :at="row.generated_at" suffix /><span class="sub"><Author :username="row.generated_by" /></span></td>
                <td class="nowrap">
                    <template v-if="row.approved_at !== null"><Time :at="row.approved_at" suffix /><span v-if="row.approved_by" class="sub"><Author :username="row.approved_by" /></span></template>
                    <span v-else class="muted">Pending Lead</span>
                </td>
            </tr>
            <tr v-if="list.reports.length === 0">
                <td colspan="7" class="muted">No Reports match</td>
            </tr>
        </DataTable>
    </template>
</template>

<style scoped>
.gen-row { align-items: flex-end; }
.gen-row :deep(.btn .icon) { width: 16px; height: 16px; color: inherit; }
.sub { display: block; }
</style>
