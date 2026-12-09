<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { assertionHref, typeLabels } from '@/lib/assertions';
import { changeSummary, dispositionLabels, dispositionTones, singleSourceWarning, statusLabels, statusTones, supportText } from '@/lib/reviews';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ queue: App.Data.ReviewQueueData }>();

const incident = computed(() => props.queue.incident);
const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Review queue' }]);
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Review queue for ${incident.reference}`" />
    <div class="stack">
        <Explainer id="review-queue">These Assertions have never been reviewed, or are stale: revised since their latest Review, or with a Retraction, Clock-skew Correction, refutation or Purge behind them since. Stale ones come first. Withdrawn Assertions are left out.</Explainer>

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
        <EmptyState v-else title="Nothing needs review" icon="assertions">
            <p>Every Assertion on this Incident has been reviewed and nothing behind them has changed since.</p>
        </EmptyState>
        <p v-if="queue.truncated" class="muted">Showing the first {{ queue.items.length }} Assertions.</p>
    </div>
</template>
