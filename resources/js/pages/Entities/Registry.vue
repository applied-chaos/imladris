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
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { kindLabels, kinds } from '@/lib/entities';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{
    entities: App.Data.EntityData[];
    next_cursor: string | null;
    filters: { kind: App.Entities.EntityKind | null; q: string };
}>();

const form = reactive({ kind: props.filters.kind ?? '', q: props.filters.q });

function query(cursor?: string): Record<string, string> {
    const params: Record<string, string> = {};
    if (form.kind !== '') {
        params.kind = form.kind;
    }
    if (form.q.trim() !== '') {
        params.q = form.q.trim();
    }
    if (cursor !== undefined) {
        params.cursor = cursor;
    }
    return params;
}

function search(): void {
    router.get('/entities', query(), { preserveState: true });
}

function nextHref(cursor: string): string {
    return `/entities?${new URLSearchParams(query(cursor)).toString()}`;
}

function primary(entity: App.Data.EntityData): string {
    const first = entity.identifiers[0];
    return first === undefined ? '' : first.value;
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Entities' }]" title="Entities" />
    <div class="stack">
        <Explainer id="entities">Entities are the servers, applications, accounts and other things investigations talk about. A name or address belongs to an Entity only for a period, so the same address can name different Entities at different times.</Explainer>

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
            <Btn type="submit">Filter</Btn>
        </form>
        </search>

        <DataTable v-if="entities.length > 0" caption="Entities">
            <template #head>
                <tr>
                    <th scope="col">Reference</th><th scope="col">Name</th><th scope="col">Kind</th><th scope="col">First identifier</th>
                    <th scope="col" class="num">Identifiers</th><th scope="col" class="num">Revision</th><th scope="col">Recorded (UTC)</th>
                </tr>
            </template>
            <tr v-for="entity in entities" :key="entity.id">
                <td class="mono"><Link :href="`/entities/${entity.reference}`">{{ entity.reference }}</Link></td>
                <td>{{ entity.name }}</td>
                <td><Badge tone="plain">{{ kindLabels[entity.kind] }}</Badge></td>
                <td class="mono">{{ primary(entity) }}</td>
                <td class="num">{{ entity.identifiers.length }}</td>
                <td class="num">{{ entity.revision_number }}</td>
                <td class="nowrap"><Time :at="entity.recorded_at" /></td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Entities found" icon="search">
            <p>Nothing matches. Entities are registered through the API and CLI: <code>imladris entity import</code> loads an estate inventory.</p>
        </EmptyState>

        <div v-if="next_cursor" class="row">
            <Link class="btn" :href="nextHref(next_cursor)">Next page</Link>
        </div>
    </div>
</template>
