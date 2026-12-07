<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ChipSelect from '@/components/claims/ChipSelect.vue';
import { type IndicatorFilter, listUrl, narrowPattern, narrowValidity, patternExcerpt, patternLabel, patternTypes } from '@/components/indicators/indicators';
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

const props = defineProps<{ page: App.Data.IndicatorListPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const counts = computed(() => props.page.list.counts);
const filter = computed<IndicatorFilter>(() => ({ pattern_type: props.page.pattern_type ?? '', valid: props.page.valid ?? '', filter: props.page.filter }));
const draft = ref(props.page.filter);
const selection = ref<Selection>(emptySelection);
const selectable = computed(() => props.page.list.items.map((i) => i.code));
const filtered = computed(() => filter.value.pattern_type !== '' || filter.value.valid !== '' || props.page.filter !== '');

function go(next: IndicatorFilter): void {
    router.get(listUrl(code.value, next), {}, { preserveScroll: true, preserveState: true, only: ['page'] });
}

const validity = computed({
    get: () => filter.value.valid,
    set: (value: string) => go({ ...filter.value, valid: narrowValidity(value) }),
});
const segments = computed(() => [
    { value: '', label: 'All', count: counts.value.all },
    { value: 'current', label: 'Current', count: counts.value.current },
    { value: 'expired', label: 'Expired', count: counts.value.expired },
]);
function search(): void {
    go({ ...filter.value, filter: draft.value.trim() });
}
const types = patternTypes.map((t) => ({ value: t, label: patternLabel[t] }));
const typeFilter = computed({
    get: () => filter.value.pattern_type,
    set: (value: string) => go({ ...filter.value, pattern_type: narrowPattern(value) }),
});
</script>

<template>
    <PageHeader title="Indicators">
        <template #meta>
            <span>{{ code }} {{ incident.title }}</span>
            <span>{{ plural(counts.all, 'Indicator') }}</span>
            <Badge v-if="counts.expired > 0" tone="warn" icon="clock">{{ counts.expired }} expired</Badge>
        </template>
        <template v-if="page.can_write" #actions>
            <Btn variant="primary" icon="plus" :href="`/incidents/${code}/indicators/new`">New Indicator</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <form class="toolbar" @submit.prevent="search">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="draft" class="input" type="search" placeholder="Search, or field:value (tag:x, -state:rejected)" aria-label="Filter Indicators" />
        </label>
        <Btn size="sm" type="submit">Filter</Btn>
    </form>
    <p v-if="page.filter_error" class="small mb-12" role="alert" style="color: var(--danger, #b42318)">{{ page.filter_error }}</p>
    <div class="toolbar" role="toolbar" aria-label="Filter Indicators">
        <Segmented v-model="validity" :options="segments" label="Validity" />
        <ChipSelect v-model="typeFilter" label="Pattern type" :options="types" />
    </div>

    <RecordBulkBar v-if="page.can_write" :incident="code" :category-subject="null" v-model:selection="selection" />
    <SelectionNote v-if="page.can_write" v-model:selection="selection" :codes="selectable" />

    <DataTable :caption="`Indicators in ${code}`">
        <template #head>
            <tr>
                <th v-if="page.can_write" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                <th scope="col">Code</th><th scope="col">Indicator</th><th scope="col">Type</th><th scope="col" class="hide-narrow">Validity</th><th scope="col" class="hide-narrow">Review State</th><th scope="col" class="hide-narrow">Support</th><th scope="col" class="hide-narrow">Author</th>
            </tr>
        </template>
        <tr v-for="i in page.list.items" :key="i.code" :class="highlightClass(i.tags)">
            <td v-if="page.can_write" class="check"><input type="checkbox" :aria-label="`Select ${i.code}`" :checked="selection.codes.has(i.code)" @change="selection = toggleOne(selection, i.code)" /></td>
            <td><Link class="code" :href="`/incidents/${code}/indicators/${i.code}`">{{ i.code }}</Link></td>
            <td class="wrap">
                {{ i.name }}
                <span class="sub mono">{{ patternExcerpt(i.pattern) }}</span>
                <TagChips :tags="i.tags" />
            </td>
            <td class="nowrap">{{ patternLabel[i.pattern_type] }}</td>
            <td class="hide-narrow nowrap"><Badge v-if="i.expired" tone="warn" icon="clock">Expired</Badge><span v-else class="muted">Current</span></td>
            <td class="hide-narrow"><StateBadge :table="states.reviewState" :state="i.review_state" /></td>
            <td class="hide-narrow"><StateBadge :table="states.supportState" :state="i.support" /></td>
            <td class="hide-narrow"><Author :username="i.author" /></td>
        </tr>
        <tr v-if="page.list.items.length === 0">
            <td :colspan="page.can_write ? 8 : 7">
                <EmptyState :title="filtered ? 'No Indicators match' : 'No Indicators yet'" icon="fingerprint">
                    {{ filtered ? 'Change the filters.' : 'Record detection content built on what the Incident found, or let an Import or Agent propose it.' }}
                </EmptyState>
            </td>
        </tr>
        <template #foot>
            <Icon name="info" size="sm" />
            <span>An Indicator is a claim beside Verdicts, not a replacement. It needs Support from Evidence to be accepted or exported. An expired one is still exported with its validity window.</span>
        </template>
    </DataTable>
    <ListPager v-if="page.list.items.length > 0" :page="page" />
</template>
