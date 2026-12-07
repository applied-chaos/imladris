<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { type ActionFilter, dueText, filterActions, statusOrder } from '@/components/actions/actions';
import ChipSelect from '@/components/claims/ChipSelect.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import RecordBulkBar from '@/components/records/RecordBulkBar.vue';
import SelectionNote from '@/components/records/SelectionNote.vue';
import TagChips from '@/components/tags/TagChips.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import ListPager from '@/components/ui/ListPager.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { emptySelection, pageSelected, type Selection, toggleOne, togglePage } from '@/lib/bulk';
import { plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.ActionListPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const counts = computed(() => props.page.list.counts);
const filter = reactive<ActionFilter>({ status: '', owner: '', query: '', overdue: false });

const draft = ref(props.page.filter);
function search(): void {
    const text = draft.value.trim();
    router.get(`/incidents/${code.value}/actions`, text === '' ? {} : { filter: text }, { preserveScroll: true, preserveState: true, only: ['page'] });
}

const statusFilter = computed({
    get: () => filter.status,
    set: (value: string) => {
        filter.status = statusOrder.find((s) => s === value) ?? '';
    },
});
const segments = computed(() => [
    { value: '', label: 'All', count: counts.value.all },
    ...statusOrder.map((s) => ({ value: s, label: states.actionStatus[s].label, count: counts.value[s] })),
]);
const owners = computed(() => {
    const names = [...new Set(props.page.list.items.flatMap((a) => (a.owner === null ? [] : [a.owner])))].sort();
    return [{ value: '-', label: 'No owner' }, ...names.map((v) => ({ value: v, label: v }))];
});
const rows = computed(() => filterActions(props.page.list.items, filter));
const selection = ref<Selection>(emptySelection);
const selectable = computed(() => rows.value.map((a) => a.code));
const overdueCount = computed(() => props.page.list.items.filter((a) => a.overdue).length);
</script>

<template>
    <PageHeader title="Actions">
        <template #meta>
            <span>{{ code }} {{ incident.title }}</span>
            <span>{{ plural(counts.all, 'Course') }} of Action</span>
            <Badge v-if="overdueCount > 0" tone="bad" icon="clock">{{ overdueCount }} overdue</Badge>
        </template>
        <template v-if="page.can_write" #actions>
            <Btn variant="primary" icon="plus" :href="`/incidents/${code}/actions/new`">New action</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <form class="toolbar" @submit.prevent="search">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="draft" class="input" type="search" placeholder="Search, or field:value (status:done, owner:name, tag:x)" aria-label="Filter actions" />
        </label>
        <Btn size="sm" type="submit">Filter</Btn>
    </form>
    <p v-if="page.filter_error" class="small mb-12" role="alert" style="color: var(--danger, #b42318)">{{ page.filter_error }}</p>
    <div class="toolbar" role="toolbar" aria-label="Filter actions">
        <div class="input-icon search">
            <Icon name="search" />
            <input v-model="filter.query" class="input" type="search" placeholder="Search names, codes and targets" aria-label="Search actions" />
        </div>
        <Segmented v-model="statusFilter" :options="segments" label="Status" />
        <ChipSelect v-model="filter.owner" label="Owner" :options="owners" />
        <label class="check"><input v-model="filter.overdue" type="checkbox" /> Overdue only</label>
    </div>

    <RecordBulkBar v-if="page.can_write" :incident="code" :category-subject="null" v-model:selection="selection" />
    <SelectionNote v-if="page.can_write" v-model:selection="selection" :codes="selectable" />

    <DataTable :caption="`Courses of Action in ${code}`">
        <template #head>
            <tr>
                <th v-if="page.can_write" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                <th scope="col">Code</th><th scope="col">Action</th><th scope="col">Status</th><th scope="col" class="hide-narrow">Owner</th><th scope="col">Due</th><th scope="col" class="hide-narrow">Review State</th><th scope="col" class="hide-narrow">Support</th>
            </tr>
        </template>
        <tr v-for="a in rows" :key="a.code" :class="highlightClass(a.tags)">
            <td v-if="page.can_write" class="check"><input type="checkbox" :aria-label="`Select ${a.code}`" :checked="selection.codes.has(a.code)" @change="selection = toggleOne(selection, a.code)" /></td>
            <td><Link class="code" :href="`/incidents/${code}/actions/${a.code}`">{{ a.code }}</Link></td>
            <td class="wrap">
                {{ a.name }}
                <span v-if="a.targets.length > 0" class="sub">{{ a.targets.map((t) => `${t.code} ${t.name}`).join(', ') }}</span>
                <TagChips :tags="a.tags" />
            </td>
            <td><StateBadge :table="states.actionStatus" :state="a.status" /></td>
            <td class="hide-narrow"><Author v-if="a.owner" :username="a.owner" /><span v-else class="muted">None</span></td>
            <td class="nowrap"><span :class="{ 'text-bad': a.overdue }">{{ a.due ? dueText(a) : 'None' }}</span></td>
            <td class="hide-narrow"><StateBadge :table="states.reviewState" :state="a.review_state" /></td>
            <td class="hide-narrow"><StateBadge v-if="a.support" :table="states.supportState" :state="a.support" /><span v-else class="muted small">Not needed</span></td>
        </tr>
        <tr v-if="rows.length === 0">
            <td :colspan="page.can_write ? 8 : 7">
                <EmptyState :title="counts.all === 0 ? 'No actions yet' : 'No actions match'" icon="shield">
                    {{ counts.all === 0 ? 'Record what responders did or plan to do, or let an Import or Agent propose them.' : 'Change the filters.' }}
                </EmptyState>
            </td>
        </tr>
        <template #foot>
            <Icon name="info" size="sm" />
            <span>Status is progress; Review State is whether the claim is accepted. Only a Done action needs Evidence (Support). Finishing an action never changes an Exposure's status by itself.</span>
        </template>
    </DataTable>
    <ListPager v-if="page.list.items.length > 0" :page="page" />
</template>
