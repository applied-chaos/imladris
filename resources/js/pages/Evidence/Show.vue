<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, shallowRef } from 'vue';
import ObservationList from '@/components/observations/ObservationList.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { type CitedRange, contentUrl, integrity, isFinal, parseRange, sensitivityLabels, stateIcons, stateLabels, stateTones } from '@/lib/evidence';
import { formatBytes } from '@/lib/format';
import { usePolling } from '@/lib/polling';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ detail: App.Data.EvidenceDetailData; observations: App.Data.ObservationPage }>();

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

type Opened = { range: CitedRange; served: string; text: string } | { error: string };
const cited = shallowRef(new URLSearchParams(window.location.search).get('range') ?? '');
const opened = shallowRef<Opened | null>(null);
const opening = shallowRef(false);

async function open(): Promise<void> {
    const range = parseRange(cited.value);
    if (range === null) {
        opened.value = { error: 'Use bytes:first-last (from 0) or lines:first-last (from 1), for example lines:10-20.' };
        return;
    }
    opening.value = true;
    try {
        const response = await fetch(contentUrl(ref.value, item.value.reference, range), { headers: { Accept: 'application/octet-stream' }, credentials: 'same-origin' });
        if (!response.ok) {
            const body: unknown = await response.json().catch(() => null);
            const message = typeof body === 'object' && body !== null && 'message' in body && typeof body.message === 'string' ? body.message : `The server answered ${response.status}.`;
            opened.value = { error: message };
            return;
        }
        opened.value = { range, served: response.headers.get('X-Evidence-Reference') ?? cited.value, text: new TextDecoder().decode(await response.arrayBuffer()) };
    } finally {
        opening.value = false;
    }
}

onMounted(() => {
    if (!isFinal(item.value.state)) {
        polling.start();
    }
    if (item.value.content_readable && cited.value !== '') {
        void open();
    }
});
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="item.original_path === null ? item.reference : `${item.reference} ${item.original_path}`" />
    <div class="stack">
        <Alert v-if="item.state === 'failed'" tone="bad" role="alert">
            <p>{{ item.failure }}</p>
            <p v-if="item.found_sha256">Found <span class="mono">{{ item.found_sha256 }}</span> ({{ item.found_size }} bytes). The staged upload is kept for inspection.</p>
        </Alert>

        <Panel title="Integrity">
            <dl class="facts">
                <dt>State</dt>
                <dd><Badge :tone="stateTones[item.state]" :icon="stateIcons[item.state]">{{ stateLabels[item.state] }}</Badge></dd>
                <dt>Check</dt>
                <dd>
                    <Badge v-if="check === 'verified'" tone="ok" icon="check">Stored bytes match the claim</Badge>
                    <Badge v-else-if="check === 'mismatch'" tone="bad">Bytes do not match the claim</Badge>
                    <Badge v-else-if="check === 'withheld'" tone="plain">Digests withheld</Badge>
                    <Badge v-else tone="plain">Not yet verified</Badge>
                </dd>
                <dt>Claimed SHA-256</dt>
                <dd v-if="item.claimed_sha256 !== null"><span class="mono">{{ item.claimed_sha256 }}</span> <CopyButton :text="item.claimed_sha256" /></dd>
                <dd v-else class="muted">Withheld: this Item is Restricted</dd>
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

        <Panel title="Content">
            <dl class="facts">
                <dt>Sensitivity</dt>
                <dd>
                    <Badge :tone="item.sensitivity === 'restricted' ? 'bad' : 'plain'">{{ sensitivityLabels[item.sensitivity] }}</Badge>
                    <span v-if="item.sensitivity === 'restricted'" class="muted"> Reading the bytes is logged.</span>
                </dd>
                <dt>Derived from</dt>
                <dd>
                    <Link v-if="item.derived_from" :href="`/incidents/${ref}/evidence/${item.derived_from}`" class="mono">{{ item.derived_from }}</Link>
                    <span v-else class="muted">An original acquisition, or a source you cannot see</span>
                </dd>
            </dl>
            <form v-if="item.content_readable" class="open" @submit.prevent="open">
                <label for="cited-range">Open a cited range</label>
                <input id="cited-range" v-model="cited" class="input mono" placeholder="lines:10-20 or bytes:0-255" autocomplete="off" spellcheck="false">
                <Btn type="submit" :disabled="opening">Open</Btn>
            </form>
            <p v-else-if="item.state === 'purged'" class="muted">An Administrator purged this Item: the bytes and description are gone; the reference and digest remain.</p>
            <p v-else-if="item.state === 'stored'" class="muted">You may see this Item's description but not read its bytes.</p>
            <p v-else class="muted">The bytes can be read once the Item is stored.</p>
            <Alert v-if="opened && 'error' in opened" tone="bad" role="alert">{{ opened.error }}</Alert>
            <template v-else-if="opened">
                <p class="muted">Showing <span class="mono">{{ opened.served }}</span></p>
                <pre class="range mono">{{ opened.text }}</pre>
            </template>
        </Panel>

        <ObservationList :page="observations" />

        <Panel title="Provenance">
            <dl class="facts">
                <dt>Source</dt><dd>{{ item.source }}</dd>
                <dt>Original path</dt><dd v-if="item.original_path !== null" class="mono">{{ item.original_path }}</dd><dd v-else class="muted">Withheld: this Item is Restricted</dd>
                <dt>Collector</dt><dd v-if="item.collector !== null">{{ item.collector }}</dd><dd v-else class="muted">Withheld</dd>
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
.open { display: flex; gap: 8px; align-items: center; margin-top: 12px; }
.open input { flex: 1; min-width: 0; }
.range { max-height: 28rem; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere; margin: 8px 0 0; }
</style>
