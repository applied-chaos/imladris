<script setup lang="ts">
import Badge from '@/components/ui/Badge.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import Time from '@/components/ui/Time.vue';
import VulnerabilityInstanceList from '@/components/vulnerabilities/VulnerabilityInstanceList.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { cvssMetric, kindLabels, scoreText, severityTones } from '@/lib/vulnerabilities';

defineOptions({ layout: GlobalLayout });

defineProps<{
    vulnerability: App.Data.VulnerabilityData;
    revisions: App.Data.VulnerabilityData[];
    instances: App.Data.VulnerabilityInstancePage;
}>();
</script>

<template>
    <RecordView section="Vulnerabilities" list="/vulnerabilities" :code="vulnerability.identifier" :title="vulnerability.title" noun="Vulnerability">
        <template v-if="vulnerability.cvss?.severity" #meta>
            <Badge :tone="severityTones[vulnerability.cvss.severity]">{{ scoreText(vulnerability.cvss.base_score, vulnerability.cvss.severity) }}</Badge>
        </template>
    <div class="stack">
        <p v-if="vulnerability.description">{{ vulnerability.description }}</p>

        <Panel v-if="vulnerability.cvss" title="CVSS">
            <p class="mono mt-0 mb-12">{{ vulnerability.cvss.vector }}</p>
            <dl class="metrics">
                <template v-for="(value, metric) in vulnerability.cvss.metrics" :key="metric">
                    <dt class="muted">{{ cvssMetric(metric, value).label }}</dt><dd>{{ cvssMetric(metric, value).value }}</dd>
                </template>
            </dl>
        </Panel>

        <Panel v-if="vulnerability.cwes.length > 0 || vulnerability.references.length > 0" title="Classification and references">
            <p v-if="vulnerability.cwes.length > 0">Weakness classes: <span v-for="cwe in vulnerability.cwes" :key="cwe" class="mono cite">{{ cwe }}</span></p>
            <ul v-if="vulnerability.references.length > 0">
                <li v-for="reference in vulnerability.references" :key="reference"><a :href="reference" rel="noreferrer noopener">{{ reference }}</a></li>
            </ul>
        </Panel>

        <VulnerabilityInstanceList :page="instances" one-vulnerability />

        <Panel title="History" :count="revisions.length">
            <ol class="history list-plain">
                <li v-for="revision in revisions" :key="revision.revision_id">
                    <p>
                        <strong>Revision {{ revision.revision_number }}</strong>
                        <span class="muted"> recorded <Time :at="revision.recorded_at" suffix /> by {{ revision.recorded_by }}</span>
                    </p>
                    <p v-if="revision.reason">{{ revision.reason }}</p>
                </li>
            </ol>
        </Panel>
    </div>
        <template #aside>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Reference</dt><dd class="mono">{{ vulnerability.reference }}</dd>
                    <dt>Kind</dt><dd>{{ kindLabels[vulnerability.kind] }}</dd>
                    <dt>Revision</dt><dd>{{ vulnerability.revision_number }}</dd>
                    <dt>Recorded</dt><dd><Time :at="vulnerability.recorded_at" suffix /></dd>
                    <dt>By</dt><dd>{{ vulnerability.recorded_by }}</dd>
                </dl>
            </Panel>
        </template>
    </RecordView>
</template>

<style scoped>
.metrics { display: grid; grid-template-columns: max-content max-content; gap: 2px 16px; margin: 0; }
.metrics dd { margin: 0; }
.cite { margin-right: 8px; }
</style>
