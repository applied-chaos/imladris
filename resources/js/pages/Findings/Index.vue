<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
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
import ListPager from '@/components/ui/ListPager.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { emptySelection, pageSelected, type Selection, toggleOne, togglePage } from '@/lib/bulk';
import { incidentPath } from '@/lib/codes';
import { termValue, withTerm } from '@/lib/filter';
import { plural } from '@/lib/format';
import { mayWrite, useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { stripeClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.FindingListPageData }>();
const findings = computed(() => props.page.list);

const incident = useIncident();
const canWrite = computed(() => mayWrite(incident.value));

const creating = ref(false);
const code = computed(() => incident.value.code);
const selection = ref<Selection>(emptySelection);
const rows = computed(() => findings.value.items);
const selectable = computed(() => rows.value.map((f) => f.code));
const draft = ref(findings.value.filter);

const options = computed(() =>
    supportFilters.map((value) => ({
        value,
        label: supportFilterLabel[value],
        count: findings.value.counts[value],
    })),
);
const support = computed({
    get: () => {
        const value = termValue(findings.value.filter, 'support');
        return isSupportFilter(value) ? value : 'all';
    },
    set: (value: SupportFilter) => visit(withTerm(findings.value.filter, 'support', value === 'all' ? null : value)),
});

function visit(filter: string): void {
    draft.value = filter;
    router.get(incidentPath(code.value, 'findings'), filter === '' ? {} : { filter }, { preserveState: true, preserveScroll: true, replace: true });
}

function created(code: string): void {
    creating.value = false;
    router.visit(`/incidents/${incident.value.code}/findings/${code}`);
}
</script>

<template>
    <PageHeader title="Findings">
        <template #meta>
            <span>{{ incident.code }} {{ incident.title }}</span>
            <span>{{ plural(findings.counts.all, 'Finding') }}, latest change first</span>
        </template>
        <template v-if="canWrite" #actions>
            <Btn variant="primary" icon="plus" @click="creating = true">New Finding</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <form class="toolbar" aria-label="Filter Findings" @submit.prevent="visit(draft.trim())">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="draft" class="input" type="search" placeholder="Search, or field:value (support:refuted confidence:>=60 tag:key)" aria-label="Filter Findings" />
        </label>
        <Segmented v-model="support" :options="options" label="Support" />
    </form>
    <p v-if="findings.filter_error" class="small mb-12" role="alert" style="color: var(--danger, #b42318)">{{ findings.filter_error }}</p>

    <RecordBulkBar v-if="canWrite" :incident="code" :category-subject="null" v-model:selection="selection" />
    <SelectionNote v-if="canWrite" v-model:selection="selection" :codes="selectable" />

    <DataTable :caption="`Findings in ${incident.code}, latest change first`">
        <template #head>
            <tr>
                <th v-if="canWrite" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                <th scope="col">Code</th><th scope="col">Statement</th><th scope="col">Support</th><th scope="col">Confidence</th><th scope="col">Review State</th><th scope="col" class="hide-narrow">Author</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-for="f in rows" :key="f.code" :class="stripeClass(f.highlight)">
            <td v-if="canWrite" class="check"><input type="checkbox" :aria-label="`Select ${f.code}`" :checked="selection.codes.has(f.code)" @change="selection = toggleOne(selection, f.code)" /></td>
            <td><Link class="code" :href="`/incidents/${incident.code}/findings/${f.code}`">{{ f.code }}</Link></td>
            <td class="wrap"><span class="clamp-2" :title="f.statement">{{ f.statement }}</span><span v-if="f.why" class="sub">{{ f.why }}</span><TagChips :tags="f.tags" /></td>
            <td><StateBadge :table="states.supportState" :state="findingSupportKey(f)" /></td>
            <td><ConfidenceBar :value="f.confidence" /></td>
            <td><StateBadge :table="states.reviewState" :state="f.review_state" /></td>
            <td class="hide-narrow"><Author :username="f.created_by" /></td>
            <td class="num"><Time :at="f.updated_at" /></td>
        </tr>
        <tr v-if="rows.length === 0">
            <td :colspan="canWrite ? 8 : 7"><EmptyState title="No Findings match" icon="findings">Change the filter, or state a Finding with New Finding.</EmptyState></td>
        </tr>
        <template #foot>
            <Icon name="info" size="sm" />
            <span>Support is computed on every read, never stored. Cycle is a kind of Unsupported: Findings in a cycle are counted under both Unsupported and Cycle. A Finding that depends on itself through other Findings never ends in Evidence.</span>
        </template>
    </DataTable>
    <ListPager v-if="rows.length > 0" :page="page" />

    <FindingFormDialog :open="creating" :incident="incident.code" @close="creating = false" @saved="created" />
</template>
