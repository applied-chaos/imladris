<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { isFinal, registerCommand, sensitivityLabels, shortDigest, stateIcons, stateLabels, stateTones } from '@/lib/evidence';
import { formatBytes } from '@/lib/format';
import { usePolling } from '@/lib/polling';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ evidence: App.Data.EvidenceListData }>();

const incident = computed(() => props.evidence.incident);
const canRegister = computed(() => incident.value.capabilities.includes('evidence.register'));
const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Evidence' }]);

const polling = usePolling(async () => {
    router.reload({ only: ['evidence'] });
    return props.evidence.items.every((item) => isFinal(item.state));
}, { intervalMs: 3000 });
onMounted(() => {
    if (!props.evidence.items.every((item) => isFinal(item.state))) {
        polling.start();
    }
});
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Evidence for ${incident.reference}`" />
    <div class="stack">
        <Panel title="Evidence Items" :count="evidence.items.length" bare>
            <DataTable v-if="evidence.items.length > 0" caption="Evidence Items on this Incident">
                <template #head>
                    <tr>
                        <th scope="col">Reference</th><th scope="col">Source</th><th scope="col">Original path</th><th scope="col">State</th><th scope="col">Access</th>
                        <th scope="col">Claimed SHA-256</th><th scope="col">Stored SHA-256</th><th scope="col" class="num">Size</th>
                        <th scope="col">Acquired (UTC)</th><th scope="col">Registered by</th>
                    </tr>
                </template>
                <tr v-for="item in evidence.items" :key="item.id">
                    <td><Link :href="`/incidents/${incident.reference}/evidence/${item.reference}`" class="mono">{{ item.reference }}</Link></td>
                    <td>{{ item.source }}</td>
                    <td class="mono">{{ item.original_path ?? 'Withheld' }}</td>
                    <td><Badge :tone="stateTones[item.state]" :icon="stateIcons[item.state]">{{ stateLabels[item.state] }}</Badge></td>
                    <td>
                        <Badge :tone="item.sensitivity === 'restricted' ? 'bad' : 'plain'">{{ sensitivityLabels[item.sensitivity] }}</Badge>
                        <Link v-if="item.derived_from" :href="`/incidents/${incident.reference}/evidence/${item.derived_from}`" class="mono share">from {{ item.derived_from }}</Link>
                    </td>
                    <td class="mono" :title="item.claimed_sha256 ?? undefined">{{ shortDigest(item.claimed_sha256) }}</td>
                    <td class="mono" :title="item.stored_sha256 ?? undefined">{{ shortDigest(item.stored_sha256) }}</td>
                    <td class="num nowrap">{{ formatBytes(item.claimed_size) }}</td>
                    <td class="nowrap"><Time :at="item.acquired_at" /></td>
                    <td>{{ item.registered_by }}</td>
                </tr>
            </DataTable>
            <EmptyState v-else title="No Evidence yet" icon="evidence">
                <p v-if="canRegister">Register an acquisition from a terminal: <code>{{ registerCommand(incident.reference) }}</code> <CopyButton :text="registerCommand(incident.reference)" /></p>
                <p v-else>Nothing has been registered on this Incident.</p>
            </EmptyState>
            <template v-if="evidence.truncated || (canRegister && evidence.items.length > 0)" #foot>
                <p v-if="evidence.truncated" class="muted">Showing the first {{ evidence.items.length }} Items.</p>
                <p v-else-if="canRegister && evidence.items.length > 0" class="muted">Register more with <code>{{ registerCommand(incident.reference) }}</code> <CopyButton :text="registerCommand(incident.reference)" /></p>
            </template>
        </Panel>
    </div>
</template>

<style scoped>
.share { margin-left: 8px; }
</style>
