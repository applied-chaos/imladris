<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ImportRollbackDialog from '@/components/imports/ImportRollbackDialog.vue';
import PushBundleDialog from '@/components/imports/PushBundleDialog.vue';
import LiveSlot from '@/components/incidents/LiveSlot.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Stat from '@/components/ui/Stat.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import StatsStrip from '@/components/ui/StatsStrip.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { formatUtc, plural } from '@/lib/format';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ imports: App.Data.ImportsPageData }>();

const LIMIT = 50;
const incident = computed(
    () => (usePage().props.incident as App.Data.IncidentContextData).incident.code,
);
const base = computed(() => `/api/incidents/${incident.value}/imports`);
const selected = computed(() => props.imports.selected);
const jobState = (batch: App.Data.ImportData) =>
    batch.rolled_back_at === null ? batch.status : ('rolled_back' as const);
const typeLabel = (name: string): string =>
    name
        .split('_')
        .map((w, i) => (i === 0 ? w.charAt(0).toUpperCase() + w.slice(1) : w))
        .join(' ');

const type = ref('all');
const reviewState = ref('');
const warningsOnly = ref(false);
const offset = ref(0);
const records = ref<App.Data.ImportRecordsData>({ total: 0, items: [] });
const recordsError = ref<string | null>(null);
const loading = ref(false);
const pushing = ref(false);
const rolling = ref(false);
const accepting = ref(false);
const skipped = ref<App.Data.AcceptSkippedData[]>([]);

const typeOptions = computed(() => [
    { value: 'all', label: 'All', count: selected.value?.records ?? 0 },
    ...(selected.value?.counts ?? []).map((c) => ({
        value: c.type,
        label: typeLabel(c.type),
        count: c.records,
    })),
]);
const proposed = computed(() =>
    (selected.value?.counts ?? []).reduce((sum, c) => sum + c.review.proposed, 0),
);
const finished = computed(() => selected.value?.status === 'succeeded');
const live = computed(
    () => selected.value?.status === 'queued' || selected.value?.status === 'running',
);
const anyLive = computed(() =>
    props.imports.imports.some((b) => b.status === 'queued' || b.status === 'running'),
);

async function loadRecords(): Promise<void> {
    const batch = selected.value;
    if (batch === null || !finished.value) {
        records.value = { total: 0, items: [] };
        return;
    }
    const query = new URLSearchParams({ limit: String(LIMIT), offset: String(offset.value) });
    if (type.value !== 'all') query.set('type', type.value);
    if (reviewState.value !== '') query.set('review_state', reviewState.value);
    if (warningsOnly.value) query.set('warnings_only', '1');
    loading.value = true;
    try {
        records.value = await api.get(`${base.value}/${batch.code}/records?${query}`);
        recordsError.value = null;
    } catch (error) {
        recordsError.value = error instanceof Error ? error.message : 'The records did not load.';
    } finally {
        loading.value = false;
    }
}

function reload(): void {
    router.reload({ only: ['imports', 'incident'], onSuccess: () => void loadRecords() });
}

watch([type, reviewState, warningsOnly], () => {
    offset.value = 0;
    void loadRecords();
});
watch(offset, () => void loadRecords());
watch(
    () => [selected.value?.code, selected.value?.status, selected.value?.rolled_back_at],
    () => {
        offset.value = 0;
        void loadRecords();
    },
);

let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    void loadRecords();
    timer = setInterval(() => {
        if (anyLive.value) {
            router.reload({ only: ['imports', 'incident'] });
        }
    }, 3000);
});
onBeforeUnmount(() => clearInterval(timer));

async function accept(): Promise<void> {
    const batch = selected.value;
    if (batch === null) return;
    accepting.value = true;
    skipped.value = [];
    try {
        const result = await api.post<App.Data.AcceptImportData>(
            `${base.value}/${batch.code}/accept`,
        );
        skipped.value = result.skipped;
        toast(`${plural(result.accepted.length, 'claim')} accepted.`);
    } catch (error) {
        toast(error instanceof Error ? error.message : 'Nothing was accepted.', 'bad');
    } finally {
        accepting.value = false;
    }
    reload();
}

async function restore(row: App.Data.ImportRecordData): Promise<void> {
    const batch = selected.value;
    if (batch === null) return;
    try {
        await api.post(`${base.value}/${batch.code}/records/${row.code}/restore`);
        toast(`${row.code} was restored.`);
    } catch (error) {
        toast(error instanceof ApiError ? error.message : 'The record was not restored.', 'bad');
    }
    void loadRecords();
}

function rolledBack(): void {
    rolling.value = false;
    toast(`${selected.value?.code} was rolled back.`);
    reload();
}

function pushed(code: string): void {
    pushing.value = false;
    router.visit(`/incidents/${incident.value}/imports/${code}`);
}

function sourceNote(batch: App.Data.ImportData): string | null {
    if (batch.rolled_back_at !== null) {
        return `Rolled back ${formatUtc(batch.rolled_back_at)} UTC by ${batch.rolled_back_by ?? 'unknown'}`;
    }
    if (batch.status === 'queued') return 'Stored and queued, validation runs in the RunImport job';
    if (batch.status === 'failed') return plural(batch.problems.length, 'problem');
    return batch.parser === null ? null : `${batch.parser.name} ${batch.parser.version}`;
}
</script>

<template>
    <PageHeader :crumbs="[{ label: incident, href: `/incidents/${incident}` }, { label: 'Imports' }]">
        <template #title>
            <h1>Imports</h1>
            <div class="page-meta">
                <span>The Import Bundle is the only bulk contract</span>
                <span class="sep"></span>
                <span>Schema v2.0</span>
                <a href="/api/import-bundle/schema">View schema</a>
            </div>
        </template>
        <template #actions>
            <Btn v-if="imports.can_push" icon="upload" @click="pushing = true">Push bundle</Btn>
        </template>
    </PageHeader>

    <LiveSlot />

    <EmptyState v-if="imports.imports.length === 0" title="No Imports yet" icon="import">
        Push an Import Bundle, or run a parser from the CLI, to load records in bulk.
    </EmptyState>
    <div v-else style="margin-bottom: 24px">
        <DataTable :caption="`Imports of ${incident}`">
            <template #head>
                <tr>
                    <th scope="col">Import</th><th scope="col">Source</th><th scope="col">Author</th>
                    <th scope="col">Status</th><th scope="col" class="num">Records</th><th scope="col">Received</th>
                </tr>
            </template>
            <tr v-for="batch in imports.imports" :key="batch.code" :class="{ 'is-selected': batch.code === selected?.code }">
                <td><Link class="code" :href="`/incidents/${incident}/imports/${batch.code}`" :aria-current="batch.code === selected?.code ? 'true' : undefined">{{ batch.code }}</Link></td>
                <td>
                    {{ batch.source ?? 'No source' }}
                    <span v-if="sourceNote(batch)" class="sub">{{ sourceNote(batch) }}</span>
                </td>
                <td><Author :username="batch.author" /></td>
                <td><StateBadge :table="states.job" :state="jobState(batch)" /></td>
                <td class="num">{{ batch.status === 'queued' || batch.status === 'running' ? 'pending' : batch.records }}</td>
                <td class="nowrap"><Time :at="batch.received_at" suffix /></td>
            </tr>
        </DataTable>
    </div>

    <template v-if="selected">
        <div class="page-head">
            <div class="title">
                <h1><span class="code">{{ selected.code }}</span>{{ selected.source ?? 'No source' }}</h1>
                <div class="page-meta">
                    <StateBadge :table="states.job" :state="jobState(selected)" />
                    <span>Author <Author :username="selected.author" /></span>
                    <StateBadge :table="states.reviewState" :state="selected.review_state" />
                    <span>Received <Time :at="selected.received_at" suffix /></span>
                </div>
            </div>
            <div class="actions">
                <Btn v-if="imports.can_rollback && finished && selected.rolled_back_at === null" variant="danger-outline" icon="undo" @click="rolling = true">Roll back</Btn>
                <Btn v-if="imports.can_accept && finished && selected.rolled_back_at === null && proposed > 0" variant="primary" icon="s-accepted" :disabled="accepting" @click="accept">Accept proposed claims</Btn>
            </div>
        </div>

        <Alert v-if="selected.status === 'failed'" tone="bad" role="alert">
            <p><b>The bundle was refused and nothing was stored.</b></p>
            <ul><li v-for="problem in selected.problems" :key="problem">{{ problem }}</li></ul>
        </Alert>
        <Alert v-else-if="live" tone="info" role="status">
            <p><b>{{ selected.status === 'queued' ? 'Queued.' : 'Running.' }}</b> This page refreshes until the job finishes.</p>
        </Alert>

        <template v-if="finished">
            <StatsStrip label="Import counts">
                <Stat label="Records" :value="selected.records" :note="`bundle v${selected.bundle_version ?? '?'}, source ${selected.source ?? 'none'}`" />
                <Stat label="Created" :value="selected.created" :note="`${proposed} proposed`" />
                <Stat label="Matched" :value="selected.matched" note="already in the Incident, left alone" />
                <Stat label="Refused" :value="0" note="any refusal fails the whole bundle" />
            </StatsStrip>

            <Alert v-if="selected.author_kind === 'agent'" tone="info">
                <p><b>Agent claims stay Proposed.</b> The token belongs to {{ selected.author }}, so every record needs a person to accept it. Accepting needs Support, exactly as in the review queue.</p>
            </Alert>
            <Alert v-if="skipped.length > 0" tone="warn" role="status">
                <p><b>{{ plural(skipped.length, 'claim') }} left Proposed.</b></p>
                <ul><li v-for="row in skipped" :key="row.code"><Code :code="row.code" :incident="incident" />: {{ row.reason }}</li></ul>
            </Alert>
            <Alert v-if="selected.validation_warnings.length > 0" tone="warn">
                <p><b>{{ plural(selected.warnings, 'warning') }} while validating.</b></p>
                <ul><li v-for="w in selected.validation_warnings" :key="w.message">{{ w.message }} ({{ w.count }}, {{ typeLabel(w.type) }})</li></ul>
            </Alert>

            <div class="toolbar">
                <Segmented v-model="type" :options="typeOptions" label="Record type" />
                <label class="sr" for="rs">Review State</label>
                <select id="rs" v-model="reviewState" class="select" style="width: auto">
                    <option value="">Any Review State</option>
                    <option value="proposed">Proposed</option>
                    <option value="accepted">Accepted</option>
                    <option value="rejected">Rejected</option>
                </select>
                <button class="filter-chip" :class="{ 'is-set': warningsOnly }" type="button" :aria-pressed="warningsOnly" @click="warningsOnly = !warningsOnly">Warnings only</button>
            </div>
            <Alert v-if="recordsError" tone="bad" role="alert"><p>{{ recordsError }}</p></Alert>
            <DataTable :caption="`Records of ${selected.code}`">
                <template #head>
                    <tr>
                        <th scope="col">Type</th><th scope="col">Record</th><th scope="col">Code</th>
                        <th scope="col">Outcome</th><th scope="col">Review State</th><th scope="col">Warnings</th>
                        <th v-if="imports.can_restore" scope="col"><span class="sr">Actions</span></th>
                    </tr>
                </template>
                <tr v-for="row in records.items" :key="row.code">
                    <td>{{ typeLabel(row.type) }}</td>
                    <td class="wrap">{{ row.record }}</td>
                    <td><Code :code="row.code" :incident="incident" /></td>
                    <td>
                        <Badge v-if="row.tombstoned" icon="undo">Rolled back</Badge>
                        <Badge v-else-if="row.outcome === 'created'" tone="ok" icon="plus">Created</Badge>
                        <Badge v-else icon="link">Matched</Badge>
                    </td>
                    <td><StateBadge :table="states.reviewState" :state="row.review_state" /></td>
                    <td class="wrap"><span v-if="row.warnings.length === 0" class="muted">none</span><template v-else>{{ row.warnings.join('; ') }}</template></td>
                    <td v-if="imports.can_restore"><Btn v-if="row.tombstoned" size="sm" icon="undo" @click="restore(row)">Restore<span class="sr"> {{ row.code }}</span></Btn></td>
                </tr>
                <tr v-if="records.items.length === 0">
                    <td :colspan="imports.can_restore ? 7 : 6" class="muted">{{ loading ? 'Loading records' : 'No records match' }}</td>
                </tr>
                <template #foot>
                    <Pagination :offset="offset" :limit="LIMIT" :total="records.total" @page="(o: number) => (offset = o)" />
                </template>
            </DataTable>
        </template>
    </template>

    <PushBundleDialog :open="pushing" :base="base" @close="pushing = false" @pushed="pushed" />
    <ImportRollbackDialog v-if="selected" :open="rolling" :base="base" :code="selected.code" :incident="incident" @close="rolling = false" @done="rolledBack" />
</template>
