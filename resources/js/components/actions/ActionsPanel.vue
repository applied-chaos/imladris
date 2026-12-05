<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import * as states from '@/lib/states';
import { actionsFor, dueText, relationLabel } from './actions';

/** Courses of Action aimed at one Host, User Account or Exposure; loads its own rows so the page passes only codes. */
const props = defineProps<{ incident: string; observation: string; kind: string; canWrite: boolean }>();

const actions = ref<App.Data.CourseOfActionData[] | null>(null);
const failure = ref<string | null>(null);

onMounted(async () => {
    try {
        const all = await api.get<App.Data.CourseOfActionListData>(`/api/incidents/${props.incident}/actions`);
        actions.value = actionsFor(all.items, props.observation);
    } catch (error) {
        failure.value = errorMessage(error);
    }
});
</script>

<template>
    <section aria-labelledby="h-actions" class="mb-28">
        <div class="section-title mt-0">
            <h2 id="h-actions">Actions</h2>
            <Btn v-if="canWrite" size="sm" icon="plus" :href="`/incidents/${incident}/actions/new?target=${observation}`">Add action</Btn>
        </div>
        <p v-if="failure" class="error-text" role="alert">{{ failure }}</p>
        <p v-else-if="actions === null" class="muted small" role="status">Loading actions</p>
        <DataTable v-else-if="actions.length > 0" :caption="`Courses of Action on ${observation}`">
            <template #head>
                <tr><th scope="col">Code</th><th scope="col">Action</th><th scope="col">Status</th><th scope="col" class="hide-narrow">Owner</th><th scope="col">Due</th></tr>
            </template>
            <tr v-for="a in actions" :key="a.code">
                <td><Link class="code" :href="`/incidents/${incident}/actions/${a.code}`">{{ a.code }}</Link></td>
                <td class="wrap">{{ a.name }}<span class="sub">{{ a.targets.filter((t) => t.code === observation).map((t) => relationLabel[t.relation]).join(', ') }} this {{ kind }}</span></td>
                <td><StateBadge :table="states.actionStatus" :state="a.status" /></td>
                <td class="hide-narrow"><Author v-if="a.owner" :username="a.owner" /><span v-else class="muted">None</span></td>
                <td class="nowrap"><span :class="{ 'text-bad': a.overdue }">{{ a.due ? dueText(a) : 'None' }}</span></td>
            </tr>
        </DataTable>
        <div v-else class="panel">
            <EmptyState :title="`No action targets this ${kind} yet`" icon="shield">
                Record what was or will be done about {{ observation }}, for example isolating or reimaging it.
            </EmptyState>
        </div>
    </section>
</template>
