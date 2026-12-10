<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { roleLabels } from '@/lib/incidents';
import { useAuth } from '@/lib/shared';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ incidents: App.Data.HomeIncidentData[]; total: number }>();

const user = useAuth();

// A column nobody on the list may open is noise, so it only shows when some row has a count.
const showReview = computed(() => props.incidents.some((i) => i.review !== null));
const showInvestigations = computed(() => props.incidents.some((i) => i.open_investigations !== null));
</script>

<template>
    <PageHeader :title="`Welcome, ${user.display_name}`" />
    <div class="stack">
        <DataTable v-if="incidents.length > 0" caption="Your Incidents, most recently updated first">
            <template #head>
                <tr>
                    <th scope="col">Incident</th><th scope="col">Your Roles</th>
                    <th v-if="showReview" scope="col" class="num">Needing review</th>
                    <th v-if="showInvestigations" scope="col" class="num">Open Investigations</th>
                </tr>
            </template>
            <tr v-for="incident in incidents" :key="incident.reference">
                <td>
                    <Link :href="`/incidents/${incident.reference}`" class="mono">{{ incident.reference }}</Link>
                    {{ incident.title }}
                </td>
                <td>
                    <span v-if="incident.roles.length > 0" class="row row--wrap">
                        <Badge v-for="role in incident.roles" :key="role" tone="plain" icon="user">{{ roleLabels[role] }}</Badge>
                    </span>
                    <Badge v-else-if="user.is_admin" tone="plain" icon="admin">Administrator</Badge>
                </td>
                <td v-if="showReview" class="num">
                    <span v-if="incident.review === null" class="muted">n/a</span>
                    <Link v-else-if="incident.review > 0" :href="`/incidents/${incident.reference}/review`">{{ incident.review }}</Link>
                    <span v-else class="muted">0</span>
                </td>
                <td v-if="showInvestigations" class="num">
                    <span v-if="incident.open_investigations === null" class="muted">n/a</span>
                    <Link v-else-if="incident.open_investigations > 0" :href="`/incidents/${incident.reference}/investigations`">{{ incident.open_investigations }}</Link>
                    <span v-else class="muted">0</span>
                </td>
            </tr>
            <template #foot>
                <span v-if="total > incidents.length">Showing {{ incidents.length }} of {{ total }}. <Link href="/incidents">All Incidents</Link></span>
                <Link v-else href="/incidents">All Incidents</Link>
            </template>
        </DataTable>
        <EmptyState v-else-if="user.is_admin" title="No Incidents yet" icon="incidents">
            Create the first Incident, then grant Roles on it.
            <template #action><Btn variant="primary" icon="plus" href="/incidents">Create an Incident</Btn></template>
        </EmptyState>
        <EmptyState v-else title="No Incidents for you yet" icon="incidents">
            An Incident appears here once you hold a Role on it. An Administrator, or an Investigator on that Incident, can grant you one.
        </EmptyState>
    </div>
</template>
