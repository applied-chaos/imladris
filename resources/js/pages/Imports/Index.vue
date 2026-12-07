<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PushBundleDialog from '@/components/imports/PushBundleDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ListPager from '@/components/ui/ListPager.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { formatUtc, plural } from '@/lib/format';
import { recallList, rememberList } from '@/lib/listMemory';
import { usePolling } from '@/lib/polling';
import { useIncident } from '@/lib/shared';
import { useListShortcuts } from '@/lib/shortcuts';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ list: App.Data.ImportListPageData }>();

const incidentData = useIncident();
const incident = computed(() => incidentData.value.code);
const base = computed(() => `/api/incidents/${incident.value}/imports`);
const listUrl = computed(() => `/incidents/${incident.value}/imports`);
const pushing = ref(false);

const jobState = (batch: App.Data.ImportData) =>
    batch.rolled_back_at === null ? batch.status : ('rolled_back' as const);

const statuses = [
    { value: 'queued', label: 'Queued' },
    { value: 'running', label: 'Running' },
    { value: 'succeeded', label: 'Succeeded' },
    { value: 'failed', label: 'Failed' },
    { value: 'rolled_back', label: 'Rolled back' },
] as const;
const total = computed(() => Object.values(props.list.counts).reduce((sum, n) => sum + n, 0));
const statusOptions = computed(() => [
    { value: 'all', label: 'All', count: total.value },
    ...statuses
        .filter((s) => (props.list.counts[s.value] ?? 0) > 0 || props.list.status === s.value)
        .map((s) => ({ ...s, count: props.list.counts[s.value] ?? 0 })),
]);
const status = computed({
    get: () => props.list.status,
    set: (value: string) =>
        router.get(listUrl.value, value === 'all' ? {} : { status: value }, { preserveState: true, preserveScroll: true, replace: true }),
});

const anyLive = computed(() => (props.list.counts.queued ?? 0) + (props.list.counts.running ?? 0) > 0);
const poll = usePolling(
    async () => {
        await new Promise<void>((resolve) => router.reload({ only: ['list', 'incident'], onFinish: () => resolve() }));
        return !anyLive.value;
    },
    { intervalMs: 3000, maxTries: 200 },
);
watch(anyLive, (live) => (live ? poll.start() : poll.stop()), { immediate: true });

const memoryKey = computed(() => `imports:${incident.value}`);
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

function pushed(code: string): void {
    pushing.value = false;
    router.visit(`${listUrl.value}/${code}`);
}

const reviewed = (batch: App.Data.ImportData) => batch.review.accepted + batch.review.proposed + batch.review.rejected;
const percentAccepted = (batch: App.Data.ImportData) =>
    reviewed(batch) === 0 ? 0 : Math.floor((batch.review.accepted / reviewed(batch)) * 100);

function sourceNote(batch: App.Data.ImportData): string | null {
    if (batch.rolled_back_at !== null) {
        return `Rolled back ${formatUtc(batch.rolled_back_at)} UTC by ${batch.rolled_back_by ?? 'unknown'}`;
    }
    if (batch.status === 'queued') return 'Stored and queued, validation runs in the RunImport job';
    if (batch.status === 'failed') return plural(batch.problems.length, 'problem');
    return batch.parser === null ? null : `${batch.parser.name} ${batch.parser.version}`;
}

const keys = useListShortcuts();
</script>

<template>
    <PageHeader title="Imports">
        <template #meta>
            <span>The Import Bundle is the only bulk contract</span>
            <span class="sep"></span>
            <span>Schema v2.0</span>
            <a href="/api/import-bundle/schema">View schema</a>
        </template>
        <template #actions>
            <Btn v-if="list.can_push" icon="upload" @click="pushing = true">Push bundle</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <EmptyState v-if="total === 0" title="No Imports yet" icon="import">
        Upload an Import Bundle (JSON or NDJSON) with Push bundle. To make one from a log or export, run a parser from the CLI first.
    </EmptyState>
    <template v-else>
        <div class="toolbar">
            <Segmented v-model="status" :options="statusOptions" label="Import status" />
        </div>
        <DataTable :caption="`Imports of ${incident}`">
            <template #head>
                <tr>
                    <th scope="col">Import</th><th scope="col">Source</th><th scope="col">Author</th>
                    <th scope="col">Status</th><th scope="col" class="num">Records</th><th scope="col">Review</th><th scope="col">Received</th>
                </tr>
            </template>
            <tr v-for="batch in list.imports" :key="batch.code" v-bind="keys.row(batch.code)">
                <td><Link class="code" :href="`${listUrl}/${batch.code}`">{{ batch.code }}</Link></td>
                <td>
                    {{ batch.source ?? 'No source' }}
                    <span v-if="sourceNote(batch)" class="sub">{{ sourceNote(batch) }}</span>
                </td>
                <td><Author :username="batch.author" /></td>
                <td><StateBadge :table="states.job" :state="jobState(batch)" /></td>
                <td class="num">{{ batch.status === 'queued' || batch.status === 'running' ? 'pending' : batch.records }}</td>
                <td>
                    <template v-if="batch.status !== 'succeeded'"><span class="muted">None</span></template>
                    <template v-else-if="batch.rolled_back_at !== null">{{ batch.rolled_back }} rolled back</template>
                    <template v-else>
                        <div class="progress progress--ok" role="img" :aria-label="`${batch.review.accepted} of ${reviewed(batch)} accepted`">
                            <i :style="{ width: `${percentAccepted(batch)}%` }"></i>
                        </div>
                        <span class="sub">{{ batch.review.accepted }} accepted, {{ batch.review.proposed }} proposed, {{ batch.review.rejected }} rejected</span>
                    </template>
                </td>
                <td class="nowrap"><Time :at="batch.received_at" suffix /></td>
            </tr>
            <tr v-if="list.imports.length === 0">
                <td colspan="7" class="muted">No Imports match</td>
            </tr>
        </DataTable>
        <ListPager v-if="list.imports.length > 0" :page="list" />
    </template>

    <PushBundleDialog :open="pushing" :base="base" @close="pushing = false" @pushed="pushed" />
</template>
