<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Panel from '@/components/ui/Panel.vue';
import { actionTimeText, purposeLabels, statusIcons, statusLabels, statusTones } from '@/lib/actions';

defineProps<{ page: App.Data.ActionPage; showIncident?: boolean }>();
</script>

<template>
    <Panel title="Actions" :count="page.data.length" bare>
        <EmptyState v-if="page.data.length === 0" title="No Actions yet" :level="3">
            Record them with <code class="mono">imladris action record</code>.
        </EmptyState>
        <DataTable v-else caption="Actions, by reference" bare>
            <template #head>
                <tr>
                    <th scope="col">Reference</th>
                    <th v-if="showIncident" scope="col">Incident</th>
                    <th scope="col">What</th>
                    <th scope="col">Who</th>
                    <th scope="col">Purpose</th>
                    <th scope="col">Status</th>
                    <th scope="col">Time</th>
                    <th scope="col">Targets</th>
                    <th scope="col" class="hide-narrow">Verified by</th>
                </tr>
            </template>
            <tr v-for="action in page.data" :key="action.id">
                <td class="mono nowrap">{{ action.reference }}</td>
                <td v-if="showIncident"><Link :href="`/incidents/${action.incident_reference}`" class="mono">{{ action.incident_reference }}</Link></td>
                <td>{{ action.summary }}<span v-if="action.outcome" class="muted"> ({{ action.outcome }})</span></td>
                <td class="nowrap">{{ action.actor }}</td>
                <td>{{ purposeLabels[action.purpose] }}</td>
                <td>
                    <Badge :tone="statusTones[action.status]" :icon="statusIcons[action.status]">{{ statusLabels[action.status] }}</Badge>
                    <Badge v-if="action.verification_unsupported" tone="warn" title="Every Observation that showed the result has been retracted">Verification unsupported</Badge>
                </td>
                <td>{{ actionTimeText(action) }}</td>
                <td>
                    <Link v-for="target in action.targets" :key="target.id" :href="`/entities/${target.reference}`" class="cite nowrap">{{ target.name }}</Link>
                </td>
                <td class="hide-narrow">
                    <span v-for="observation in action.supporting" :key="observation.id" class="mono cite">{{ observation.reference }}</span>
                    <span v-if="action.supporting.length === 0" class="muted">None</span>
                </td>
            </tr>
        </DataTable>
        <p v-if="page.next_cursor" class="muted more">More Actions exist than are shown here: list them with <code class="mono">imladris action list</code>.</p>
    </Panel>
</template>

<style scoped>
.cite { display: block; }
.more { padding: 8px 16px; margin: 0; }
</style>
