<script setup lang="ts">
import { computed, onMounted } from 'vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { scrollToCode } from '@/lib/focus';
import * as states from '@/lib/states';

/** SCR-OBS-DETAIL Relationships: both directions of an Observation's live Relationships, proposed ones included and labelled. */
const props = defineProps<{ incident: string; observation: string; outgoing: App.Data.RelationshipData[]; incoming: App.Data.RelationshipData[]; focus?: string | null | undefined }>();

const rows = computed(() =>
    [
        ...props.incoming.map((r) => ({ r, direction: 'incoming', other: r.source })),
        ...props.outgoing.map((r) => ({ r, direction: 'outgoing', other: r.target })),
    ].sort((a, b) => a.r.code.localeCompare(b.r.code)),
);

onMounted(() => scrollToCode(props.focus));
</script>

<template>
    <section aria-labelledby="h-rel" class="mb-28">
        <div class="section-title mt-0">
            <h2 id="h-rel">Relationships</h2>
            <slot name="actions" />
        </div>
        <DataTable :caption="`Relationships of ${observation}`">
            <template #head>
                <tr><th scope="col">Code</th><th scope="col">Type</th><th scope="col">Other Observation</th><th scope="col">Review State</th><th scope="col" class="num">Citations</th></tr>
            </template>
            <tr v-for="row in rows" :id="row.r.code" :key="row.r.code" :class="{ 'is-focus': focus === row.r.code }">
                <td><Code :code="row.r.code" :incident="incident" /></td>
                <td><code>{{ row.r.type }}</code><span class="sub">{{ row.direction }}</span></td>
                <td><Code :code="row.other.code" :incident="incident" /><span class="sub">{{ row.other.name }}<template v-if="row.r.author_kind === 'agent'">, recorded by {{ row.r.created_by }}</template></span></td>
                <td><StateBadge :table="states.reviewState" :state="row.r.review_state" /></td>
                <td class="num">{{ row.r.citations.length }}</td>
            </tr>
            <tr v-if="rows.length === 0"><td colspan="5" class="muted">No Relationships recorded for {{ observation }}.</td></tr>
        </DataTable>
    </section>
</template>
