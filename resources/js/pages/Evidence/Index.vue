<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { type EvidenceView, isFull, typeLabel } from '@/components/evidence/evidence';
import LiveSlot from '@/components/incidents/LiveSlot.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Stat from '@/components/ui/Stat.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import StatsStrip from '@/components/ui/StatsStrip.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { incidentPath } from '@/lib/codes';
import { formatBytes, formatUtc } from '@/lib/format';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.EvidenceListPageData }>();

const incident = computed(() => (usePage().props.incident as App.Data.IncidentContextData).incident);
const code = computed(() => incident.value.code);
const items = computed(() => props.page.items as EvidenceView[]);
const full = computed(() => items.value.filter(isFull));

const status = ref('all');
const type = ref('all');
const restrictedOnly = ref(false);
const query = ref('');

const pending = computed(() => full.value.filter((e) => e.status === 'pending'));
const counts = computed(() => ({
    registered: full.value.filter((e) => e.status === 'registered').length,
    pending: pending.value.length,
    failed: full.value.filter((e) => e.status === 'failed').length,
    restricted: items.value.filter((e) => !isFull(e) || e.restricted).length,
}));
const options = computed(() => [
    { value: 'all', label: 'All', count: items.value.length },
    { value: 'registered', label: 'Registered', count: counts.value.registered },
    { value: 'pending', label: 'Pending', count: counts.value.pending },
    { value: 'failed', label: 'Failed', count: counts.value.failed },
]);
const types = computed(() => [...new Set(full.value.map((e) => e.type))].sort());

const restricted = (e: EvidenceView): boolean => !isFull(e) || e.restricted;
const shown = computed(() => {
    const needle = query.value.trim().toLowerCase();
    return items.value.filter((e) => {
        if (restrictedOnly.value && !restricted(e)) {
            return false;
        }
        if (status.value !== 'all' && (!isFull(e) || e.status !== status.value)) {
            return false;
        }
        if (type.value !== 'all' && (!isFull(e) || e.type !== type.value)) {
            return false;
        }
        if (needle === '') {
            return true;
        }
        const text = isFull(e) ? [e.code, e.title, e.filename ?? '', e.sha256] : [e.code, e.sha256];
        return text.some((part) => part.toLowerCase().includes(needle));
    });
});
const href = (e: EvidenceView): string => incidentPath(code.value, `evidence/${e.code}`);
</script>

<template>
    <PageHeader title="Evidence" :crumbs="[{ label: code, href: incidentPath(code) }, { label: 'Evidence' }]">
        <template #meta><span>{{ items.length }} items in {{ code }}</span><span>Immutable once registered</span></template>
        <template v-if="page.can_add" #actions><Btn variant="primary" icon="plus" :href="incidentPath(code, 'evidence/new')">Add Evidence</Btn></template>
    </PageHeader>

    <LiveSlot />

    <StatsStrip label="Evidence by status">
        <Stat label="Registered" :value="counts.registered" note="citable" />
        <Stat label="Pending" :value="counts.pending" note="not citable" />
        <Stat label="Failed" :value="counts.failed" note="never citable" />
        <Stat label="Restricted" :value="counts.restricted" note="named members only" />
    </StatsStrip>

    <Panel v-if="pending.length > 0" title="Uploads in progress" style="margin-bottom: 20px">
        <template #head><span class="small muted">{{ pending.length }} {{ pending.length === 1 ? 'item' : 'items' }}</span></template>
        <div class="stack">
            <template v-for="(item, index) in pending" :key="item.code">
                <hr v-if="index > 0" class="divider" />
                <div class="stack stack--sm">
                    <div class="row row--wrap">
                        <Code :code="item.code" :incident="code" />
                        <span class="nowrap">{{ item.filename ?? item.title }}</span>
                        <span class="muted small">{{ formatBytes(item.size_bytes) }}, started by {{ item.collected_by }} {{ formatUtc(item.saved_at) }} UTC</span>
                        <span class="grow"></span>
                        <Badge tone="info" icon="clock">Awaiting verification</Badge>
                    </div>
                    <div class="small muted">Not citable until registered. The server re-hashes the stored object, then registers it with a <span class="code">collected</span> custody entry, or fails it if the hash differs.</div>
                </div>
            </template>
        </div>
    </Panel>

    <div class="toolbar">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="query" class="input" type="search" placeholder="Search code, title, filename, hash" aria-label="Search Evidence" />
        </label>
        <Segmented v-model="status" label="Filter by status" :options="options" />
        <select v-model="type" class="select" style="width: auto" aria-label="Filter by type">
            <option value="all">All types</option>
            <option v-for="t in types" :key="t" :value="t">{{ typeLabel(t) }}</option>
        </select>
        <button type="button" class="filter-chip" :class="{ 'is-set': restrictedOnly }" :aria-pressed="restrictedOnly" @click="restrictedOnly = !restrictedOnly">Restricted only</button>
    </div>

    <DataTable v-if="shown.length > 0" :caption="`Evidence in ${code}, newest code first`">
        <template #head>
            <tr>
                <th scope="col">Code</th><th scope="col">Title and filename</th><th scope="col">Type</th><th scope="col" class="num">Size</th><th scope="col">SHA-256</th>
                <th scope="col">Collected by and at (UTC)</th><th scope="col">Status</th><th scope="col">Markings</th>
            </tr>
        </template>
        <tr v-for="item in shown" :key="item.code">
            <td><Link class="code nowrap" :href="href(item)">{{ item.code }}</Link></td>
            <template v-if="isFull(item)">
                <td class="wrap">
                    {{ item.title }}<span v-if="item.filename" class="sub nowrap">{{ item.filename }}</span>
                    <span v-if="item.status === 'pending'" class="sub">Not citable until registered</span>
                    <span v-else-if="item.status === 'failed'" class="sub">Hash did not match the declared hash. Upload again</span>
                    <span v-if="item.supersedes" class="sub">Supersedes {{ item.supersedes }}</span>
                    <span v-if="item.superseded_by.length > 0" class="sub">Superseded by {{ item.superseded_by.join(', ') }}</span>
                    <span v-if="item.redacted_from" class="sub">Redacted from {{ item.redacted_from }}</span>
                    <span v-if="item.restricted" class="sub">Named members only</span>
                </td>
                <td>{{ typeLabel(item.type) }}</td>
                <td class="num">{{ formatBytes(item.size_bytes) }}</td>
                <td><Hash :value="item.sha256" :length="6" /></td>
                <td><Author :username="item.collected_by" /><span class="sub time"><Time :at="item.collected_at" /></span></td>
                <td>
                    <Badge v-if="item.status === 'pending'" tone="info" icon="clock">Verifying hash</Badge>
                    <StateBadge :table="states.evidenceStatus" v-else :state="item.status" />
                    <template v-if="item.restricted"> <StateBadge :table="states.evidenceStatus" state="restricted" /></template>
                </td>
                <td><MarkingGroup :tlp="item.tlp" :pap="item.pap" /></td>
            </template>
            <template v-else>
                <td class="wrap">Restricted Evidence<span class="sub">Named members only</span></td>
                <td></td>
                <td class="num"></td>
                <td><Hash :value="item.sha256" :length="6" /></td>
                <td></td>
                <td><StateBadge :table="states.evidenceStatus" state="restricted" /></td>
                <td></td>
            </template>
        </tr>
        <template #foot>Showing {{ shown.length }} of {{ items.length }}. Types: file, log extract, command output, screenshot, written observation.</template>
    </DataTable>
    <EmptyState v-else title="No Evidence" icon="evidence">
        {{ items.length === 0 ? 'Nothing has been added to this Incident yet.' : 'No Evidence matches these filters.' }}
        <template v-if="items.length === 0 && page.can_add" #action><Btn variant="primary" icon="plus" :href="incidentPath(code, 'evidence/new')">Add Evidence</Btn></template>
    </EmptyState>
</template>
