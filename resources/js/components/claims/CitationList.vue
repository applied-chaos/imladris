<script setup lang="ts">
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Excerpt from '@/components/ui/Excerpt.vue';
import Hash from '@/components/ui/Hash.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import * as states from '@/lib/states';
import { kindLabel } from './claims';

/**
 * A claim's Citations with Stance and Review State always visible: proposed and refuting ones are never hidden.
 * `ends` maps a cited claim's code to how its chain ends, from the server's support tree.
 */
const props = defineProps<{
    caption: string;
    incident: string;
    citations: App.Data.FindingCitationData[];
    ends: Record<string, App.Findings.Support.BranchEnd | null>;
    canWrite: boolean;
}>();
const emit = defineEmits<{ withdraw: [citation: App.Data.FindingCitationData] }>();

function via(citation: App.Data.FindingCitationData): string {
    const end = props.ends[citation.target];
    if (end === 'no_evidence') {
        return 'cites no Evidence';
    }
    return end === 'cycle' ? 'cycle' : 'via Evidence';
}
</script>

<template>
    <DataTable :caption="caption">
        <template #head>
            <tr>
                <th scope="col">Target</th><th scope="col">Stance</th><th scope="col">Locator and excerpt</th><th scope="col">Review</th><th scope="col" class="num">SHA-256</th>
                <th v-if="canWrite" scope="col"><span class="sr">Actions</span></th>
            </tr>
        </template>
        <tr v-for="c in citations" :id="`c-${c.target}`" :key="c.id">
            <td>
                <Code :code="c.target" :incident="incident" />
                <span class="sub">{{ c.kind === 'evidence' ? c.note || kindLabel.evidence : kindLabel[c.kind] }}</span>
            </td>
            <td><StateBadge :table="states.stance" :state="c.stance" square /></td>
            <td class="wrap">
                <template v-if="c.restricted">Restricted Evidence</template>
                <template v-else-if="c.kind === 'evidence'">
                    {{ c.locator }}<Excerpt v-if="c.excerpt" :text="c.excerpt" />
                </template>
                <template v-else>
                    {{ c.label }}<span v-if="c.note" class="sub">{{ c.note }}</span>
                    <span v-if="c.locator" class="sub">{{ c.locator }}</span><Excerpt v-if="c.excerpt" :text="c.excerpt" />
                </template>
                <span v-if="c.review_state === 'proposed'" class="sub">Not counted until accepted</span>
                <span v-else-if="c.review_state === 'rejected'" class="sub">Rejected, breaks Support until withdrawn</span>
            </td>
            <td><StateBadge :table="states.reviewState" :state="c.review_state" /></td>
            <td class="num">
                <Hash v-if="c.sha256 !== null" :value="c.sha256" copy />
                <Btn v-else-if="c.review_state === 'proposed'" size="sm" :href="`/incidents/${incident}/review?select=${c.target}`">Review</Btn>
                <span v-else class="muted">{{ via(c) }}</span>
            </td>
            <td v-if="canWrite" class="num"><Btn size="sm" variant="ghost" icon="x" icon-only :aria-label="`Withdraw Citation of ${c.target}`" @click="emit('withdraw', c)" /></td>
        </tr>
        <tr v-if="citations.length === 0"><td :colspan="canWrite ? 6 : 5" class="muted">This Finding cites nothing yet, so it is Unsupported.</td></tr>
    </DataTable>
</template>
