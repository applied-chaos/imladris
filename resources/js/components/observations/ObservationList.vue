<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Panel from '@/components/ui/Panel.vue';
import { citationHref, methodLabels, methodTones, observationTitle, occurredText, skewLabel, skewText } from '@/lib/observations';

defineProps<{ page: App.Data.ObservationPage; title?: string; showIncident?: boolean }>();
</script>

<template>
    <Panel :title="title ?? 'Observations'" :count="page.data.length" bare>
        <EmptyState v-if="page.data.length === 0" title="No Observations yet" :level="3">
            Submit them with <code class="mono">imladris observation import</code>.
        </EmptyState>
        <DataTable v-else caption="Observations, by reference" bare>
            <template #head>
                <tr>
                    <th scope="col">Reference</th>
                    <th v-if="showIncident" scope="col">Incident</th>
                    <th scope="col">What</th>
                    <th scope="col">Time</th>
                    <th scope="col">Cites</th>
                    <th scope="col">Entities</th>
                    <th scope="col">Method</th>
                </tr>
            </template>
            <tr v-for="observation in page.data" :key="observation.id">
                <td class="mono nowrap">{{ observation.reference }}</td>
                <td v-if="showIncident"><Link :href="`/incidents/${observation.incident_reference}`" class="mono">{{ observation.incident_reference }}</Link></td>
                <td>
                    <s v-if="observation.retraction" :title="`Retracted: ${observation.retraction.reason}`">{{ observationTitle(observation) }}</s>
                    <template v-else>{{ observationTitle(observation) }}</template>
                    <Badge v-if="observation.retraction" tone="bad" :title="observation.retraction.reason">Retracted<template v-if="observation.retraction.replaced_by">, see {{ observation.retraction.replaced_by }}</template></Badge>
                    <Badge v-if="observation.class_deprecated" tone="warn">Deprecated class</Badge>
                    <span v-if="observation.class_name && observation.summary" class="muted"> ({{ observation.class_name }})</span>
                </td>
                <td class="nowrap">
                    {{ occurredText(observation.time) }}
                    <Badge v-if="observation.time.skew" tone="info" :title="skewText(observation.time) ?? ''">{{ skewLabel(observation.time.skew) }}</Badge>
                </td>
                <td>
                    <Link v-for="citation in observation.evidence" :key="`${citation.evidence_item_id}|${citation.reference}`" :href="citationHref(observation.incident_reference, citation)" class="mono cite">{{ citation.evidence_reference }} {{ citation.reference }}</Link>
                </td>
                <td>
                    <Link v-for="entity in observation.entities" :key="`${entity.id}|${entity.role}`" :href="`/entities/${entity.reference}`" class="cite">{{ entity.name }}<template v-if="entity.role"> ({{ entity.role }})</template></Link>
                </td>
                <td><Badge :tone="methodTones[observation.method]">{{ methodLabels[observation.method] }}</Badge></td>
            </tr>
        </DataTable>
        <p v-if="page.next_cursor" class="muted more">More Observations exist than are shown here: list them with <code class="mono">imladris observation list</code>.</p>
    </Panel>
</template>

<style scoped>
.cite { display: block; }
.more { padding: 8px 16px; margin: 0; }
</style>
