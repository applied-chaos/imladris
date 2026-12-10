<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Panel from '@/components/ui/Panel.vue';
import { assertionHref, confidenceIcons, confidenceLabels, confidenceTones, typeLabels } from '@/lib/assertions';
import { formatInterval, humanise } from '@/lib/format';
import { limitationLabels, limitationTones } from '@/lib/reports';
import { statusLabels, statusTones } from '@/lib/reviews';

defineProps<{ report: App.Data.ReportData }>();
</script>

<template>
    <div class="stack">
        <p class="muted">
            {{ report.counts.accepted }} accepted, {{ report.counts.disputed }} disputed, {{ report.counts.proposed }} unreviewed, {{ report.counts.refuted }} refuted,
            {{ report.counts.superseded }} superseded, {{ report.counts.withdrawn }} withdrawn. {{ report.counts.stale }} accepted or disputed need a fresh Review.
        </p>

        <Panel title="Conclusions" :count="report.conclusions.length" bare>
            <p v-if="report.conclusions.length === 0" class="muted pad-16">No Assertion had been accepted at this time.</p>
            <DataTable v-else caption="Accepted Assertions, by reference">
                <template #head>
                    <tr>
                        <th scope="col">Assertion</th><th scope="col">Statement</th><th scope="col">Confidence</th><th scope="col">Review</th>
                        <th scope="col" class="num">Evidence Objects</th><th scope="col">Observations</th><th scope="col">Evidence</th>
                    </tr>
                </template>
                <tr v-for="c in report.conclusions" :key="c.reference">
                    <td class="mono nowrap"><Link :href="assertionHref(report.incident.reference, c.reference)">{{ c.reference }}</Link><br><span class="muted">{{ typeLabels[c.type] }}</span></td>
                    <td>
                        {{ c.statement }}
                        <div class="muted">
                            <span v-if="c.subject">{{ c.subject.reference }} {{ c.subject.name }}. </span>
                            <span>{{ formatInterval(c.occurred, { openEnded: true }) }}. Revision {{ c.revision }}.</span>
                        </div>
                    </td>
                    <td><Badge v-if="c.confidence" :tone="confidenceTones[c.confidence]" :icon="confidenceIcons[c.confidence]">{{ confidenceLabels[c.confidence] }}</Badge><span v-else class="muted">Not assessed</span></td>
                    <td>
                        <Badge :tone="statusTones[c.review_status]">{{ statusLabels[c.review_status] }}</Badge>
                        <div v-if="c.reviewed_by" class="muted">{{ c.reviewed_by }}</div>
                    </td>
                    <td class="num">{{ c.independent_support.evidence_objects }}</td>
                    <td class="mono">{{ c.observations.join(', ') || 'None' }}</td>
                    <td class="mono">
                        {{ c.evidence.join(', ') || 'None listed' }}
                        <span v-if="c.restricted_evidence > 0" class="muted"> and {{ c.restricted_evidence }} Restricted, not listed</span>
                    </td>
                </tr>
            </DataTable>
        </Panel>

        <Panel v-if="report.vulnerabilities.length > 0" title="Vulnerabilities" :count="report.vulnerabilities.length" bare>
            <DataTable caption="Vulnerability Instances as their accepted, reviewed State Assertions leave them">
                <template #head>
                    <tr><th scope="col">Instance</th><th scope="col">Vulnerability on Entity</th><th scope="col">Readings</th></tr>
                </template>
                <tr v-for="v in report.vulnerabilities" :key="v.instance">
                    <td class="mono nowrap">{{ v.instance }}</td>
                    <td>{{ v.name }}</td>
                    <td>
                        <span v-for="r in v.readings" :key="r.dimension" class="entity">
                            {{ humanise(r.dimension) }}: <strong>{{ humanise(r.value) }}</strong>
                            <Link :href="assertionHref(report.incident.reference, r.assertion)" class="mono">{{ r.assertion }}</Link>
                        </span>
                    </td>
                </tr>
            </DataTable>
        </Panel>

        <Panel title="Limitations" :count="report.limitations.length" bare>
            <p v-if="report.limitations.length === 0" class="muted pad-16">None recorded.</p>
            <DataTable v-else caption="Reasons to hold an Assertion loosely">
                <template #head>
                    <tr><th scope="col">Limitation</th><th scope="col">Assertion</th><th scope="col">Statement</th><th scope="col">Why</th></tr>
                </template>
                <tr v-for="(l, index) in report.limitations" :key="`${l.assertion}-${l.kind}-${index}`">
                    <td><Badge :tone="limitationTones[l.kind]">{{ limitationLabels[l.kind] }}</Badge></td>
                    <td class="mono nowrap"><Link :href="assertionHref(report.incident.reference, l.assertion)">{{ l.assertion }}</Link></td>
                    <td>{{ l.statement }}</td>
                    <td>{{ l.detail }}</td>
                </tr>
            </DataTable>
        </Panel>
    </div>
</template>
