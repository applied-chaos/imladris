<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ActionList from '@/components/actions/ActionList.vue';
import ObservationList from '@/components/observations/ObservationList.vue';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import {
    type IdentifierState,
    identifierChanges,
    identifierState,
    kindLabels,
    namespaceLabels,
    sortedIdentifiers,
    windowText,
} from '@/lib/entities';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ entity: App.Data.EntityData; revisions: App.Data.EntityRevisionData[]; observations: App.Data.ObservationPage; actions: App.Data.ActionPage }>();

const stateLabels: Record<IdentifierState, string> = { active: 'Active', ended: 'Ended', future: 'Starts later' };
const stateTones: Record<IdentifierState, 'ok' | 'plain' | 'info'> = { active: 'ok', ended: 'plain', future: 'info' };

const identifiers = computed(() => sortedIdentifiers(props.entity.identifiers));

// Revisions arrive newest first, so the one before revision i is the next element.
const history = computed(() =>
    props.revisions.map((revision, index) => ({
        revision,
        changes: identifierChanges(props.revisions[index + 1]?.identifiers ?? [], revision.identifiers),
    })),
);
</script>

<template>
    <RecordView section="Entities" list="/entities" :code="entity.reference" :title="entity.name" noun="Entity">
    <div class="stack">
        <p v-if="entity.merged_into">
            Merged into <Link :href="`/entities/${entity.merged_into}`">{{ entity.merged_into }}</Link>: references to {{ entity.reference }} mean that Entity.
        </p>
        <p v-if="entity.description">{{ entity.description }}</p>

        <Panel title="Identifiers" :count="identifiers.length" bare>
            <DataTable caption="Identifiers of this Entity, including ended ones" bare>
                <template #head>
                    <tr><th scope="col">Type</th><th scope="col">Value</th><th scope="col">Valid</th><th scope="col">Status</th><th scope="col">Source</th></tr>
                </template>
                <tr v-for="identifier in identifiers" :key="`${identifier.namespace}|${identifier.value}|${identifier.valid_from}|${identifier.valid_to}`">
                    <td>{{ namespaceLabels[identifier.namespace] }}</td>
                    <td class="mono">{{ identifier.value }}</td>
                    <td class="nowrap">{{ windowText(identifier) }}</td>
                    <td><Badge :tone="stateTones[identifierState(identifier)]" :icon="identifierState(identifier) === 'ended' ? 'history' : undefined">{{ stateLabels[identifierState(identifier)] }}</Badge></td>
                    <td>{{ identifier.source }}</td>
                </tr>
            </DataTable>
        </Panel>

        <ObservationList :page="observations" show-incident />

        <ActionList :page="actions" show-incident />

        <Panel title="History" :count="revisions.length">
            <ol class="history list-plain">
                <li v-for="{ revision, changes } in history" :key="revision.id">
                    <p>
                        <strong>Revision {{ revision.number }}</strong>
                        <span class="muted"> recorded <Time :at="revision.recorded_at" suffix /> by {{ revision.recorded_by }}<template v-if="revision.agent_run_id"> in Agent Run <code class="mono">{{ revision.agent_run_id }}</code></template></span>
                    </p>
                    <p v-if="revision.reason">{{ revision.reason }}</p>
                    <ul v-if="changes.added.length > 0 || changes.removed.length > 0" class="list-plain">
                        <li v-for="identifier in changes.removed" :key="`-${identifier.namespace}|${identifier.value}|${identifier.valid_from}|${identifier.valid_to}`">
                            <span class="sr">Removed </span><span aria-hidden="true">-</span> <span class="mono">{{ identifier.value }}</span> <span class="muted">{{ windowText(identifier) }}</span>
                        </li>
                        <li v-for="identifier in changes.added" :key="`+${identifier.namespace}|${identifier.value}|${identifier.valid_from}|${identifier.valid_to}`">
                            <span class="sr">Added </span><span aria-hidden="true">+</span> <span class="mono">{{ identifier.value }}</span> <span class="muted">{{ windowText(identifier) }}</span>
                        </li>
                    </ul>
                    <p v-else class="muted">Identifiers unchanged.</p>
                </li>
            </ol>
        </Panel>
    </div>
        <template #aside>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Kind</dt><dd>{{ kindLabels[entity.kind] }}</dd>
                    <dt>Revision</dt><dd>{{ entity.revision_number }}</dd>
                    <dt>Recorded</dt><dd><Time :at="entity.recorded_at" suffix /></dd>
                    <dt>By</dt><dd>{{ entity.recorded_by }}</dd>
                    <template v-if="entity.merged_into"><dt>Merged into</dt><dd><Link :href="`/entities/${entity.merged_into}`" class="mono">{{ entity.merged_into }}</Link></dd></template>
                </dl>
            </Panel>
        </template>
    </RecordView>
</template>
