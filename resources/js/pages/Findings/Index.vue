<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ChipSelect from '@/components/claims/ChipSelect.vue';
import ConfidenceBar from '@/components/claims/ConfidenceBar.vue';
import { findingSupportKey, isSupportFilter, type SupportFilter, supportFilterLabel, supportFilters } from '@/components/claims/claims';
import FindingFormDialog from '@/components/claims/FindingFormDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import RecordBulkBar from '@/components/records/RecordBulkBar.vue';
import SelectionNote from '@/components/records/SelectionNote.vue';
import TagChips from '@/components/tags/TagChips.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { emptySelection, pageSelected, type Selection, toggleOne, togglePage } from '@/lib/bulk';
import { plural } from '@/lib/format';
import { mayWrite, useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ findings: App.Data.FindingListData }>();

const incident = useIncident();
const canWrite = computed(() => mayWrite(incident.value));

const initial = new URLSearchParams(window.location.search).get('support');
const filter = reactive<{ support: SupportFilter; review: string; author: string; query: string }>({
    support: isSupportFilter(initial) ? initial : 'all',
    review: '',
    author: '',
    query: '',
});
const creating = ref(false);
const code = computed(() => incident.value.code);
const selection = ref<Selection>(emptySelection);
const selectable = computed(() => rows.value.map((f) => f.code));

const options = computed(() =>
    supportFilters.map((value) => ({
        value,
        label: supportFilterLabel[value],
        count: props.findings.counts[value],
    })),
);
const authors = computed(() => [...new Set(props.findings.items.map((f) => f.created_by))].sort().map((v) => ({ value: v, label: v })));
const reviewStates = [
    { value: 'accepted', label: 'Accepted' },
    { value: 'proposed', label: 'Proposed' },
    { value: 'rejected', label: 'Rejected' },
];

/** Cycle is a kind of Unsupported: a cycle Finding is counted under both, as in the server's counts. */
function matchesSupport(f: App.Data.FindingData): boolean {
    switch (filter.support) {
        case 'all':
            return true;
        case 'cycle':
            return f.problems.includes('cycle');
        default:
            return f.state === filter.support;
    }
}

const rows = computed(() => {
    const q = filter.query.trim().toLowerCase();
    return props.findings.items.filter(
        (f) =>
            matchesSupport(f) &&
            (filter.review === '' || f.review_state === filter.review) &&
            (filter.author === '' || f.created_by === filter.author) &&
            (q === '' || f.statement.toLowerCase().includes(q) || f.code.toLowerCase().includes(q)),
    );
});

function created(code: string): void {
    creating.value = false;
    router.visit(`/incidents/${incident.value.code}/findings/${code}`);
}
</script>

<template>
    <PageHeader title="Findings">
        <template #meta>
            <span>{{ incident.code }} {{ incident.title }}</span>
            <span>{{ plural(findings.counts.all, 'Finding') }}, newest first</span>
        </template>
        <template v-if="canWrite" #actions>
            <Btn variant="primary" icon="plus" @click="creating = true">New Finding</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <div class="toolbar" role="toolbar" aria-label="Filter Findings">
        <div class="input-icon search">
            <Icon name="search" />
            <input v-model="filter.query" class="input" type="search" placeholder="Search statements and codes" aria-label="Search Findings" />
        </div>
        <Segmented v-model="filter.support" :options="options" label="Support" />
        <ChipSelect v-model="filter.review" label="Review State" :options="reviewStates" />
        <ChipSelect v-model="filter.author" label="Author" :options="authors" />
    </div>

    <RecordBulkBar v-if="canWrite" :incident="code" :category-subject="null" v-model:selection="selection" />
    <SelectionNote v-if="canWrite" v-model:selection="selection" :codes="selectable" />

    <DataTable :caption="`Findings in ${incident.code}, newest first`">
        <template #head>
            <tr>
                <th v-if="canWrite" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                <th scope="col">Code</th><th scope="col">Statement</th><th scope="col">Support</th><th scope="col">Confidence</th><th scope="col">Review State</th><th scope="col" class="hide-narrow">Author</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-for="f in rows" :key="f.code">
            <td v-if="canWrite" class="check"><input type="checkbox" :aria-label="`Select ${f.code}`" :checked="selection.codes.has(f.code)" @change="selection = toggleOne(selection, f.code)" /></td>
            <td><Link class="code" :href="`/incidents/${incident.code}/findings/${f.code}`">{{ f.code }}</Link></td>
            <td class="wrap">{{ f.statement }}<span v-if="f.why" class="sub">{{ f.why }}</span><TagChips :tags="f.tags" /></td>
            <td><StateBadge :table="states.supportState" :state="findingSupportKey(f)" /></td>
            <td><ConfidenceBar :value="f.confidence" /></td>
            <td><StateBadge :table="states.reviewState" :state="f.review_state" /></td>
            <td class="hide-narrow"><Author :username="f.created_by" /></td>
            <td class="num"><Time :at="f.updated_at" /></td>
        </tr>
        <tr v-if="rows.length === 0">
            <td :colspan="canWrite ? 8 : 7"><EmptyState title="No Findings match" icon="findings">Change the filters, or state a Finding with New Finding.</EmptyState></td>
        </tr>
        <template #foot>
            <Icon name="info" size="sm" />
            <span>Support is computed on every read, never stored. Cycle is a kind of Unsupported: Findings in a cycle are counted under both Unsupported and Cycle. A Finding that depends on itself through other Findings never ends in Evidence.</span>
        </template>
    </DataTable>

    <FindingFormDialog :open="creating" :incident="incident.code" @close="creating = false" @saved="created" />
</template>
