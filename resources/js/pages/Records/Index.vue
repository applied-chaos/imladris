<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import FilterBar from '@/components/filters/FilterBar.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import TagChips from '@/components/tags/TagChips.vue';
import DataTable from '@/components/ui/DataTable.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { incidentPath } from '@/lib/codes';
import { plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import { useListShortcuts } from '@/lib/shortcuts';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ list: App.Data.RecordListPageData }>();

const typeLabel: Record<App.Tags.Taggable, string> = {
    event: 'Event',
    observation: 'Observation',
    finding: 'Finding',
    indicator: 'Indicator',
    course_of_action: 'Action',
    relationship: 'Relationship',
    verdict: 'Verdict',
    reference_link: 'Reference Link',
    evidence: 'Evidence',
    clock_skew: 'Clock Skew',
};

const incident = useIncident();
const code = computed(() => incident.value.code);

function visit(filter: string, offset?: number): void {
    const data: Record<string, string | number> = {};
    if (filter !== '') {
        data.filter = filter;
    }
    if (offset !== undefined && offset > 0) {
        data.offset = offset;
    }
    router.get(incidentPath(code.value, 'records'), data, { preserveState: true, preserveScroll: true, replace: true });
}

const keys = useListShortcuts();
</script>

<template>
    <PageHeader title="Records">
        <template #meta>
            <span>{{ plural(list.total, 'record') }} in {{ code }}</span><span class="sep"></span><span>Newest first</span>
        </template>
    </PageHeader>

    <LiveBanner />

    <FilterBar
        ref="filterBar"
        :filter="list.filter"
        list="records"
        :incident="code"
        label="Filter Records"
        placeholder="Search code, title, or field:value"
        :error="list.filter_error"
        :more="['type', 'state', 'tag', 'highlighted', 'author', 'tlp']"
        @apply="(filter) => visit(filter)"
    />

    <DataTable :caption="`Records in ${code}`">
        <template #head>
            <tr>
                <th scope="col">Type</th><th scope="col">Code</th><th scope="col">Title</th><th scope="col">Review State</th><th scope="col">Tags</th>
            </tr>
        </template>
        <tr v-if="list.rows.length === 0">
            <td colspan="5" class="muted">{{ list.filter !== '' ? 'No record matches this filter.' : 'No records yet.' }}</td>
        </tr>
        <tr v-for="row in list.rows" :key="`${row.type}:${row.code}`" v-bind="keys.row(`${row.type}:${row.code}`)" :class="highlightClass(row.tags)">
            <td class="nowrap">{{ typeLabel[row.type] }}</td>
            <td><Link class="code" :href="row.path">{{ row.code }}</Link></td>
            <td class="wrap">{{ row.title ?? '' }}</td>
            <td><StateBadge v-if="row.review_state" :table="states.reviewState" :state="row.review_state" /><span v-else class="muted">None</span></td>
            <td><TagChips :tags="row.tags" /></td>
        </tr>
    </DataTable>
    <div class="mt-12">
        <Pagination :offset="list.offset" :limit="list.limit" :total="list.total" @page="(offset) => visit(props.list.filter, offset)" />
    </div>
</template>
