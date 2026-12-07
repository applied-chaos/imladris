<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { usePolling } from '@/lib/polling';
import * as states from '@/lib/states';
import { type NvdRun, type NvdStatus, runInFlight, runSummary } from './nvd';

const props = defineProps<{ canRefresh: boolean }>();
const emit = defineEmits<{ refreshed: [] }>();

const status = ref<NvdStatus | null>(null);
const failure = ref('');
const starting = ref(false);

async function load(): Promise<NvdStatus | null> {
    try {
        failure.value = '';
        status.value = await api.get<NvdStatus>('/api/reference-data/nvd/status');
    } catch (error) {
        failure.value = errorMessage(error);
    }
    return status.value;
}

const poll = usePolling(
    async () => {
        const loaded = await load();
        if (loaded !== null && !runInFlight(loaded.last_run)) {
            toast(loaded.last_run?.status === 'failed' ? 'NVD refresh failed.' : 'NVD Mirror refreshed.', loaded.last_run?.status === 'failed' ? 'bad' : 'ok');
            emit('refreshed');
            return true;
        }
        return false;
    },
    { intervalMs: 2000, maxTries: 1800 },
);

watch(poll.failed, (message) => {
    if (message !== null) {
        toast(message, 'bad');
    }
});

async function refresh(): Promise<void> {
    if (starting.value || !props.canRefresh) {
        return;
    }
    starting.value = true;
    try {
        const run = await api.post<NvdRun>('/api/reference-data/nvd/refresh');
        if (status.value !== null) {
            status.value = { ...status.value, last_run: run };
        }
        poll.start();
    } catch (error) {
        toast(errorMessage(error), 'bad');
    } finally {
        starting.value = false;
    }
}

onMounted(async () => {
    const loaded = await load();
    if (loaded !== null && runInFlight(loaded.last_run)) {
        poll.start();
    }
});
</script>

<template>
    <section class="ref-status mt-16 mb-20" aria-label="Reference Data sources">
        <div class="row row--wrap gap-12-20">
            <slot name="lead" />
            <span class="row gap-6 small">
                <b id="h-nvd">NVD Mirror</b>
                <template v-if="status">
                    <span>{{ status.cve_count }} CVEs</span>
                    <StateBadge v-if="status.last_run" :table="states.job" :state="status.last_run.status" />
                    <span v-else class="muted">no run yet</span>
                </template>
            </span>
            <span class="grow"></span>
            <Btn v-if="canRefresh" size="sm" icon="refresh" :disabled="starting || (status !== null && runInFlight(status.last_run))" @click="refresh">Refresh Mirror</Btn>
        </div>
        <Alert v-if="failure" tone="bad" role="alert" class="mt-8"><p>{{ failure }}</p><template #action><Btn size="sm" @click="load">Retry</Btn></template></Alert>
        <details class="ref-details">
            <summary>Details</summary>
            <div class="stack stack--sm mt-8">
                <slot name="details" />
                <p v-if="status" class="small">
                    <template v-if="status.last_run">
                        <span v-if="status.last_run.started_at" class="muted">NVD run started <Time :at="status.last_run.started_at" suffix />. </span>
                        <span v-if="runSummary(status.last_run)" :class="{ 'text-bad': status.last_run.status === 'failed' }">{{ runSummary(status.last_run) }}. </span>
                    </template>
                    {{ status.items_created }} created, {{ status.items_updated }} updated from NVD.
                </p>
                <DataTable v-if="status && status.feeds.length > 0" caption="NVD feeds">
                    <template #head>
                        <tr><th scope="col">Feed</th><th scope="col" class="num">CVEs</th><th scope="col" class="num">Last modified (UTC)</th><th scope="col" class="num">Fetched (UTC)</th><th scope="col">SHA-256</th></tr>
                    </template>
                    <tr v-for="feed in status.feeds" :key="feed.name">
                        <td><span class="code">{{ feed.name }}</span></td>
                        <td class="num">{{ feed.cve_count }}</td>
                        <td class="num"><Time v-if="feed.last_modified" :at="feed.last_modified" /></td>
                        <td class="num"><Time :at="feed.fetched_at" /></td>
                        <td><span class="hash">{{ feed.sha256.slice(0, 12) }}</span></td>
                    </tr>
                </DataTable>
                <p v-else-if="status" class="hint">The Mirror is empty. A Lead or Admin can refresh it; CVEs named before then come from the NVD API.</p>
            </div>
        </details>
    </section>
</template>

<style scoped>
.ref-status { padding: 8px 12px; border: 1px solid var(--line); border-radius: var(--r); background: var(--panel); }
.ref-details > summary { cursor: pointer; font-size: var(--t-xs); color: var(--text-3); padding-top: 4px; }
</style>
