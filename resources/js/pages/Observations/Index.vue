<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LiveSlot from '@/components/incidents/LiveSlot.vue';
import { describe, kindLabel, kinds } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { incidentPath } from '@/lib/codes';
import { plural } from '@/lib/format';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ list: App.Data.ObservationListPageData }>();

const page = usePage();
const incident = computed(() => (page.props.incident as App.Data.IncidentContextData).incident);
const code = computed(() => incident.value.code);
const base = computed(() => incidentPath(code.value, 'observations'));
const query = ref(props.list.q);

const kindOptions = computed(() => [
    { value: 'all', label: 'All', count: props.list.live },
    ...kinds.filter((kind) => (props.list.kind_counts[kind] ?? 0) > 0 || props.list.kind === kind).map((kind) => ({ value: kind, label: kindLabel[kind], count: props.list.kind_counts[kind] ?? 0 })),
]);
const kind = computed({
    get: () => props.list.kind ?? 'all',
    set: (value: string) => visit({ kind: value === 'all' ? undefined : value }),
});

type Filters = { kind?: string | undefined; q?: string | undefined; review_state?: string | undefined; verdict?: string | undefined; merged?: boolean | undefined; offset?: number | undefined };

function visit(change: Filters): void {
    const next: Filters = {
        kind: props.list.kind ?? undefined,
        q: props.list.q === '' ? undefined : props.list.q,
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

const href = (observation: string): string => `${base.value}/${observation}`;
const filtered = computed(() => props.list.q !== '' || props.list.kind !== null || props.list.review_state !== null || props.list.verdict !== null);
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

    <LiveSlot />

    <form class="toolbar" @submit.prevent="visit({ q: query.trim() })">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="query" class="input" type="search" placeholder="Search code, name or address" aria-label="Search Observations" />
        </label>
        <Segmented v-model="kind" label="Filter by Kind" :options="kindOptions" />
    </form>
    <div class="toolbar">
        <label class="row small" style="gap: 6px">
            <span class="muted">Review State</span>
            <select class="select" style="width: 140px; height: 30px" :value="list.review_state ?? ''" @change="visit({ review_state: ($event.target as HTMLSelectElement).value })">
                <option value="">Any</option><option value="accepted">Accepted</option><option value="proposed">Proposed</option><option value="rejected">Rejected</option>
            </select>
        </label>
        <label class="row small" style="gap: 6px">
            <span class="muted">Verdict</span>
            <select class="select" style="width: 140px; height: 30px" :value="list.verdict ?? ''" @change="visit({ verdict: ($event.target as HTMLSelectElement).value })">
                <option value="">Any</option><option value="malicious">Malicious</option><option value="suspicious">Suspicious</option><option value="benign">Benign</option><option value="unknown">Unknown</option>
            </select>
        </label>
        <span v-if="other" class="muted small" style="margin-left: auto">Other: {{ other }}</span>
    </div>

    <Alert v-if="list.proposed > 0" style="margin-bottom: 12px" icon="s-proposed">
        <p>
            <b>{{ plural(list.proposed, 'Observation') }} {{ list.proposed === 1 ? 'is' : 'are' }} Proposed.</b>
            <template v-if="list.first_proposed"> <Link class="code" :href="href(list.first_proposed)">{{ list.first_proposed }}</Link> is the first.</template>
            Proposed Observations are not counted by Findings until a Lead or Analyst accepts them.
        </p>
        <template #action><Btn size="sm" @click="visit({ review_state: 'proposed' })">Show Proposed</Btn></template>
    </Alert>

    <DataTable :caption="`Observations in ${code}`">
        <template #head>
            <tr>
                <th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th>
                <th scope="col">Markings</th><th scope="col" class="num">Events</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-if="list.rows.length === 0">
            <td colspan="8" class="muted">{{ filtered ? 'No Observation matches these filters.' : 'No Observations yet.' }}</td>
        </tr>
        <tr v-for="row in list.rows" :key="row.observation.code">
            <td><Link class="code" :href="href(row.observation.code)">{{ row.observation.code }}</Link></td>
            <td class="nowrap">{{ kindLabel[row.observation.kind] }}</td>
            <td class="wrap">
                <b>{{ row.observation.name }}</b>
                <span v-if="row.observation.merged_into" class="sub">Merged into <Link class="code" :href="href(row.observation.merged_into)">{{ row.observation.merged_into }}</Link></span>
                <span v-else-if="describe(row.observation)" class="sub">{{ describe(row.observation) }}</span>
                <span v-if="row.observation.author_kind === 'agent'" class="sub">Recorded by <Author :username="row.observation.created_by" /></span>
            </td>
            <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
            <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
            <td>
                <span class="markings">
                    <MarkingBadge kind="TLP" :value="row.observation.tlp" :inherited-from="row.tlp_inherited ? code : undefined" />
                    <MarkingBadge kind="PAP" :value="row.observation.pap" :inherited-from="row.pap_inherited ? code : undefined" />
                </span>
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
    <div style="margin-top: 12px">
        <Pagination :offset="list.offset" :limit="list.limit" :total="list.total" @page="(offset) => visit({ offset })" />
    </div>
</template>
