<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { integrity, isFinal, stateLabels, stateTones } from '@/lib/evidence';
import { formatBytes } from '@/lib/format';
import { usePolling } from '@/lib/polling';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ detail: App.Data.EvidenceDetailData }>();

const item = computed(() => props.detail.item);
const ref = computed(() => props.detail.incident.reference);
const check = computed(() => integrity(item.value));
const crumbs = computed(() => [
    { label: 'Incidents', href: '/incidents' },
    { label: ref.value, href: `/incidents/${ref.value}` },
    { label: 'Evidence', href: `/incidents/${ref.value}/evidence` },
    { label: item.value.reference },
]);

const polling = usePolling(async () => {
    router.reload({ only: ['detail'] });
    return isFinal(item.value.state);
}, { intervalMs: 3000 });
onMounted(() => {
    if (!isFinal(item.value.state)) {
        polling.start();
    }
});
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`${item.reference} ${item.original_path}`" />
    <div class="stack">
        <Alert v-if="item.state === 'failed'" tone="bad" role="alert">
            <p>{{ item.failure }}</p>
            <p v-if="item.found_sha256">Found <span class="mono">{{ item.found_sha256 }}</span> ({{ item.found_size }} bytes). The staged upload is kept for inspection.</p>
        </Alert>

        <Panel title="Integrity">
            <dl class="facts">
                <dt>State</dt>
                <dd><Badge :tone="stateTones[item.state]">{{ stateLabels[item.state] }}</Badge></dd>
                <dt>Check</dt>
                <dd>
                    <Badge v-if="check === 'verified'" tone="ok" icon="check">Stored bytes match the claim</Badge>
                    <Badge v-else-if="check === 'mismatch'" tone="bad">Bytes do not match the claim</Badge>
                    <Badge v-else tone="plain">Not yet verified</Badge>
                </dd>
                <dt>Claimed SHA-256</dt>
                <dd><span class="mono">{{ item.claimed_sha256 }}</span> <CopyButton :text="item.claimed_sha256" /></dd>
                <dt>Claimed size</dt>
                <dd>{{ formatBytes(item.claimed_size) }} ({{ item.claimed_size }} bytes)</dd>
                <template v-if="item.stored_sha256">
                    <dt>Stored SHA-256</dt>
                    <dd><span class="mono">{{ item.stored_sha256 }}</span> <CopyButton :text="item.stored_sha256" /></dd>
                    <dt>Stored size</dt>
                    <dd>{{ formatBytes(item.stored_size ?? 0) }} ({{ item.stored_size }} bytes)</dd>
                </template>
                <template v-if="item.found_sha256">
                    <dt>Found SHA-256</dt>
                    <dd class="mono">{{ item.found_sha256 }}</dd>
                    <dt>Found size</dt>
                    <dd>{{ item.found_size }} bytes</dd>
                </template>
                <template v-if="item.verified_at">
                    <dt>Verified</dt>
                    <dd><Time :at="item.verified_at" suffix /></dd>
                </template>
                <dt>Same bytes as</dt>
                <dd>
                    <template v-if="item.shared_with.length > 0">
                        <Link v-for="other in item.shared_with" :key="other" :href="`/incidents/${ref}/evidence/${other}`" class="mono share">{{ other }}</Link>
                    </template>
                    <span v-else class="muted">No other Item on this Incident</span>
                </dd>
            </dl>
        </Panel>

        <Panel title="Provenance">
            <dl class="facts">
                <dt>Source</dt><dd>{{ item.source }}</dd>
                <dt>Original path</dt><dd class="mono">{{ item.original_path }}</dd>
                <dt>Collector</dt><dd>{{ item.collector }}</dd>
                <dt>Acquired</dt><dd><Time :at="item.acquired_at" suffix /></dd>
                <dt v-if="item.source_uri">Registered from</dt><dd v-if="item.source_uri" class="mono">{{ item.source_uri }}</dd>
                <dt>Registered by</dt><dd>{{ item.registered_by }} <span class="muted">at</span> <Time :at="item.registered_at" suffix /></dd>
            </dl>
        </Panel>
    </div>
</template>

<style scoped>
.facts { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: 8px 24px; margin: 0; }
.facts dt { color: var(--muted, inherit); }
.facts dd { margin: 0; overflow-wrap: anywhere; }
.share { margin-right: 12px; }
</style>
