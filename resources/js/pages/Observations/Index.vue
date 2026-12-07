<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import FilterBar from '@/components/filters/FilterBar.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import DefaultMarkingNote from '@/components/markings/DefaultMarkingNote.vue';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import BulkBar from '@/components/observations/BulkBar.vue';
import { describe, kindLabel, kinds } from '@/components/observations/kinds';
import RowTags from '@/components/tags/RowTags.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { canOfferAll, emptySelection, pageSelected, type Selection, selectionCount, toggleOne, togglePage } from '@/lib/bulk';
import { incidentPath } from '@/lib/codes';
import { parseFilter, serialiseFilter, termValue, withTerm } from '@/lib/filter';
import { plural } from '@/lib/format';
import { anyOwnMarking } from '@/lib/markings';
import { useIncident } from '@/lib/shared';
import { useListShortcuts } from '@/lib/shortcuts';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ list: App.Data.ObservationListPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const base = computed(() => incidentPath(code.value, 'observations'));
/** Older links carry `?q=`, `?review_state=` and `?verdict=`; they are folded into the grammar and dropped on the next change. */
function fold(filter: string, field: string, value: string | null): string {
    return value === null || value === '' || termValue(filter, field) !== null ? filter : withTerm(filter, field, value);
}
const effective = computed(() => {
    const folded = fold(fold(props.list.filter, 'state', props.list.review_state), 'verdict', props.list.verdict);
    if (props.list.q === '') {
        return folded;
    }
    const parsed = parseFilter(folded);
    return serialiseFilter({ terms: parsed.terms, text: [...parsed.text, ...parseFilter(props.list.q).text] });
});
function applyFilter(filter: string): void {
    visit({ filter });
}

const kindOptions = computed(() => [
    { value: 'all', label: 'All', count: props.list.live },
    ...kinds.filter((kind) => (props.list.kind_counts[kind] ?? 0) > 0 || props.list.kind === kind).map((kind) => ({ value: kind, label: kindLabel[kind], count: props.list.kind_counts[kind] ?? 0 })),
]);
const kind = computed({
    get: () => props.list.kind ?? 'all',
    set: (value: string) => visit({ kind: value === 'all' ? undefined : value }),
});

type Filters = { kind?: string | undefined; filter?: string | undefined; merged?: boolean | undefined; offset?: number | undefined };

function visit(change: Filters): void {
    const next: Filters = {
        kind: props.list.kind ?? undefined,
        filter: effective.value === '' ? undefined : effective.value,
        merged: props.list.show_merged ? true : undefined,
        ...change,
    };
    if (!('offset' in change)) {
        next.offset = undefined;
    }
    const data = Object.fromEntries(Object.entries(next).filter(([, value]) => value !== undefined && value !== ''));
    router.get(base.value, data, { preserveState: true, preserveScroll: true, replace: true });
}

const selection = ref<Selection>(emptySelection);
const pageCodes = computed(() => props.list.rows.map((r) => r.observation.code));
watch(
    () => [props.list.filter, props.list.q, props.list.kind, props.list.review_state, props.list.verdict, props.list.offset, props.list.show_merged],
    () => {
        selection.value = emptySelection;
    },
);

const href = (observation: string): string => `${base.value}/${observation}`;
const showMarkings = computed(() => anyOwnMarking(props.list.rows));
const columns = computed(() => 8 + (props.list.can_write ? 1 : 0) + (showMarkings.value ? 1 : 0));
const filtered = computed(() => effective.value !== '' || props.list.kind !== null);

const keys = useListShortcuts({ select: () => props.list.can_write });
</script>

<template>
    <PageHeader title="Observations">
        <template #meta>
            <span>{{ plural(list.live, 'live Observation') }} in {{ code }}</span><span class="sep"></span><span>Ordered by creation</span>
        </template>
        <template #actions>
            <Btn v-if="list.can_write" icon="plus" variant="primary" :href="`${base}/new`">New Observation</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <FilterBar
        ref="filterBar"
        v-model:segment="kind"
        :filter="effective"
        list="observations"
        :incident="code"
        label="Filter Observations"
        placeholder="Search name, code, or field:value"
        :error="list.filter_error"
        :segments="kindOptions"
        segment-label="Kind"
        :more="['state', 'verdict', 'cited', 'kev', 'tag', 'highlighted', 'author', 'tlp']"
        @apply="applyFilter"
    />

    <Alert v-if="list.proposed > 0" class="mb-12" icon="s-proposed">
        <p>
            <b>{{ plural(list.proposed, 'Observation') }} {{ list.proposed === 1 ? 'is' : 'are' }} Proposed.</b>
            <template v-if="list.first_proposed"> <Link class="code" :href="href(list.first_proposed)">{{ list.first_proposed }}</Link> is the first.</template>
            Proposed Observations are not counted by Findings until a Lead or Analyst accepts them.
        </p>
        <template #action><Btn size="sm" @click="applyFilter(withTerm(effective, 'state', 'proposed'))">Show Proposed</Btn></template>
    </Alert>

    <BulkBar v-if="list.can_write" :incident="code" :list="list" v-model:selection="selection" />
    <p v-if="list.can_write && canOfferAll(selection, pageCodes, list.total)" class="small mb-12">
        {{ plural(pageCodes.length, 'Observation') }} on this page selected.
        <button class="link-btn" type="button" @click="selection = { codes: selection.codes, allMatching: true }">Select all {{ list.total }} matching</button>
    </p>
    <p v-else-if="list.can_write && selection.allMatching" class="small mb-12">
        All {{ selectionCount(selection, list.total) }} matching selected.
        <button class="link-btn" type="button" @click="selection = emptySelection">Clear selection</button>
    </p>

    <DataTable :caption="`Observations in ${code}`">
        <template #head>
            <tr>
                <th v-if="list.can_write" scope="col">
                    <input type="checkbox" aria-label="Select this page" :checked="selection.allMatching || pageSelected(selection, pageCodes)" @change="selection = togglePage(selection, pageCodes)" />
                </th>
                <th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th><th scope="col" class="hide-narrow">Author</th>
                <th v-if="showMarkings" scope="col" class="hide-narrow">Markings</th><th scope="col" class="num">Events</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-if="list.rows.length === 0">
            <td :colspan="columns" class="muted">{{ filtered ? 'No Observation matches these filters.' : 'No Observations yet.' }}</td>
        </tr>
        <tr v-for="row in list.rows" :key="row.observation.code" v-bind="keys.row(row.observation.code)" :class="highlightClass(row.observation.tags)">
            <td v-if="list.can_write">
                <input type="checkbox" :aria-label="`Select ${row.observation.code}`" :checked="selection.allMatching || selection.codes.has(row.observation.code)" :disabled="selection.allMatching" @change="selection = toggleOne(selection, row.observation.code)" />
            </td>
            <td><Link class="code" :href="href(row.observation.code)">{{ row.observation.code }}</Link></td>
            <td class="nowrap">{{ kindLabel[row.observation.kind] }}</td>
            <td class="line">
                <span class="cell-line">
                    <b class="trunc" :title="row.observation.name">{{ row.observation.name }}</b>
                    <span v-if="row.observation.merged_into" class="trunc aside">Merged into <Link class="code" :href="href(row.observation.merged_into)">{{ row.observation.merged_into }}</Link></span>
                    <span v-else-if="describe(row.observation)" class="trunc aside" :title="describe(row.observation)">{{ describe(row.observation) }}</span>
                    <RowTags class="end" :tags="row.observation.tags" />
                </span>
            </td>
            <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
            <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
            <td class="hide-narrow nowrap"><Author :username="row.observation.created_by" /></td>
            <td v-if="showMarkings" class="hide-narrow">
                <RecordMarkings own-only :tlp="row.observation.tlp" :pap="row.observation.pap" :tlp-inherited="row.tlp_inherited" :pap-inherited="row.pap_inherited" :incident="code" />
            </td>
            <td class="num">{{ row.events }}</td>
            <td class="num"><Time :at="row.observation.updated_at" /></td>
        </tr>
        <template v-if="list.merged > 0" #foot>
            <Icon name="merge" size="sm" />
            <span class="grow">
                {{ list.show_merged ? `${plural(list.merged, 'merged Observation')} shown.` : `${plural(list.merged, 'merged Observation')} hidden.` }}
                Each keeps its code and points to the Observation that absorbed it.
            </span>
            <button class="link-btn small" type="button" @click="visit({ merged: !list.show_merged })">{{ list.show_merged ? 'Hide merged' : 'Show merged' }}</button>
        </template>
    </DataTable>
    <div class="mt-12">
        <Pagination :offset="list.offset" :limit="list.limit" :total="list.total" @page="(offset) => visit({ offset })" />
        <DefaultMarkingNote />
    </div>
</template>
