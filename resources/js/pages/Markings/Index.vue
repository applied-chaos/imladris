<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import MarkingsDialog from '@/components/markings/MarkingsDialog.vue';
import { rank } from '@/components/markings/markings';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import RecordBulkBar from '@/components/records/RecordBulkBar.vue';
import SelectionNote from '@/components/records/SelectionNote.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { emptySelection, pageSelected, type Selection, toggleOne, togglePage } from '@/lib/bulk';
import { plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ markings: App.Data.MarkingsPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const selection = ref<Selection>(emptySelection);
// Restricted Evidence shows no label; bulk Tag changes on it need read access the page cannot vouch for.
const selectable = computed(() => props.markings.rows.filter((row) => row.label !== null).map((row) => row.code));
const editing = ref<App.Data.MarkingRowData | null>(null);

// An export keeps a record only while its TLP is no stricter than the ceiling, which defaults to the Incident's TLP.
const aboveDefault = computed(() => props.markings.rows.filter((row) => rank('TLP', row.tlp) > rank('TLP', props.markings.default_tlp)));

function overrideNote(row: App.Data.MarkingRowData): string {
    if (row.tlp_inherited && row.pap_inherited) {
        return `Inherited from ${code.value}`;
    }
    if (!row.tlp_inherited && !row.pap_inherited) {
        return 'TLP and PAP overridden';
    }
    return row.tlp_inherited ? 'PAP overridden, TLP inherited' : 'TLP overridden, PAP inherited';
}

function saved(): void {
    editing.value = null;
    router.reload({ only: ['markings'] });
}
</script>

<template>
    <PageHeader title="Markings">
        <template #meta>
            <span>Every marked record of {{ code }}, inherited markings included</span>
            <span>{{ plural(markings.inheriting, 'record') }} {{ markings.inheriting === 1 ? 'follows' : 'follow' }} the default</span>
        </template>
    </PageHeader>

    <LiveBanner />

    <div class="stack top">
        <Alert tone="info" icon="ceiling">
            <p>
                <b>Export effect.</b>
                With the default ceiling (TLP:{{ markings.default_tlp }}),
                <template v-if="aboveDefault.length > 0">{{ aboveDefault.map((row) => row.code).join(', ') }} {{ aboveDefault.length === 1 ? 'is' : 'are' }} stricter and left out of Reports and Timeline exports. Raise the ceiling to include {{ aboveDefault.length === 1 ? 'it' : 'them' }}.</template>
                <template v-else>no record listed is stricter, so none is left out of Reports and Timeline exports.</template>
            </p>
        </Alert>
        <RecordBulkBar v-if="markings.can_edit" :incident="code" :category-subject="null" v-model:selection="selection" />
        <SelectionNote v-if="markings.can_edit" v-model:selection="selection" :codes="selectable" />
        <DataTable v-if="markings.rows.length > 0" :caption="`Markings of every record of ${code}`">
            <template #head>
                <tr>
                    <th v-if="markings.can_edit" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                    <th scope="col">Code</th>
                    <th scope="col">Record</th>
                    <th scope="col">Markings</th>
                    <th v-if="markings.can_edit" scope="col"><span class="sr">Actions</span></th>
                </tr>
            </template>
            <tr v-for="row in markings.rows" :key="row.code">
                <td v-if="markings.can_edit" class="check"><input type="checkbox" :aria-label="`Select ${row.code}`" :checked="selection.codes.has(row.code)" :disabled="row.label === null" @change="selection = toggleOne(selection, row.code)" /></td>
                <td><Code :code="row.code" :incident="code" /></td>
                <td class="wrap">
                    <Badge square>{{ row.type_label }}</Badge> {{ row.label ?? 'Restricted' }}
                    <span class="sub">{{ overrideNote(row) }}</span>
                </td>
                <td><RecordMarkings :tlp="row.tlp" :pap="row.pap" :tlp-inherited="row.tlp_inherited" :pap-inherited="row.pap_inherited" :incident="code" /></td>
                <td v-if="markings.can_edit" class="num"><Btn size="sm" @click="editing = row">Change<span class="sr"> markings of {{ row.code }}</span></Btn></td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No marked record yet" icon="tag">Records appear here once the Incident has Observations, Evidence or claims. An Analyst can make a single record stricter from its page.</EmptyState>
    </div>

    <details class="how-details">
        <summary>How markings are decided</summary>
        <Panel>
            <div class="stack">
                <p class="small">Each record has a TLP and a PAP. A record with no override of its own shows the Incident default, drawn with an outline. An override is drawn solid.</p>
                <dl class="dl how">
                    <dt>Incident default</dt>
                    <dd><MarkingGroup :tlp="markings.default_tlp" :pap="markings.default_pap" /><span class="muted">{{ code }}, set by a Lead</span></dd>
                    <dt>Inherited</dt>
                    <dd><RecordMarkings :tlp="markings.default_tlp" :pap="markings.default_pap" tlp-inherited pap-inherited :incident="code" /><span class="muted">follows the default if it changes</span></dd>
                    <dt>Overridden</dt>
                    <dd><span class="markings"><MarkingBadge kind="TLP" value="AMBER+STRICT" /><MarkingBadge kind="PAP" :value="markings.default_pap" :inherited-from="code" /></span><span class="muted">TLP only</span></dd>
                </dl>
                <ul class="small rules">
                    <li>Analysts and Agents may make a marking stricter. Only a Lead who is a person may loosen one.</li>
                    <li>Every change is audited with its author and the markings before and after.</li>
                    <li>Stored Evidence is frozen except its markings, so a marking can change without touching the file.</li>
                    <li>An export leaves out records stricter than its Export Ceiling.</li>
                </ul>
            </div>
        </Panel>
    </details>

    <MarkingsDialog v-if="editing" :open="true" :incident="code" :record="editing" :label="editing.label ?? undefined" :may-loosen="markings.can_loosen" @close="editing = null" @saved="saved" @stale="router.reload({ only: ['markings'] })" />
</template>

<style scoped>
.top {
    margin-bottom: 24px;
}
.how-details > summary {
    cursor: pointer;
    margin-bottom: 12px;
    font-weight: 500;
}
.how {
    grid-template-columns: 120px minmax(0, 1fr);
}
.rules {
    margin: 0;
    padding-left: 20px;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
</style>
