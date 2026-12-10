<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { assertionHref, confidenceIcons, confidenceLabels, confidenceTones, linkGroups, typeLabels, types } from '@/lib/assertions';
import { formatInterval } from '@/lib/format';
import { dispositionIcons, dispositionLabels, dispositionTones, reviewQueueHref, statusLabels, statusTones } from '@/lib/reviews';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ assertions: App.Data.AssertionsListData }>();

const incident = computed(() => props.assertions.incident);
const type = ref<App.Assertions.AssertionType | ''>(props.assertions.type ?? '');
const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Assertions' }]);

function filter(): void {
    router.get(`/incidents/${incident.value.reference}/assertions`, type.value === '' ? {} : { type: type.value }, { preserveState: true });
}
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Assertions for ${incident.reference}`" />
    <div class="stack">
        <Explainer id="assertions">An Assertion is a claim backed by the Observations and Assertions it links; one with no supporting link is a Hypothesis.</Explainer>

        <p><Link :href="reviewQueueHref(incident.reference)">Review queue</Link></p>

        <search>
            <form class="row row--wrap row--top" @submit.prevent="filter">
                <Field v-slot="{ id }" label="Type">
                    <select :id="id" v-model="type" class="select" @change="filter">
                        <option value="">All types</option>
                        <option v-for="option in types" :key="option" :value="option">{{ typeLabels[option] }}</option>
                    </select>
                </Field>
            </form>
        </search>

        <DataTable v-if="assertions.items.length > 0" caption="Assertions on this Incident, by reference">
            <template #head>
                <tr>
                    <th scope="col">Reference</th><th scope="col">Type</th><th scope="col">Claim</th><th scope="col">About</th><th scope="col">When</th>
                    <th scope="col" class="num">Support</th><th scope="col" class="num">Against</th><th scope="col">Confidence</th><th scope="col">Disposition</th><th scope="col">Review</th><th scope="col" class="num">Revision</th><th scope="col">Recorded (UTC)</th>
                </tr>
            </template>
            <tr v-for="item in assertions.items" :key="item.id">
                <td class="mono nowrap"><Link :href="assertionHref(incident.reference, item.reference)">{{ item.reference }}</Link></td>
                <td><Badge tone="plain">{{ typeLabels[item.revision.type] }}</Badge></td>
                <td>
                    {{ item.revision.statement }}
                    <Badge v-if="item.revision.withdrawn" tone="bad">Withdrawn</Badge>
                    <Badge v-else-if="item.hypothesis" tone="proposed">Hypothesis</Badge>
                </td>
                <td>
                    <template v-if="item.revision.subject"><Link v-if="item.revision.subject.kind === 'entity'" :href="`/entities/${item.revision.subject.reference}`">{{ item.revision.subject.name }}</Link><span v-else>{{ item.revision.subject.name }}</span></template>
                    <template v-if="item.revision.object"> to <Link :href="`/entities/${item.revision.object.reference}`">{{ item.revision.object.name }}</Link></template>
                </td>
                <td class="nowrap">{{ formatInterval(item.revision.occurred, { openEnded: true }) }}</td>
                <td class="num">{{ linkGroups(item.revision.links).supports.length }}</td>
                <td class="num">{{ linkGroups(item.revision.links).contradicts.length }}</td>
                <td>
                    <Badge v-if="item.assessment" :tone="confidenceTones[item.assessment.confidence]" :icon="confidenceIcons[item.assessment.confidence]">{{ confidenceLabels[item.assessment.confidence] }}</Badge>
                    <span v-else class="muted">Not assessed</span>
                </td>
                <td><Badge :tone="dispositionTones[item.disposition]" :icon="dispositionIcons[item.disposition]">{{ dispositionLabels[item.disposition] }}</Badge></td>
                <td>
                    <Badge :tone="statusTones[item.review_status]">{{ statusLabels[item.review_status] }}</Badge>
                    <Badge v-if="item.independent_support.single_source" tone="warn">Single source</Badge>
                </td>
                <td class="num">{{ item.revision.number }}</td>
                <td class="nowrap"><Time :at="item.revision.recorded_at" /></td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Assertions found" icon="assertions">
            <p>Propose one from a terminal: <code>imladris assertion propose {{ incident.reference }} --type execution --statement "..." --subject ENT-1</code> <CopyButton :text="`imladris assertion propose ${incident.reference} --type execution --statement &quot;...&quot; --subject ENT-1`" /></p>
        </EmptyState>
        <p v-if="assertions.truncated" class="muted">Showing the first {{ assertions.items.length }} Assertions.</p>
    </div>
</template>
