<script setup lang="ts">
import { onMounted, ref } from 'vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { api } from '@/lib/api';
import { scrollToCode } from '@/lib/focus';
import { errorMessage } from '@/lib/format';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';
import ConfidenceBar from './ConfidenceBar.vue';

/** SCR-OBS-DETAIL Verdicts: loads the Observation's Verdicts itself, so the page that mounts it passes only codes. */
const props = defineProps<{ incident: string; observation: string; kind: string; canWrite: boolean; focus?: string | null | undefined }>();

const verdicts = ref<App.Data.VerdictData[] | null>(null);
const failure = ref<string | null>(null);

onMounted(async () => {
    try {
        verdicts.value = await api.get<App.Data.VerdictData[]>(`/api/incidents/${props.incident}/verdicts?observation=${props.observation}`);
        await scrollToCode(props.focus);
    } catch (error) {
        failure.value = errorMessage(error);
    }
});
</script>

<template>
    <section aria-labelledby="h-vd" class="mb-28">
        <div class="section-title mt-0">
            <h2 id="h-vd">Verdicts</h2>
            <Btn v-if="canWrite" size="sm" icon="plus" :href="`/incidents/${incident}/observations/${observation}/verdicts/new`">Add Verdict</Btn>
        </div>
        <p v-if="failure" class="error-text" role="alert">{{ failure }}</p>
        <p v-else-if="verdicts === null" class="muted small" role="status">Loading Verdicts</p>
        <DataTable v-else-if="verdicts.length > 0" :caption="`Verdicts on ${observation}`">
            <template #head>
                <tr><th scope="col">Code</th><th scope="col">Verdict</th><th scope="col">Confidence</th><th scope="col">Review State</th><th scope="col">Author</th><th scope="col">Tags</th><th scope="col" class="num">Citations</th><th scope="col" class="num">Created (UTC)</th></tr>
            </template>
            <tr v-for="v in verdicts" :id="v.code" :key="v.code" :class="[highlightClass(v.tags), { 'is-focus': focus === v.code }]">
                <td><Code :code="v.code" :incident="incident" /></td>
                <td><StateBadge :table="states.verdict" :state="v.verdict" /></td>
                <td><ConfidenceBar :value="v.confidence" /></td>
                <td><StateBadge :table="states.reviewState" :state="v.review_state" /></td>
                <td><Author :username="v.created_by" /></td>
                <td><TagEditor :incident="incident" :url="`/api/incidents/${incident}/verdicts/${v.code}/tags`" :tags="v.tags" :can-write="canWrite" /></td>
                <td class="num">{{ v.citations.length }}</td>
                <td class="num"><Time :at="v.created_at" /></td>
            </tr>
        </DataTable>
        <div v-else class="panel">
            <EmptyState :title="`No Verdict on this ${kind} yet`" icon="v-unknown">
                A Verdict is a claim with its own Citations. Add one when Evidence shows whether {{ observation }} is malicious, suspicious or benign.
            </EmptyState>
        </div>
    </section>
</template>
