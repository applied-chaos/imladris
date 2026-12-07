<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onMounted, ref, useId, watch } from 'vue';
import ImportRollbackDialog from '@/components/imports/ImportRollbackDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Stat from '@/components/ui/Stat.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import StatsStrip from '@/components/ui/StatsStrip.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api } from '@/lib/api';
import { errorMessage, formatUtc, humanise, plural } from '@/lib/format';
import { recallList } from '@/lib/listMemory';
import { usePolling } from '@/lib/polling';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.ImportPageData }>();

const LIMIT = 50;
const incidentData = useIncident();
const incident = computed(() => incidentData.value.code);
const base = computed(() => `/api/incidents/${incident.value}/imports`);
const backHref = computed(() => recallList(`imports:${incident.value}`)?.url ?? `/incidents/${incident.value}/imports`);
const batch = computed(() => props.page.import);
const jobState = computed(() => (batch.value.rolled_back_at === null ? batch.value.status : ('rolled_back' as const)));
const typeLabel = humanise;
const outcomeKey = (row: App.Data.ImportRecordData): keyof typeof states.importOutcome =>
    row.tombstoned ? 'rolled_back' : row.outcome === 'created' ? 'created' : 'matched';
const reviewStateId = useId();

const type = ref('all');
const reviewState = ref('');
const warningsOnly = ref(false);
const offset = ref(0);
const records = ref<App.Data.ImportRecordsData>({ total: 0, items: [] });
const recordsError = ref<string | null>(null);
const loading = ref(false);
const rolling = ref(false);
const accepting = ref(false);
const acceptProgress = ref<string | null>(null);
const skipped = ref<App.Data.AcceptSkippedData[]>([]);

const typeOptions = computed(() => [
    { value: 'all', label: 'All', count: batch.value.records },
    ...batch.value.counts.map((c) => ({ value: c.type, label: typeLabel(c.type), count: c.records })),
]);
const proposed = computed(() => batch.value.counts.reduce((sum, c) => sum + c.review.proposed, 0));
const finished = computed(() => batch.value.status === 'succeeded');
const live = computed(() => batch.value.status === 'queued' || batch.value.status === 'running');
const open = computed(() => finished.value && batch.value.rolled_back_at === null);

async function loadRecords(): Promise<void> {
    if (!finished.value) {
        records.value = { total: 0, items: [] };
        return;
    }
    const query = new URLSearchParams({ limit: String(LIMIT), offset: String(offset.value) });
    if (type.value !== 'all') query.set('type', type.value);
    if (reviewState.value !== '') query.set('review_state', reviewState.value);
    if (warningsOnly.value) query.set('warnings_only', '1');
    loading.value = true;
    try {
        records.value = await api.get<App.Data.ImportRecordsData>(`${base.value}/${batch.value.code}/records?${query}`);
        recordsError.value = null;
    } catch (error) {
        recordsError.value = `The records did not load: ${errorMessage(error)}`;
    } finally {
        loading.value = false;
    }
}

function reload(): void {
    router.reload({ only: ['page', 'incident'], onSuccess: () => void loadRecords() });
}

watch([type, reviewState, warningsOnly], () => {
    offset.value = 0;
    void loadRecords();
});
watch(offset, () => void loadRecords());
watch(
    () => [batch.value.status, batch.value.rolled_back_at],
    () => {
        offset.value = 0;
        void loadRecords();
    },
);

const poll = usePolling(
    async () => {
        await new Promise<void>((resolve) => router.reload({ only: ['page', 'incident'], onFinish: () => resolve() }));
        return !live.value;
    },
    { intervalMs: 3000, maxTries: 200 },
);
watch(live, (running) => (running ? poll.start() : poll.stop()), { immediate: true });
onMounted(() => void loadRecords());

const ACCEPT_POLL_MS = 1500;

async function accept(): Promise<void> {
    accepting.value = true;
    skipped.value = [];
    acceptProgress.value = null;
    try {
        let run = await api.post<App.Data.AcceptImportData>(`${base.value}/${batch.value.code}/accept`);
        while (run.status === 'queued' || run.status === 'running') {
            acceptProgress.value = `${run.done} of ${run.total}`;
            await new Promise((resolve) => setTimeout(resolve, ACCEPT_POLL_MS));
            run = await api.get<App.Data.AcceptImportData>(`${base.value}/${batch.value.code}/accept`);
        }
        skipped.value = run.skipped;
        if (run.status === 'failed') {
            toast(`The accept stopped after ${run.done} of ${run.total} claims: ${run.problems.join(' ')}`, 'bad');
        } else {
            toast(`${plural(run.accepted.length, 'claim')} accepted.`);
        }
    } catch (error) {
        toast(errorMessage(error), 'bad');
    } finally {
        accepting.value = false;
        acceptProgress.value = null;
    }
    reload();
}

async function restore(row: App.Data.ImportRecordData): Promise<void> {
    try {
        await api.post(`${base.value}/${batch.value.code}/records/${row.code}/restore`);
        toast(`${row.code} was restored.`);
    } catch (error) {
        toast(errorMessage(error), 'bad');
    }
    void loadRecords();
}

function rolledBack(): void {
    rolling.value = false;
    toast(`${batch.value.code} was rolled back.`);
    reload();
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Imports', href: backHref }, { label: batch.code }]" :code="batch.code" :title="batch.source ?? 'No source'">
        <template #meta>
            <StateBadge :table="states.job" :state="jobState" />
            <span>Author <Author :username="batch.author" /></span>
            <StateBadge :table="states.reviewState" :state="batch.review_state" />
            <span>Received <Time :at="batch.received_at" suffix /></span>
            <span v-if="batch.rolled_back_at !== null">Rolled back {{ formatUtc(batch.rolled_back_at) }} UTC by {{ batch.rolled_back_by ?? 'unknown' }}</span>
        </template>
        <template #actions>
            <Btn v-if="page.can_rollback && open" variant="danger-outline" icon="undo" @click="rolling = true">Roll back</Btn>
            <Btn v-if="page.can_accept && open && proposed > 0" variant="primary" icon="s-accepted" :disabled="accepting" @click="accept">{{ acceptProgress === null ? 'Accept proposed claims' : `Accepting ${acceptProgress}` }}</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <Alert v-if="batch.status === 'failed'" tone="bad" role="alert">
        <p><b>The bundle was refused and nothing was stored.</b></p>
        <ul><li v-for="problem in batch.problems" :key="problem">{{ problem }}</li></ul>
    </Alert>
    <Alert v-else-if="live" tone="info" role="status">
        <p><b>{{ batch.status === 'queued' ? 'Queued.' : 'Running.' }}</b> This page refreshes until the job finishes.</p>
    </Alert>

    <template v-if="finished">
        <StatsStrip label="Import counts">
            <Stat label="Records" :value="batch.records" :note="`bundle v${batch.bundle_version ?? '?'}, source ${batch.source ?? 'none'}`" />
            <Stat label="Created" :value="batch.created" :note="`${proposed} proposed`" />
            <Stat label="Matched" :value="batch.matched" note="already in the Incident, left alone" />
            <Stat label="Refused" :value="0" note="any refusal fails the whole bundle" />
        </StatsStrip>

        <Alert v-if="batch.author_kind === 'agent' && proposed > 0" tone="info">
            <p><b>Agent claims stay Proposed.</b> The token belongs to {{ batch.author }}, so every record needs a person to accept it. Accepting needs Support, exactly as in the review queue.</p>
        </Alert>
        <p v-else-if="batch.author_kind === 'agent'" class="muted small" role="status">{{ batch.review.rejected === 0 ? 'All accepted.' : `None left Proposed: ${batch.review.accepted} accepted, ${batch.review.rejected} rejected.` }}</p>
        <Alert v-if="skipped.length > 0" tone="warn" role="status">
            <p><b>{{ plural(skipped.length, 'claim') }} left Proposed.</b></p>
            <ul><li v-for="row in skipped" :key="row.code"><Code :code="row.code" :incident="incident" />: {{ row.reason }}</li></ul>
        </Alert>
        <Alert v-if="batch.validation_warnings.length > 0" tone="warn">
            <p><b>{{ plural(batch.warnings, 'warning') }} while validating.</b></p>
            <ul><li v-for="w in batch.validation_warnings" :key="w.message">{{ w.message }} ({{ w.count }}, {{ typeLabel(w.type) }})</li></ul>
        </Alert>

        <div class="toolbar">
            <Segmented v-model="type" :options="typeOptions" label="Record type" />
            <label class="sr" :for="reviewStateId">Review State</label>
            <select :id="reviewStateId" v-model="reviewState" class="select w-auto">
                <option value="">Any Review State</option>
                <option value="proposed">Proposed</option>
                <option value="accepted">Accepted</option>
                <option value="rejected">Rejected</option>
            </select>
            <button class="filter-chip" :class="{ 'is-set': warningsOnly }" type="button" :aria-pressed="warningsOnly" @click="warningsOnly = !warningsOnly">Warnings only</button>
        </div>
        <Alert v-if="recordsError" tone="bad" role="alert"><p>{{ recordsError }}</p></Alert>
        <DataTable :caption="`Records of ${batch.code}`">
            <template #head>
                <tr>
                    <th scope="col">Type</th><th scope="col">Record</th><th scope="col">Code</th>
                    <th scope="col">Outcome</th><th scope="col">Review State</th><th scope="col">Warnings</th>
                    <th v-if="page.can_restore" scope="col"><span class="sr">Actions</span></th>
                </tr>
            </template>
            <tr v-for="row in records.items" :key="row.code">
                <td>{{ typeLabel(row.type) }}</td>
                <td class="wrap">{{ row.record }}</td>
                <td><Code :code="row.code" :incident="incident" /></td>
                <td><StateBadge :table="states.importOutcome" :state="outcomeKey(row)" /></td>
                <td><StateBadge :table="states.reviewState" :state="row.review_state" /></td>
                <td class="wrap"><span v-if="row.warnings.length === 0" class="muted">none</span><template v-else>{{ row.warnings.join('; ') }}</template></td>
                <td v-if="page.can_restore"><Btn v-if="row.tombstoned" size="sm" icon="undo" @click="restore(row)">Restore<span class="sr"> {{ row.code }}</span></Btn></td>
            </tr>
            <tr v-if="records.items.length === 0">
                <td :colspan="page.can_restore ? 7 : 6" class="muted">{{ loading ? 'Loading records' : 'No records match' }}</td>
            </tr>
            <template #foot>
                <Pagination :offset="offset" :limit="LIMIT" :total="records.total" @page="(o: number) => (offset = o)" />
            </template>
        </DataTable>
    </template>

    <ImportRollbackDialog :open="rolling" :base="base" :code="batch.code" :incident="incident" :can-dependents="page.can_rollback_dependents" @close="rolling = false" @done="rolledBack" />
</template>
