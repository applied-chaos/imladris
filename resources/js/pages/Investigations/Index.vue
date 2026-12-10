<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { investigationHref, statusLabels, statusTones, windowText } from '@/lib/investigations';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ investigations: App.Data.InvestigationListData }>();

const incident = computed(() => props.investigations.incident);
const status = ref<App.Investigations.InvestigationStatus | ''>(props.investigations.status ?? '');
const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Investigations' }]);

function filter(): void {
    router.get(`/incidents/${incident.value.reference}/investigations`, status.value === '' ? {} : { status: status.value }, { preserveState: true });
}
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Investigations for ${incident.reference}`" />
    <div class="stack">
        <Explainer id="investigations">An Investigation is one question about an Incident; its Briefing is where people and Agents pick the work up.</Explainer>

        <search>
            <form class="row row--wrap row--top" @submit.prevent="filter">
                <Field v-slot="{ id }" label="Status">
                    <select :id="id" v-model="status" class="select" @change="filter">
                        <option value="">All</option>
                        <option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
                    </select>
                </Field>
            </form>
        </search>

        <DataTable v-if="investigations.items.length > 0" caption="Investigations on this Incident, by reference">
            <template #head>
                <tr>
                    <th scope="col">Reference</th><th scope="col">Question</th><th scope="col">Status</th><th scope="col">Window (UTC)</th>
                    <th scope="col" class="num">Open questions</th><th scope="col" class="num">Runs</th><th scope="col" class="num">Assertions</th><th scope="col">Updated (UTC)</th>
                </tr>
            </template>
            <tr v-for="item in investigations.items" :key="item.id">
                <td class="mono nowrap"><Link :href="investigationHref(incident.reference, item.reference)">{{ item.reference }}</Link></td>
                <td>{{ item.question }}</td>
                <td><Badge :tone="statusTones[item.status]">{{ statusLabels[item.status] }}</Badge></td>
                <td class="nowrap">{{ windowText(item) }}</td>
                <td class="num">{{ item.open_question_count }}</td>
                <td class="num">{{ item.run_count }}</td>
                <td class="num">{{ item.assertion_count }}</td>
                <td class="nowrap"><Time :at="item.recorded_at" /></td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Investigations found" icon="assertions">
            <p>Open one from a terminal: <code>imladris investigation open {{ incident.reference }} --question "..." --entity ENT-1</code> <CopyButton :text="`imladris investigation open ${incident.reference} --question &quot;...&quot; --entity ENT-1`" /></p>
        </EmptyState>
        <p v-if="investigations.truncated" class="muted">Showing the first {{ investigations.items.length }} Investigations.</p>
    </div>
</template>
