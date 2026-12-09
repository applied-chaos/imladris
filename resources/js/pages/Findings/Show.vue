<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import {
    confidenceLabels,
    confidenceTones,
    detailEntries,
    findingHref,
    intervalText,
    linkGroups,
    linkHref,
    methodLabels,
    staleLinkNote,
    typeLabels,
} from '@/lib/assertions';
import { parseUtc } from '@/lib/format';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ finding: App.Data.FindingData }>();

const reference = computed(() => props.finding.incident.reference);
const assertion = computed(() => props.finding.assertion);
const revision = computed(() => assertion.value.revision);
const groups = computed(() => linkGroups(revision.value.links));
const details = computed(() => detailEntries(revision.value.details));
const asOfText = ref('');
const asOfError = ref<string | undefined>(undefined);

function showAsOf(): void {
    const iso = parseUtc(asOfText.value);
    if (iso === null) {
        asOfError.value = 'Type a UTC time such as 2026-12-10 09:00';
        return;
    }
    asOfError.value = undefined;
    router.get(findingHref(reference.value, assertion.value.reference, iso));
}
</script>

<template>
    <RecordView section="Findings" :list="`/incidents/${reference}/findings`" :code="assertion.reference" :title="revision.statement" noun="Assertion" clamp-title>
        <template #meta>
            <Badge tone="plain">{{ typeLabels[revision.type] }}</Badge>
            <Badge v-if="revision.withdrawn" tone="bad">Withdrawn</Badge>
            <Badge v-else-if="assertion.hypothesis" tone="proposed">Hypothesis</Badge>
            <Badge v-if="assertion.assessment" :tone="confidenceTones[assertion.assessment.confidence]">Confidence: {{ confidenceLabels[assertion.assessment.confidence] }}</Badge>
            <Badge v-else tone="plain">Not assessed</Badge>
            <span class="muted">Revision {{ revision.number }}, recorded <Time :at="revision.recorded_at" suffix /> by {{ revision.recorded_by }}</span>
        </template>

        <div class="stack">
            <Alert v-if="finding.as_of" tone="info">
                Showing this Assertion as it was recorded at <Time :at="finding.as_of" suffix />, Revision {{ revision.number }}.
                <Link :href="findingHref(reference, assertion.reference)">Back to now</Link>
            </Alert>
            <p v-else-if="!assertion.is_current" class="muted">This is not the current Revision.</p>
            <Alert v-for="affect in assertion.affected_by" :key="`${affect.cause}|${affect.observation_reference}`" tone="warn">
                {{ affect.observation_reference }} was {{ affect.cause === 'retracted' ? 'retracted' : 'clock-skew corrected' }}<template v-if="affect.via"> (beneath {{ affect.via }})</template>: {{ affect.detail }}. Reassess this Assertion.
            </Alert>
            <p v-if="assertion.hypothesis && !revision.withdrawn">No Observation or Assertion supports this claim yet, so it is a Hypothesis.</p>

            <Panel title="Claim">
                <dl class="dl">
                    <dt>Statement</dt><dd>{{ revision.statement }}</dd>
                    <dt>Type</dt><dd>{{ typeLabels[revision.type] }} <span class="muted">(schema version {{ revision.type_schema_version }})</span></dd>
                    <template v-if="revision.subject">
                        <dt>About</dt><dd><Link :href="`/entities/${revision.subject.reference}`">{{ revision.subject.name }}</Link> <span class="mono muted">{{ revision.subject.reference }}</span></dd>
                    </template>
                    <template v-if="revision.object">
                        <dt>Related to</dt><dd><Link :href="`/entities/${revision.object.reference}`">{{ revision.object.name }}</Link> <span class="mono muted">{{ revision.object.reference }}</span></dd>
                    </template>
                    <dt>Occurred (UTC)</dt><dd>{{ intervalText(revision.occurred) }}</dd>
                    <template v-if="revision.mitre_techniques.length > 0">
                        <dt>ATT&amp;CK</dt>
                        <dd><span v-for="technique in revision.mitre_techniques" :key="technique.id" class="technique"><span class="mono">{{ technique.id }}</span> {{ technique.name }}</span></dd>
                    </template>
                    <template v-for="entry in details" :key="entry.label"><dt>{{ entry.label }}</dt><dd>{{ entry.text }}</dd></template>
                    <dt>Proposed by</dt><dd>{{ assertion.proposed_by }}</dd>
                </dl>
            </Panel>

            <Panel v-for="group in [{ title: 'Support', links: groups.supports }, { title: 'Contradictions', links: groups.contradicts }]" :key="group.title" :title="group.title" :count="group.links.length" bare>
                <p v-if="group.links.length === 0" class="panel-body muted">None.</p>
                <DataTable v-else :caption="`${group.title} named by this Revision`" bare>
                    <template #head><tr><th scope="col">Reference</th><th scope="col">Kind</th><th scope="col">What it says</th></tr></template>
                    <tr v-for="link in group.links" :key="`${link.kind}|${link.target_id}`">
                        <td class="mono nowrap">
                            <Link v-if="linkHref(reference, link)" :href="linkHref(reference, link) ?? ''">{{ link.target_reference }}</Link>
                            <template v-else>{{ link.target_reference }}</template>
                            <template v-if="link.revision_number !== null"> r{{ link.revision_number }}</template>
                        </td>
                        <td>{{ link.kind === 'observation' ? 'Observation' : 'Assertion' }}</td>
                        <td>
                            <span v-if="link.content_withheld" class="muted">Content withheld</span>
                            <template v-else>{{ link.summary }}</template>
                            <Badge v-if="staleLinkNote(link)" tone="warn" :title="staleLinkNote(link) ?? undefined">Target revised since</Badge>
                        </td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="Assessments" :count="assertion.assessments.length">
                <p v-if="assertion.assessments.length === 0" class="muted">Nobody has assessed this Assertion{{ finding.as_of ? ' by then' : '' }}.</p>
                <ol v-else class="stack">
                    <li v-for="assessment in [...assertion.assessments].reverse()" :key="assessment.id" class="stack">
                        <p>
                            <Badge :tone="confidenceTones[assessment.confidence]">{{ confidenceLabels[assessment.confidence] }}</Badge>
                            <strong> Revision {{ assessment.revision_number }}</strong>
                            <span class="muted"> by {{ assessment.assessed_by }} ({{ methodLabels[assessment.method] }}), <Time :at="assessment.recorded_at" suffix /></span>
                            <Badge v-if="assessment.id === assertion.assessment?.id" tone="accent">In force</Badge>
                        </p>
                        <p>{{ assessment.rationale }}</p>
                    </li>
                </ol>
            </Panel>

            <Panel title="Revisions" :count="finding.revisions.length">
                <ol class="stack">
                    <li v-for="item in finding.revisions" :key="item.id" class="stack">
                        <p>
                            <strong>Revision {{ item.number }}</strong>
                            <Badge v-if="item.withdrawn" tone="bad">Withdrawn</Badge>
                            <span class="muted"> recorded <Time :at="item.recorded_at" suffix /> by {{ item.recorded_by }}<template v-if="item.agent_run_id"> in Agent Run <code class="mono">{{ item.agent_run_id }}</code></template></span>
                            <Link v-if="item.id !== revision.id" :href="findingHref(reference, assertion.reference, item.recorded_at)">View as of then</Link>
                            <Badge v-else tone="accent">Shown</Badge>
                        </p>
                        <p v-if="item.reason">{{ item.reason }}</p>
                        <p>{{ item.statement }}</p>
                        <p class="muted">{{ linkGroups(item.links).supports.length }} supporting, {{ linkGroups(item.links).contradicts.length }} contradicting</p>
                    </li>
                </ol>
            </Panel>
        </div>

        <template #aside>
            <Panel title="As of a time">
                <form class="stack" @submit.prevent="showAsOf">
                    <Field v-slot="{ id }" label="UTC time" :error="asOfError" hint="Shows the Revision and Assessments in force then">
                        <input :id="id" v-model="asOfText" class="input mono" type="text" placeholder="2026-12-10 09:00" autocomplete="off" />
                    </Field>
                    <div><Btn type="submit">Show</Btn></div>
                </form>
            </Panel>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Incident</dt><dd><Link :href="`/incidents/${reference}`" class="mono">{{ reference }}</Link></dd>
                    <dt>Created</dt><dd><Time :at="assertion.created_at" suffix /></dd>
                    <dt>Revisions</dt><dd>{{ finding.revisions.length }}</dd>
                </dl>
            </Panel>
        </template>
    </RecordView>
</template>

<style scoped>
.technique { display: inline-block; margin-right: 12px; }
</style>
