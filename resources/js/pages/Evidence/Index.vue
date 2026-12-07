<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { type EvidenceView, isFull, isRestricted, typeLabel, typeOptions } from '@/components/evidence/evidence';
import LiveBanner from '@/components/live/LiveBanner.vue';
import DefaultMarkingNote from '@/components/markings/DefaultMarkingNote.vue';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import RecordBulkBar from '@/components/records/RecordBulkBar.vue';
import SelectionNote from '@/components/records/SelectionNote.vue';
import TagChips from '@/components/tags/TagChips.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Stat from '@/components/ui/Stat.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import StatsStrip from '@/components/ui/StatsStrip.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { emptySelection, pageSelected, type Selection, toggleOne, togglePage } from '@/lib/bulk';
import { incidentPath } from '@/lib/codes';
import { termValue, withTerm } from '@/lib/filter';
import { formatBytes, formatUtc, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { stripeClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.EvidenceListPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const items = computed<EvidenceView[]>(() => props.page.items);
const full = computed(() => items.value.filter(isFull));

const draft = ref(props.page.filter);

function visit(filter: string): void {
    draft.value = filter;
    router.get(incidentPath(code.value, 'evidence'), filter === '' ? {} : { filter }, { preserveState: true, preserveScroll: true, replace: true });
}
function term(field: string, fallback: string) {
    return computed({
        get: () => termValue(props.page.filter, field) ?? fallback,
        set: (value: string) => visit(withTerm(props.page.filter, field, value === fallback ? null : value)),
    });
}
const status = term('status', 'all');
const type = term('type', 'all');
const restricted = computed({
    get: () => termValue(props.page.filter, 'restricted') === 'yes',
    set: (on: boolean) => visit(withTerm(props.page.filter, 'restricted', on ? 'yes' : null)),
});

const pending = computed(() => full.value.filter((e) => e.status === 'pending'));
const counts = computed(() => ({
    registered: full.value.filter((e) => e.status === 'registered').length,
    pending: pending.value.length,
    failed: full.value.filter((e) => e.status === 'failed').length,
    restricted: items.value.filter(isRestricted).length,
}));
const options = [
    { value: 'all', label: 'All' },
    { value: 'registered', label: 'Registered' },
    { value: 'pending', label: 'Pending' },
    { value: 'failed', label: 'Failed' },
];
const shown = items;
const selection = ref<Selection>(emptySelection);
const selectable = computed(() => shown.value.filter(isFull).map((e) => e.code));
const href = (e: EvidenceView): string => incidentPath(code.value, `evidence/${e.code}`);
</script>

<template>
    <PageHeader title="Evidence">
        <template #meta><span>{{ plural(items.length, 'item') }} shown in {{ code }}</span><span>Immutable once registered</span></template>
        <template v-if="page.can_add" #actions><Btn variant="primary" icon="plus" :href="incidentPath(code, 'evidence/new')">Add Evidence</Btn></template>
    </PageHeader>

    <LiveBanner />

    <StatsStrip label="Evidence in this view by status">
        <Stat label="Registered" :value="counts.registered" note="citable" />
        <Stat label="Pending" :value="counts.pending" note="not citable" />
        <Stat label="Failed" :value="counts.failed" note="never citable" />
        <Stat label="Restricted" :value="counts.restricted" note="named members only" />
    </StatsStrip>

    <Panel v-if="pending.length > 0" title="Uploads in progress" class="mb-20">
        <template #head><span class="small muted">{{ plural(pending.length, 'item') }}</span></template>
        <div class="stack">
            <template v-for="(item, index) in pending" :key="item.code">
                <hr v-if="index > 0" class="divider" />
                <div class="stack stack--sm">
                    <div class="row row--wrap">
                        <Code :code="item.code" :incident="code" />
                        <span class="nowrap">{{ item.filename ?? item.title }}</span>
                        <span class="muted small">{{ formatBytes(item.size_bytes) }}, started by {{ item.collected_by }} {{ formatUtc(item.saved_at) }} UTC</span>
                        <span class="grow"></span>
                        <StateBadge :table="states.hashCheck" state="awaiting" />
                    </div>
                    <div class="small muted">Not citable until registered. The server re-hashes the stored object, then registers it with a <span class="code">collected</span> custody entry, or fails it if the hash differs.</div>
                </div>
            </template>
        </div>
    </Panel>

    <form class="toolbar" @submit.prevent="visit(draft.trim())">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="draft" class="input" type="search" placeholder="Search, or field:value (status:registered type:file tag:key)" aria-label="Filter Evidence" />
        </label>
        <Segmented v-model="status" label="Filter by status" :options="options" />
        <select v-model="type" class="select w-auto" aria-label="Filter by type">
            <option value="all">All types</option>
            <option v-for="t in typeOptions" :key="t.value" :value="t.value">{{ t.label }}</option>
        </select>
        <button type="button" class="filter-chip" :class="{ 'is-set': restricted }" :aria-pressed="restricted" @click="restricted = !restricted">Restricted only</button>
    </form>
    <p v-if="page.filter_error" class="small mb-12" role="alert" style="color: var(--danger, #b42318)">{{ page.filter_error }}</p>

    <RecordBulkBar v-if="page.can_add" :incident="code" :category-subject="null" v-model:selection="selection" />
    <SelectionNote v-if="page.can_add" v-model:selection="selection" :codes="selectable" />

    <DataTable v-if="shown.length > 0" :caption="`Evidence in ${code}, newest code first`">
        <template #head>
            <tr>
                <th v-if="page.can_add" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                <th scope="col">Code</th><th scope="col">Title and filename</th><th scope="col">Type</th><th scope="col" class="num">Size</th><th scope="col">SHA-256</th>
                <th scope="col">Collected by and at (UTC)</th><th scope="col">Status</th><th scope="col">Markings</th>
            </tr>
        </template>
        <tr v-for="item in shown" :key="item.code" :class="isFull(item) ? stripeClass(item.highlight) : ''">
            <td v-if="page.can_add" class="check"><input type="checkbox" :aria-label="`Select ${item.code}`" :checked="selection.codes.has(item.code)" :disabled="!isFull(item)" @change="selection = toggleOne(selection, item.code)" /></td>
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
                    <TagChips :tags="item.tags" />
                </td>
                <td>{{ typeLabel(item.type) }}</td>
                <td class="num">{{ formatBytes(item.size_bytes) }}</td>
                <td><Hash :value="item.sha256" :length="6" /></td>
                <td><Author :username="item.collected_by" /><span class="sub"><Time :at="item.collected_at" /></span></td>
                <td>
                    <StateBadge v-if="item.status === 'pending'" :table="states.hashCheck" state="verifying" />
                    <StateBadge v-else :table="states.evidenceStatus" :state="item.status" />
                    <template v-if="item.restricted"> <StateBadge :table="states.evidenceStatus" state="restricted" /></template>
                </td>
                <td><RecordMarkings own-only :tlp="item.tlp" :pap="item.pap" :tlp-inherited="item.tlp_inherited" :pap-inherited="item.pap_inherited" :incident="code" /></td>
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
        <template #foot>Showing {{ shown.length }} matching items. Types: file, log extract, command output, screenshot, written observation. <DefaultMarkingNote /></template>
    </DataTable>
    <EmptyState v-else title="No Evidence" icon="evidence">
        {{ page.filter === '' ? 'Nothing has been added to this Incident yet.' : 'No Evidence matches this filter.' }}
        <template v-if="page.filter === '' && page.can_add" #action><Btn variant="primary" icon="plus" :href="incidentPath(code, 'evidence/new')">Add Evidence</Btn></template>
    </EmptyState>
</template>
