<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import DefaultMarkingNote from '@/components/markings/DefaultMarkingNote.vue';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import BulkBar from '@/components/observations/BulkBar.vue';
import { describe, kindLabel, kinds } from '@/components/observations/kinds';
import TagChips from '@/components/tags/TagChips.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { canOfferAll, emptySelection, pageSelected, type Selection, selectionCount, toggleOne, togglePage } from '@/lib/bulk';
import { incidentPath } from '@/lib/codes';
import { addTerm, commitDraft, type FilterTerm, filterFields, hasOpenQuote, parseFilter, serialiseFilter, serialiseTerm } from '@/lib/filter';
import { plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ list: App.Data.ObservationListPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const base = computed(() => incidentPath(code.value, 'observations'));
const initial = parseFilter(props.list.filter);
const chips = computed(() => parseFilter(props.list.filter).terms);
const draft = ref(initial.text.length > 0 ? serialiseFilter({ text: initial.text, terms: [] }) : props.list.q);

function applyFilter(terms: FilterTerm[], text: string): void {
    visit({ filter: serialiseFilter({ terms, text: parseFilter(text).text }), q: '' });
}
function commit(): void {
    const done = commitDraft(chips.value, draft.value);
    draft.value = done.draft;
    applyFilter(done.terms, done.draft);
}
function onInput(): void {
    if (/\s$/.test(draft.value) && !hasOpenQuote(draft.value)) {
        const done = commitDraft(chips.value, draft.value);
        if (done.terms.length > chips.value.length) {
            draft.value = done.draft;
            applyFilter(done.terms, done.draft);
        }
    }
}
const addField = ref('kind');
const addValue = ref('');
const addNegated = ref(false);
const addSpec = computed(() => filterFields.find((f) => f.field === addField.value));
function addChip(): void {
    const terms = addTerm(chips.value, addField.value, addValue.value, addNegated.value);
    addValue.value = '';
    applyFilter(terms, draft.value);
}
function removeChip(index: number): void {
    applyFilter(
        chips.value.filter((_, i) => i !== index),
        draft.value,
    );
}

const kindOptions = computed(() => [
    { value: 'all', label: 'All', count: props.list.live },
    ...kinds.filter((kind) => (props.list.kind_counts[kind] ?? 0) > 0 || props.list.kind === kind).map((kind) => ({ value: kind, label: kindLabel[kind], count: props.list.kind_counts[kind] ?? 0 })),
]);
const kind = computed({
    get: () => props.list.kind ?? 'all',
    set: (value: string) => visit({ kind: value === 'all' ? undefined : value }),
});

type Filters = { kind?: string | undefined; filter?: string | undefined; q?: string | undefined; review_state?: string | undefined; verdict?: string | undefined; merged?: boolean | undefined; offset?: number | undefined };

function visit(change: Filters): void {
    const next: Filters = {
        kind: props.list.kind ?? undefined,
        q: props.list.q === '' ? undefined : props.list.q,
        filter: props.list.filter === '' ? undefined : props.list.filter,
        review_state: props.list.review_state ?? undefined,
        verdict: props.list.verdict ?? undefined,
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
const filtered = computed(() => props.list.q !== '' || props.list.filter !== '' || props.list.kind !== null || props.list.review_state !== null || props.list.verdict !== null);
const other = computed(() =>
    kinds
        .filter((k) => !['host', 'ip_address', 'domain_name', 'file', 'user_account', 'service'].includes(k) && (props.list.kind_counts[k] ?? 0) > 0)
        .map((k) => `${kindLabel[k]} ${props.list.kind_counts[k]}`)
        .join(', '),
);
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

    <form class="toolbar" @submit.prevent="commit">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="draft" class="input" type="search" placeholder="Search, or field:value" aria-label="Search Observations" @input="onInput" />
        </label>
        <span v-for="(term, index) in chips" :key="`${index}:${serialiseTerm(term)}`" class="badge row gap-6" :class="{ negated: term.negated }">
            <span class="code">{{ serialiseTerm(term) }}</span>
            <button class="link-btn" type="button" :aria-label="`Remove ${serialiseTerm(term)}`" @click="removeChip(index)">&times;</button>
        </span>
        <Segmented v-model="kind" label="Filter by Kind" :options="kindOptions" />
    </form>
    <form class="toolbar" @submit.prevent="addChip">
        <label class="row small gap-6">
            <span class="muted">Add filter</span>
            <select v-model="addField" class="select sel-140" aria-label="Filter field">
                <option v-for="f in filterFields" :key="f.field" :value="f.field">{{ f.label }}</option>
            </select>
        </label>
        <label class="row small gap-6"><input v-model="addNegated" type="checkbox" /> Not</label>
        <select v-if="addSpec?.options" v-model="addValue" class="select sel-140" aria-label="Filter value">
            <option value="">Choose</option><option v-for="o in addSpec.options" :key="o" :value="o">{{ o }}</option>
        </select>
        <input v-else v-model="addValue" class="input" type="text" :placeholder="addSpec?.hint" aria-label="Filter value" />
        <Btn size="sm" type="submit">Add</Btn>
    </form>
    <p v-if="list.filter_error" class="small mb-12" role="alert" style="color: var(--danger, #b42318)">{{ list.filter_error }}</p>
    <div class="toolbar">
        <label class="row small gap-6">
            <span class="muted">Review State</span>
            <select class="select sel-140" :value="list.review_state ?? ''" @change="visit({ review_state: ($event.target as HTMLSelectElement).value })">
                <option value="">Any</option><option v-for="(spec, value) in states.reviewState" :key="value" :value="value">{{ spec.label }}</option>
            </select>
        </label>
        <label class="row small gap-6">
            <span class="muted">Verdict</span>
            <select class="select sel-140" :value="list.verdict ?? ''" @change="visit({ verdict: ($event.target as HTMLSelectElement).value })">
                <option value="">Any</option><option v-for="(spec, value) in states.verdict" :key="value" :value="value">{{ spec.label }}</option>
            </select>
        </label>
        <span v-if="other" class="muted small ml-auto">Other: {{ other }}</span>
    </div>

    <Alert v-if="list.proposed > 0" class="mb-12" icon="s-proposed">
        <p>
            <b>{{ plural(list.proposed, 'Observation') }} {{ list.proposed === 1 ? 'is' : 'are' }} Proposed.</b>
            <template v-if="list.first_proposed"> <Link class="code" :href="href(list.first_proposed)">{{ list.first_proposed }}</Link> is the first.</template>
            Proposed Observations are not counted by Findings until a Lead or Analyst accepts them.
        </p>
        <template #action><Btn size="sm" @click="visit({ review_state: 'proposed' })">Show Proposed</Btn></template>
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
                <th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th>
                <th scope="col" class="hide-narrow">Markings</th><th scope="col" class="num">Events</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-if="list.rows.length === 0">
            <td :colspan="list.can_write ? 9 : 8" class="muted">{{ filtered ? 'No Observation matches these filters.' : 'No Observations yet.' }}</td>
        </tr>
        <tr v-for="row in list.rows" :key="row.observation.code" :class="highlightClass(row.observation.tags)">
            <td v-if="list.can_write">
                <input type="checkbox" :aria-label="`Select ${row.observation.code}`" :checked="selection.allMatching || selection.codes.has(row.observation.code)" :disabled="selection.allMatching" @change="selection = toggleOne(selection, row.observation.code)" />
            </td>
            <td><Link class="code" :href="href(row.observation.code)">{{ row.observation.code }}</Link></td>
            <td class="nowrap">{{ kindLabel[row.observation.kind] }}</td>
            <td class="wrap">
                <b>{{ row.observation.name }}</b>
                <span v-if="row.observation.merged_into" class="sub">Merged into <Link class="code" :href="href(row.observation.merged_into)">{{ row.observation.merged_into }}</Link></span>
                <span v-else-if="describe(row.observation)" class="sub">{{ describe(row.observation) }}</span>
                <span v-if="row.observation.author_kind === 'agent'" class="sub">Recorded by <Author :username="row.observation.created_by" /></span>
                <TagChips :tags="row.observation.tags" />
            </td>
            <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
            <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
            <td class="hide-narrow">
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
