<script setup lang="ts">
import Badge from '@/components/ui/Badge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import VulnerabilityInstanceList from '@/components/vulnerabilities/VulnerabilityInstanceList.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { kindLabels, scoreText, severityTones } from '@/lib/vulnerabilities';

defineOptions({ layout: GlobalLayout });

defineProps<{
    vulnerability: App.Data.VulnerabilityData;
    revisions: App.Data.VulnerabilityData[];
    instances: App.Data.VulnerabilityInstancePage;
}>();
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Vulnerabilities', href: '/vulnerabilities' }, { label: vulnerability.reference }]" :code="vulnerability.identifier" :title="vulnerability.title">
        <template #meta>
            <Badge tone="plain">{{ kindLabels[vulnerability.kind] }}</Badge>
            <Badge v-if="vulnerability.cvss?.severity" :tone="severityTones[vulnerability.cvss.severity]">{{ scoreText(vulnerability.cvss.base_score, vulnerability.cvss.severity) }}</Badge>
            <span class="muted">Revision {{ vulnerability.revision_number }}, recorded <Time :at="vulnerability.recorded_at" suffix /> by {{ vulnerability.recorded_by }}</span>
        </template>
    </PageHeader>
    <div class="stack">
        <p v-if="vulnerability.description">{{ vulnerability.description }}</p>

        <Panel v-if="vulnerability.cvss" title="CVSS">
            <p class="mono">{{ vulnerability.cvss.vector }}</p>
            <p v-if="vulnerability.cvss.base_score === null" class="muted">A CVSS 4.0 vector is kept as given; no score is computed for it here.</p>
            <dl class="metrics">
                <template v-for="(value, metric) in vulnerability.cvss.metrics" :key="metric">
                    <dt class="mono">{{ metric }}</dt><dd class="mono">{{ value }}</dd>
                </template>
            </dl>
        </Panel>

        <Panel v-if="vulnerability.cwes.length > 0 || vulnerability.references.length > 0" title="Classification and references">
            <p v-if="vulnerability.cwes.length > 0">Weakness classes: <span v-for="cwe in vulnerability.cwes" :key="cwe" class="mono cite">{{ cwe }}</span></p>
            <ul v-if="vulnerability.references.length > 0">
                <li v-for="reference in vulnerability.references" :key="reference"><a :href="reference" rel="noreferrer noopener">{{ reference }}</a></li>
            </ul>
        </Panel>

        <VulnerabilityInstanceList :page="instances" />

        <Panel title="History" :count="revisions.length">
            <ol class="stack">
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
</template>

<style scoped>
.metrics { display: grid; grid-template-columns: max-content max-content; gap: 2px 16px; margin: 0; }
.metrics dd { margin: 0; }
.cite { margin-right: 8px; }
</style>
