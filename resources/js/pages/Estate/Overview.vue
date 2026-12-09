<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { kindLabels, kinds } from '@/lib/entities';
import { conflictLines, dimensionLabels, dimensions, dimensionValues, estateQuery, pendingLines, valueLabels, valueTones } from '@/lib/estate';
import { estateSummary } from '@/lib/vulnerabilities';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{
    rows: App.Data.EstateRowData[];
    next_cursor: string | null;
    filters: { kind: App.Entities.EntityKind | null; q: string; pending: boolean; vulnerable: boolean; values: Record<App.Estate.StateDimension, string> };
}>();

const form = reactive({ kind: props.filters.kind ?? '', q: props.filters.q, pending: props.filters.pending, vulnerable: props.filters.vulnerable, values: { ...props.filters.values } });

function search(): void {
    router.get('/estate', estateQuery(form), { preserveState: true });
}

function nextHref(cursor: string): string {
    return `/estate?${new URLSearchParams(estateQuery(form, cursor)).toString()}`;
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Estate' }]" title="Estate" />
    <div class="stack">
        <Explainer id="estate">Each server and application shows the latest accepted State Assertion for compromise, containment, remediation and coverage. A dimension nobody has accepted a State Assertion for reads Unknown, and "investigated, no evidence found" is not the same as not compromised. Proposals still waiting for review are listed under the value, never in place of it. The last column counts the Vulnerability Instances on the Entity and what accepted State Assertions say about them.</Explainer>

        <search>
        <form class="row row--wrap row--top" @submit.prevent="search">
            <Field v-slot="{ id }" label="Kind">
                <select :id="id" v-model="form.kind" class="select">
                    <option value="">All kinds</option>
                    <option v-for="kind in kinds" :key="kind" :value="kind">{{ kindLabels[kind] }}</option>
                </select>
            </Field>
            <Field v-slot="{ id }" label="Name or identifier">
                <input :id="id" v-model="form.q" class="input" type="search" maxlength="100" />
            </Field>
            <Field v-for="dimension in dimensions" :key="dimension" v-slot="{ id }" :label="dimensionLabels[dimension]">
                <select :id="id" v-model="form.values[dimension]" class="select">
                    <option value="">Any</option>
                    <option v-for="value in dimensionValues[dimension]" :key="value" :value="value">{{ valueLabels[value] }}</option>
                </select>
            </Field>
            <label class="row"><input v-model="form.pending" type="checkbox" /> Has a proposal to review</label>
            <label class="row"><input v-model="form.vulnerable" type="checkbox" /> Has a vulnerability</label>
            <Btn type="submit">Filter</Btn>
        </form>
        </search>

        <DataTable v-if="rows.length > 0" caption="Estate">
            <template #head>
                <tr>
                    <th scope="col">Entity</th><th scope="col">Kind</th>
                    <th v-for="dimension in dimensions" :key="dimension" scope="col">{{ dimensionLabels[dimension] }}</th>
                    <th scope="col">Vulnerabilities</th>
                </tr>
            </template>
            <tr v-for="row in rows" :key="row.entity.id">
                <td><Link :href="`/entities/${row.entity.reference}`"><span class="mono">{{ row.entity.reference }}</span> {{ row.entity.name }}</Link></td>
                <td><Badge tone="plain">{{ kindLabels[row.entity.kind] }}</Badge></td>
                <td v-for="state in row.states" :key="state.dimension">
                    <Badge :tone="valueTones[state.value]">{{ valueLabels[state.value] }}</Badge>
                    <Badge v-if="state.conflicts.length > 0" tone="bad" title="Other Incidents accepted a different reading">Conflict</Badge>
                    <div v-for="line in conflictLines(state)" :key="line" class="muted">Also read: {{ line }}</div>
                    <div v-if="state.current" class="muted">{{ state.current.reference }}, {{ state.current.incident }}</div>
                    <div v-for="line in pendingLines(state)" :key="line" class="muted">Proposed: {{ line }}</div>
                </td>
                <td>
                    <template v-if="row.vulnerabilities.instances > 0">
                        <div v-for="line in estateSummary(row.vulnerabilities)" :key="line">{{ line }}</div>
                    </template>
                    <span v-else class="muted">None recorded</span>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Entities found" icon="search">
            <p>Nothing matches. Entities are registered through the API and CLI; state is proposed as an <code>entity_state</code> Assertion in an Incident.</p>
        </EmptyState>

        <div v-if="next_cursor" class="row">
            <Link class="btn" :href="nextHref(next_cursor)">Next page</Link>
        </div>
    </div>
</template>
