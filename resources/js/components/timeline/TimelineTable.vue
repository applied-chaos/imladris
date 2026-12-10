<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import { statusIcons as actionStatusIcons, statusLabels as actionStatusLabels, statusTones as actionStatusTones } from '@/lib/actions';
import { confidenceIcons, confidenceLabels, confidenceTones } from '@/lib/assertions';
import { formatInterval } from '@/lib/format';
import { dispositionIcons, dispositionLabels, dispositionTones, statusLabels, statusTones } from '@/lib/reviews';
import { evidenceHref, itemAnchor, itemHref, kindLabels, kindTones, skewLabel, skewNote, trackLabels } from '@/lib/timeline';

defineProps<{ incident: string; items: App.Data.TimelineItemData[]; caption: string }>();

const kindIcons = { observation: 'observations', assertion: 'assertions', action: 'status' } as const;
</script>

<template>
    <DataTable :caption="caption" storage-key="timeline-items">
        <template #head>
            <tr>
                <th scope="col">Item</th><th scope="col">Track</th><th scope="col">What</th><th scope="col">About</th>
                <th scope="col">When (UTC)</th><th scope="col">State</th><th scope="col">Evidence</th>
            </tr>
        </template>
        <tr v-for="item in items" :id="itemAnchor(item.reference)" :key="item.id" :class="{ 'is-retracted': item.retracted }">
            <td class="nowrap">
                <div class="inline">
                    <Link v-if="itemHref(incident, item)" :href="itemHref(incident, item) ?? ''" class="mono">{{ item.reference }}</Link>
                    <span v-else class="mono">{{ item.reference }}</span>
                    <Badge :tone="kindTones[item.kind]" :icon="kindIcons[item.kind]">{{ kindLabels[item.kind] }}</Badge>
                </div>
            </td>
            <td class="nowrap">{{ trackLabels[item.track] }}</td>
            <td>
                <span v-if="item.content_withheld" class="muted">Content withheld: it cites Restricted Evidence you may not read</span>
                <template v-else>{{ item.title }}</template>
                <span class="muted"> ({{ item.type_label }})</span>
            </td>
            <td>
                <div class="inline">
                    <Link v-for="entity in item.entities" :key="`${entity.id}-${entity.role}`" :href="`/entities/${entity.reference}`" class="cite">{{ entity.name }}</Link>
                </div>
            </td>
            <td class="nowrap mono">
                {{ formatInterval(item.time, { unknown: item.time.source_timestamp ?? 'Time unknown', openEnded: true }) }}
                <Badge v-if="item.time.skew" tone="warn" icon="clock" :title="skewNote(item.time) ?? ''">{{ skewLabel(item.time.skew) }}</Badge>
            </td>
            <td>
                <template v-if="item.kind === 'assertion'">
                    <Badge v-if="item.confidence" :tone="confidenceTones[item.confidence]" :icon="confidenceIcons[item.confidence]">{{ confidenceLabels[item.confidence] }}</Badge>
                    <Badge v-if="item.disposition" :tone="dispositionTones[item.disposition]" :icon="dispositionIcons[item.disposition]">{{ dispositionLabels[item.disposition] }}</Badge>
                    <Badge v-if="item.review_status" :tone="statusTones[item.review_status]">{{ statusLabels[item.review_status] }}</Badge>
                </template>
                <Badge v-else-if="item.status" :tone="actionStatusTones[item.status]" :icon="actionStatusIcons[item.status]">{{ actionStatusLabels[item.status] }}</Badge>
                <Badge v-if="item.retracted" tone="bad" icon="undo">Retracted</Badge>
            </td>
            <td>
                <div class="inline">
                <a v-for="(evidence, index) in item.evidence" :key="index" :href="evidenceHref(incident, evidence)" class="mono cite" :title="`Cited by ${evidence.observation}`">{{ evidence.evidence_reference }} {{ evidence.reference }}</a>
                <span v-if="item.evidence.length === 0" class="muted">None</span>
                </div>
            </td>
        </tr>
    </DataTable>
</template>

<style scoped>
.inline { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 8px; }
.is-retracted td { color: var(--text-3); }
tr:target td { background: var(--accent-soft); }
.is-retracted td:nth-child(3) { text-decoration: line-through; }
</style>
