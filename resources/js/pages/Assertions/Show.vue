<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import {
    assertionHref,confidenceIcons, 
    confidenceLabels,
    confidenceTones,
    detailEntries,
    linkGroups,
    linkHref,
    methodLabels,
    staleLinkNote,
    typeLabels } from '@/lib/assertions';
import { formatInterval, parseUtc } from '@/lib/format';
import {
    changeLabels,
    decisionHints,
    decisionLabels,
    decisions,dispositionIcons, 
    dispositionLabels,
    dispositionTones,
    reviewQueueHref,
    singleSourceWarning,
    statusLabels,
    statusTones,
    supportText } from '@/lib/reviews';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ detail: App.Data.AssertionDetailData }>();

const reference = computed(() => props.detail.incident.reference);
const assertion = computed(() => props.detail.assertion);
const revision = computed(() => assertion.value.revision);
const groups = computed(() => linkGroups(revision.value.links));
const details = computed(() => detailEntries(revision.value.details));
const asOfText = ref('');
const asOfError = ref<string | undefined>(undefined);

const canReview = computed(() => props.detail.incident.capabilities.includes('assertion.review') && !props.detail.as_of && assertion.value.is_current && assertion.value.disposition !== 'withdrawn');
const decision = ref<App.Reviews.ReviewDecision>('accept');
const rationale = ref('');
const supersededBy = ref('');
const reviewError = ref<string | undefined>(undefined);
const rationaleError = ref<string | undefined>(undefined);
const supersededError = ref<string | undefined>(undefined);
const sending = ref(false);
const history = ref<App.Data.ReviewData[]>([]);
const afterReview = computed(() => assertion.value.support_changes.filter((change) => change.after_review));

async function loadHistory(): Promise<void> {
    try {
        history.value = (await api.get<App.Data.ReviewPage>(`/api/v1/incidents/${reference.value}/assertions/${assertion.value.reference}/reviews`)).data;
    } catch {
        history.value = [];
    }
}

onMounted(loadHistory);

async function review(): Promise<void> {
    reviewError.value = rationaleError.value = supersededError.value = undefined;
    sending.value = true;
    try {
        await api.post<App.Data.ReviewResult>(`/api/v1/incidents/${reference.value}/assertions/${assertion.value.reference}/reviews`, {
            based_on: revision.value.id,
            decision: decision.value,
            rationale: rationale.value,
            ...(decision.value === 'supersede' && supersededBy.value.trim() !== '' ? { superseded_by: supersededBy.value.trim() } : {}),
        });
        rationale.value = supersededBy.value = '';
        router.reload({ onSuccess: loadHistory });
    } catch (error) {
        if (isStale<App.Data.AssertionData>(error)) {
            reviewError.value = 'This Assertion changed while you were reading it. The page has been reloaded: read the new Revision and review again.';
            router.reload({ onSuccess: loadHistory });
        } else if (error instanceof ApiError) {
            rationaleError.value = error.firstError('rationale');
            supersededError.value = error.firstError('/superseded_by');
            reviewError.value = rationaleError.value === undefined && supersededError.value === undefined ? error.message : undefined;
        } else {
            reviewError.value = 'The Review could not be sent. Try again.';
        }
    } finally {
        sending.value = false;
    }
}

function showAsOf(): void {
    const iso = parseUtc(asOfText.value);
    if (iso === null) {
        asOfError.value = 'Type a UTC time such as 2026-12-10 09:00';
        return;
    }
    asOfError.value = undefined;
    router.get(assertionHref(reference.value, assertion.value.reference, iso));
}
</script>

<template>
    <RecordView :incident="reference" section="Assertions" :list="`/incidents/${reference}/assertions`" :code="assertion.reference" :title="revision.statement" noun="Assertion" clamp-title>
        <template #meta>
            <Badge tone="plain">{{ typeLabels[revision.type] }}</Badge>
            <Badge v-if="revision.withdrawn" tone="bad">Withdrawn</Badge>
            <Badge v-else-if="assertion.hypothesis" tone="proposed">Hypothesis</Badge>
            <Badge v-if="assertion.assessment" :tone="confidenceTones[assertion.assessment.confidence]" :icon="confidenceIcons[assertion.assessment.confidence]">Confidence: {{ confidenceLabels[assertion.assessment.confidence] }}</Badge>
            <Badge v-else tone="plain">Not assessed</Badge>
            <Badge :tone="dispositionTones[assertion.disposition]" :icon="dispositionIcons[assertion.disposition]">{{ dispositionLabels[assertion.disposition] }}</Badge>
            <Badge :tone="statusTones[assertion.review_status]">{{ statusLabels[assertion.review_status] }}</Badge>
            <span class="muted">Revision {{ revision.number }}, recorded <Time :at="revision.recorded_at" suffix /> by {{ revision.recorded_by }}</span>
        </template>

        <div class="stack">
            <Alert v-if="detail.as_of" tone="info">
                Showing this Assertion as it was recorded at <Time :at="detail.as_of" suffix />, Revision {{ revision.number }}.
                <Link :href="assertionHref(reference, assertion.reference)">Back to now</Link>
            </Alert>
            <p v-else-if="!assertion.is_current" class="muted">This is not the current Revision.</p>
            <p v-if="assertion.hypothesis && !revision.withdrawn">No Observation or Assertion supports this claim yet, so it is a Hypothesis.</p>

            <Alert v-if="assertion.review_status === 'stale'" tone="warn">
                This Assertion needs reviewing again.
                <template v-if="assertion.review && assertion.review.revision_id !== revision.id">The latest Review judged Revision {{ assertion.review.revision_number }}.</template>
                <template v-if="afterReview.length > 0">Since its latest Review: {{ afterReview.map((change) => changeLabels[change.kind].toLowerCase()).join(', ') }}.</template>
            </Alert>
            <Alert v-if="assertion.independent_support.single_source" tone="warn">{{ singleSourceWarning }}</Alert>

            <Panel title="Claim">
                <dl class="dl">
                    <dt>Statement</dt><dd>{{ revision.statement }}</dd>
                    <dt>Type</dt><dd>{{ typeLabels[revision.type] }} <span class="muted">(schema version {{ revision.type_schema_version }})</span></dd>
                    <template v-if="revision.subject">
                        <dt>About</dt><dd><Link v-if="revision.subject.kind === 'entity'" :href="`/entities/${revision.subject.reference}`">{{ revision.subject.name }}</Link><template v-else>{{ revision.subject.name }}</template> <span class="mono muted">{{ revision.subject.reference }}</span></dd>
                    </template>
                    <template v-if="revision.object">
                        <dt>Related to</dt><dd><Link :href="`/entities/${revision.object.reference}`">{{ revision.object.name }}</Link> <span class="mono muted">{{ revision.object.reference }}</span></dd>
                    </template>
                    <dt>Occurred (UTC)</dt><dd>{{ formatInterval(revision.occurred, { openEnded: true }) }}</dd>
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

            <Panel title="Independent Support">
                <p>{{ supportText(assertion.independent_support) }}.</p>
                <p v-if="assertion.independent_support.single_source" class="muted">{{ singleSourceWarning }}</p>
            </Panel>

            <Panel title="Changes behind this Assertion" :count="assertion.support_changes.length">
                <p v-if="assertion.support_changes.length === 0" class="muted">No Retraction, Clock-skew Correction, refutation or Purge behind it.</p>
                <ul v-else class="stack">
                    <li v-for="change in assertion.support_changes" :key="`${change.kind}|${change.reference}|${change.at}`">
                        <Badge :tone="change.after_review ? 'warn' : 'plain'">{{ changeLabels[change.kind] }}</Badge>
                        <span class="mono"> {{ change.reference }}</span><template v-if="change.via"> beneath <span class="mono">{{ change.via }}</span></template>, <Time :at="change.at" suffix />
                        <Badge v-if="change.after_review" tone="warn">After the latest Review</Badge>
                        <p>{{ change.detail }}</p>
                    </li>
                </ul>
            </Panel>

            <Panel title="Reviews" :count="history.length">
                <p v-if="history.length === 0" class="muted">Nobody has reviewed this Assertion{{ detail.as_of ? ' by then' : '' }}.</p>
                <ol v-else class="stack">
                    <li v-for="item in history" :key="item.id" class="stack">
                        <p>
                            <Badge :tone="dispositionTones[item.decision === 'accept' ? 'accepted' : item.decision === 'dispute' ? 'disputed' : item.decision === 'refute' ? 'refuted' : 'superseded']" :icon="dispositionIcons[item.decision === 'accept' ? 'accepted' : item.decision === 'dispute' ? 'disputed' : item.decision === 'refute' ? 'refuted' : 'superseded']">{{ decisionLabels[item.decision] }}</Badge>
                            <strong> Revision {{ item.revision_number }}</strong>
                            <span class="muted"> by {{ item.reviewed_by }}, <Time :at="item.recorded_at" suffix /></span>
                            <template v-if="item.superseded_by"> replaced by <Link :href="assertionHref(reference, item.superseded_by)" class="mono">{{ item.superseded_by }}</Link></template>
                        </p>
                        <p>{{ item.rationale }}</p>
                    </li>
                </ol>
            </Panel>

            <Panel title="Assessments" :count="assertion.assessments.length">
                <p v-if="assertion.assessments.length === 0" class="muted">Nobody has assessed this Assertion{{ detail.as_of ? ' by then' : '' }}.</p>
                <ol v-else class="stack">
                    <li v-for="assessment in [...assertion.assessments].reverse()" :key="assessment.id" class="stack">
                        <p>
                            <Badge :tone="confidenceTones[assessment.confidence]" :icon="confidenceIcons[assessment.confidence]">{{ confidenceLabels[assessment.confidence] }}</Badge>
                            <strong> Revision {{ assessment.revision_number }}</strong>
                            <span class="muted"> by {{ assessment.assessed_by }} ({{ methodLabels[assessment.method] }}), <Time :at="assessment.recorded_at" suffix /></span>
                            <Badge v-if="assertion.current_assessments.some((current) => current.id === assessment.id)" tone="accent">Latest by {{ assessment.assessed_by }}</Badge>
                        </p>
                        <p>{{ assessment.rationale }}</p>
                    </li>
                </ol>
            </Panel>

            <Panel title="Revisions" :count="detail.revisions.length">
                <ol class="stack">
                    <li v-for="item in detail.revisions" :key="item.id" class="stack">
                        <p>
                            <strong>Revision {{ item.number }}</strong>
                            <Badge v-if="item.withdrawn" tone="bad">Withdrawn</Badge>
                            <span class="muted"> recorded <Time :at="item.recorded_at" suffix /> by {{ item.recorded_by }}<template v-if="item.agent_run_id"> in Agent Run <code class="mono">{{ item.agent_run_id }}</code></template></span>
                            <Link v-if="item.id !== revision.id" :href="assertionHref(reference, assertion.reference, item.recorded_at)">View as of then</Link>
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
            <Panel v-if="canReview" title="Review this Revision">
                <form class="stack" @submit.prevent="review">
                    <Alert v-if="reviewError" tone="bad">{{ reviewError }}</Alert>
                    <fieldset class="stack">
                        <legend class="muted">Decision</legend>
                        <Choice v-for="option in decisions" :key="option" v-model="decision" name="decision" :value="option">
                            <template #title>{{ decisionLabels[option] }}</template>
                            {{ decisionHints[option] }}
                        </Choice>
                    </fieldset>
                    <Field v-slot="{ id }" label="Rationale" :error="rationaleError">
                        <textarea :id="id" v-model="rationale" class="input" rows="4" required />
                    </Field>
                    <Field v-if="decision === 'supersede'" v-slot="{ id }" label="Replaced by" hint="Reference of another Assertion, such as AST-4 (optional)" :error="supersededError">
                        <input :id="id" v-model="supersededBy" class="input mono" type="text" autocomplete="off" />
                    </Field>
                    <div><Btn type="submit" :disabled="sending || rationale.trim() === ''">Record Review</Btn></div>
                </form>
            </Panel>
            <Panel title="Review queue">
                <p><Link :href="reviewQueueHref(reference)">What needs review on {{ reference }}</Link></p>
            </Panel>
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
                    <dt>Revisions</dt><dd>{{ detail.revisions.length }}</dd>
                </dl>
            </Panel>
        </template>
    </RecordView>
</template>

<style scoped>
.technique { display: inline-block; margin-right: 12px; }
</style>
