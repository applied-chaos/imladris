<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { assertionHref, typeLabels } from '@/lib/assertions';
import { changeSummary, dispositionLabels, dispositionTones, singleSourceWarning, statusLabels, statusTones, supportText } from '@/lib/reviews';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ queue: App.Data.ReviewQueueData }>();

const incident = computed(() => props.queue.incident);
const canClear = computed(() => incident.value.capabilities.includes('assertion.review'));
const notes = reactive<Record<string, string>>({});
const clearing = ref<string | null>(null);
const clearError = ref<string | undefined>();

async function clear(review: App.Data.RedactionReviewData): Promise<void> {
    clearing.value = review.id;
    clearError.value = undefined;
    try {
        await api.post<App.Data.RedactionReviewData>(`/api/v1/incidents/${incident.value.reference}/redaction-reviews/${review.id}/clear`, { note: notes[review.id] ?? '' });
        router.reload();
    } catch (error) {
        clearError.value = error instanceof ApiError ? error.message : 'The review could not be cleared. Try again.';
    } finally {
        clearing.value = null;
    }
}

const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Review queue' }]);
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Review queue for ${incident.reference}`" />
    <div class="stack">
        <Explainer id="review-queue">These Assertions have never been reviewed, or are stale: revised since their latest Review, or with a Retraction, Clock-skew Correction, refutation or Purge behind them since. Stale ones come first. Withdrawn Assertions are left out.</Explainer>

        <Panel v-if="queue.redactions.length > 0" title="Redaction review" :count="queue.redactions.length">
            <p class="muted">A Purge removed content these may quote. Their statements stay readable: decide whether each needs revising or withdrawing, then clear it with a note.</p>
            <Alert v-if="clearError" tone="bad">{{ clearError }}</Alert>
            <ul class="stack">
                <li v-for="review in queue.redactions" :key="review.id" class="stack">
                    <p>
                        <Badge tone="warn">{{ review.subject_type === 'assertion' ? 'Assertion' : 'Published Report' }}</Badge>
                        <Link v-if="review.subject_type === 'assertion'" :href="assertionHref(incident.reference, review.subject_reference)" class="mono">{{ review.subject_reference }}</Link>
                        <span v-else class="mono">{{ review.subject_reference }}</span>
                        <span class="muted"> after the Purge of <span class="mono">{{ review.purged_reference }}</span></span>
                    </p>
                    <form v-if="canClear" class="row" @submit.prevent="clear(review)">
                        <input v-model="notes[review.id]" class="input" type="text" required placeholder="What you decided" :aria-label="`Note for ${review.subject_reference}`" />
                        <Btn type="submit" :disabled="clearing === review.id || (notes[review.id] ?? '').trim() === ''">Clear</Btn>
                    </form>
                </li>
            </ul>
        </Panel>

        <DataTable v-if="queue.items.length > 0" caption="Assertions that need review, stale first">
            <template #head>
                <tr>
                    <th scope="col">Reference</th><th scope="col">Type</th><th scope="col">Claim</th><th scope="col">Review</th>
                    <th scope="col">Disposition</th><th scope="col">What changed</th><th scope="col">Independent Support</th>
                </tr>
            </template>
            <tr v-for="item in queue.items" :key="item.id">
                <td class="mono nowrap"><Link :href="assertionHref(incident.reference, item.reference)">{{ item.reference }}</Link></td>
                <td><Badge tone="plain">{{ typeLabels[item.revision.type] }}</Badge></td>
                <td>{{ item.revision.statement }} <Badge v-if="item.hypothesis" tone="proposed">Hypothesis</Badge></td>
                <td><Badge :tone="statusTones[item.review_status]">{{ statusLabels[item.review_status] }}</Badge></td>
                <td><Badge :tone="dispositionTones[item.disposition]">{{ dispositionLabels[item.disposition] }}</Badge></td>
                <td>
                    <template v-if="changeSummary(item.support_changes)">{{ changeSummary(item.support_changes) }}</template>
                    <span v-else class="muted">Nothing</span>
                </td>
                <td>
                    {{ supportText(item.independent_support) }}
                    <Badge v-if="item.independent_support.single_source" tone="warn" :title="singleSourceWarning">Single source</Badge>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else-if="queue.redactions.length === 0" title="Nothing needs review" icon="assertions">
            <p>Every Assertion on this Incident has been reviewed and nothing behind them has changed since.</p>
        </EmptyState>
        <p v-if="queue.truncated" class="muted">Showing the first {{ queue.items.length }} Assertions.</p>
    </div>
</template>
