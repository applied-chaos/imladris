<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { statusLabels as actionLabels, statusTones as actionTones } from '@/lib/actions';
import { assertionHref, confidenceLabels, confidenceTones } from '@/lib/assertions';
import { stateBadge } from '@/lib/estate';
import { questionLabels, questionTones, statusLabels, statusTones, windowText } from '@/lib/investigations';
import { dispositionLabels, dispositionTones, statusLabels as reviewLabels, statusTones as reviewTones } from '@/lib/reviews';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ page: App.Data.InvestigationBriefingPageData }>();

const incident = computed(() => props.page.incident.reference);
const briefing = computed(() => props.page.briefing);
const investigation = computed(() => briefing.value.investigation);
</script>

<template>
    <RecordView section="Investigations" :list="`/incidents/${incident}/investigations`" :code="investigation.reference" :title="investigation.question" noun="Investigation" clamp-title>
        <template #meta>
            <Badge :tone="statusTones[investigation.status]">{{ statusLabels[investigation.status] }}</Badge>
            <span class="muted">Revision {{ investigation.revision_number }}, recorded <Time :at="investigation.recorded_at" suffix /> by {{ investigation.recorded_by }}</span>
        </template>

        <div class="stack">
            <Alert v-if="briefing.as_of" tone="info">
                This is the Investigation as it stood <Time :at="briefing.as_of" suffix />. <Link :href="`/incidents/${incident}/investigations/${investigation.reference}`">Show it now</Link>
            </Alert>
            <p v-if="investigation.conclusion"><strong>Conclusion:</strong> {{ investigation.conclusion }}</p>

            <Panel title="Scope">
                <dl class="dl">
                    <dt>Window (UTC)</dt><dd>{{ windowText(investigation) }}</dd>
                    <dt>Entities</dt>
                    <dd>
                        <span v-if="briefing.entities.length === 0" class="muted">None named</span>
                        <span v-for="entity in briefing.entities" :key="entity.id" class="entity">
                            <Link :href="`/entities/${entity.reference}`">{{ entity.name }}</Link> <span class="mono muted">{{ entity.reference }}</span>
                            <span class="muted"> {{ entity.identifiers.map((identifier) => `${identifier.namespace}:${identifier.value}`).join(', ') }}</span>
                        </span>
                    </dd>
                </dl>
            </Panel>

            <Panel title="Open Questions" :count="briefing.open_questions.length">
                <p v-if="briefing.open_questions.length === 0" class="muted">None raised.</p>
                <ul v-else class="stack">
                    <li v-for="question in briefing.open_questions" :key="question.id" class="stack">
                        <p>
                            <Badge :tone="questionTones[question.status]">{{ questionLabels[question.status] }}</Badge>
                            {{ question.question }}
                            <span class="muted"> raised by {{ question.raised_by }}, <Time :at="question.created_at" suffix /></span>
                        </p>
                        <p v-if="question.answer"><strong>Answer:</strong> {{ question.answer }}</p>
                    </li>
                </ul>
            </Panel>

            <Panel title="Assertions" :count="briefing.assertions.length" bare>
                <p v-if="briefing.assertions.length === 0" class="panel-body muted">No Assertions linked yet.</p>
                <DataTable v-else caption="Assertions this Investigation links" bare>
                    <template #head><tr><th scope="col">Reference</th><th scope="col">Claim</th><th scope="col">Confidence</th><th scope="col" class="num">Revision</th></tr></template>
                    <tr v-for="assertion in briefing.assertions" :key="assertion.id">
                        <td class="mono nowrap"><Link :href="assertionHref(incident, assertion.reference)">{{ assertion.reference }}</Link></td>
                        <td>
                            {{ assertion.revision.statement }}
                            <Badge v-if="assertion.revision.withdrawn" tone="bad">Withdrawn</Badge>
                            <Badge v-else-if="assertion.hypothesis" tone="proposed">Hypothesis</Badge>
                        </td>
                        <td>
                            <Badge v-if="assertion.assessment" :tone="confidenceTones[assertion.assessment.confidence]">{{ confidenceLabels[assertion.assessment.confidence] }}</Badge>
                            <span v-else class="muted">Not assessed</span>
                        </td>
                        <td class="num">{{ assertion.revision.number }}</td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="Coverage" :count="briefing.coverage.length" bare>
                <p v-if="briefing.coverage.length === 0" class="panel-body muted">No coverage State Assertion linked yet: what this Investigation has looked at is not recorded.</p>
                <DataTable v-else caption="Coverage State Assertions this Investigation links" bare>
                    <template #head><tr><th scope="col">Reference</th><th scope="col">Entity</th><th scope="col">Coverage</th><th scope="col">Disposition</th><th scope="col">Review</th></tr></template>
                    <tr v-for="assertion in briefing.coverage" :key="assertion.id">
                        <td class="mono nowrap"><Link :href="assertionHref(incident, assertion.reference)">{{ assertion.reference }}</Link></td>
                        <td>{{ assertion.revision.subject?.reference }} {{ assertion.revision.subject?.name }}</td>
                        <td>
                            <Badge v-if="stateBadge(assertion.revision.details)" :tone="stateBadge(assertion.revision.details)?.tone">{{ stateBadge(assertion.revision.details)?.label }}</Badge>
                        </td>
                        <td><Badge :tone="dispositionTones[assertion.disposition]">{{ dispositionLabels[assertion.disposition] }}</Badge></td>
                        <td><Badge :tone="reviewTones[assertion.review_status]">{{ reviewLabels[assertion.review_status] }}</Badge></td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="What supports them" :count="briefing.support.length" bare>
                <p v-if="briefing.support.length === 0" class="panel-body muted">Nothing to support: no Assertion is linked.</p>
                <DataTable v-else caption="Observations and Evidence Items behind each linked Assertion" bare>
                    <template #head><tr><th scope="col">Assertion</th><th scope="col">Observations</th><th scope="col">Evidence</th><th scope="col" class="num">Withheld</th></tr></template>
                    <tr v-for="support in briefing.support" :key="support.assertion">
                        <td class="mono nowrap"><Link :href="assertionHref(incident, support.assertion)">{{ support.assertion }}</Link></td>
                        <td class="mono">{{ support.observations.join(', ') || 'none' }}</td>
                        <td class="mono">{{ support.evidence.join(', ') || 'none' }}</td>
                        <td class="num">{{ support.withheld_evidence }}</td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="Waiting for a Reviewer" :count="briefing.pending_review.length" bare>
                <p v-if="briefing.pending_review.length === 0" class="panel-body muted">Every linked Assertion has a current Review.</p>
                <DataTable v-else caption="Linked Assertions that need a Reviewer" bare>
                    <template #head><tr><th scope="col">Assertion</th><th scope="col">Disposition</th><th scope="col">Review</th></tr></template>
                    <tr v-for="waiting in briefing.pending_review" :key="waiting.assertion">
                        <td class="mono nowrap"><Link :href="assertionHref(incident, waiting.assertion)">{{ waiting.assertion }}</Link></td>
                        <td><Badge :tone="dispositionTones[waiting.disposition]">{{ dispositionLabels[waiting.disposition] }}</Badge></td>
                        <td><Badge :tone="reviewTones[waiting.review_status]">{{ reviewLabels[waiting.review_status] }}</Badge></td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="Actions on the scope" :count="briefing.actions.length" bare>
                <p v-if="briefing.actions.length === 0" class="panel-body muted">No Action has been taken on the scope Entities.</p>
                <DataTable v-else caption="Actions taken on the scope Entities, newest first" bare>
                    <template #head><tr><th scope="col">Reference</th><th scope="col">Status</th><th scope="col">Who</th><th scope="col">What</th></tr></template>
                    <tr v-for="action in briefing.actions" :key="action.id">
                        <td class="mono nowrap">{{ action.reference }}</td>
                        <td><Badge :tone="actionTones[action.status]">{{ actionLabels[action.status] }}</Badge></td>
                        <td>{{ action.actor }}</td>
                        <td>{{ action.summary }}</td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="Timeline in the window" :count="briefing.timeline.items.length" bare>
                <p v-if="briefing.timeline.items.length === 0" class="panel-body muted">Nothing in the Incident timeline falls inside this window.</p>
                <DataTable v-else caption="The Incident timeline inside the Investigation window, oldest first" bare>
                    <template #head><tr><th scope="col">Reference</th><th scope="col">Type</th><th scope="col">What</th><th scope="col">At (UTC)</th></tr></template>
                    <tr v-for="item in briefing.timeline.items" :key="item.id">
                        <td class="mono nowrap">{{ item.reference }}</td>
                        <td>{{ item.type_label }}</td>
                        <td>{{ item.content_withheld ? 'Withheld' : (item.title === item.type_label ? '' : (item.title ?? '')) }}</td>
                        <td class="nowrap"><Time v-if="item.time.earliest ?? item.time.latest" :at="item.time.earliest ?? item.time.latest ?? ''" /></td>
                    </tr>
                </DataTable>
                <p v-if="briefing.timeline.next_cursor" class="panel-body muted">More items follow: the timeline page lists the rest.</p>
            </Panel>

            <Panel title="Agent Runs" :count="briefing.runs.length" bare>
                <p v-if="briefing.runs.length === 0" class="panel-body muted">No Agent Run has been linked.</p>
                <DataTable v-else caption="Agent Runs that worked on this Investigation, oldest first" bare>
                    <template #head><tr><th scope="col">Agent</th><th scope="col">Model</th><th scope="col">Purpose</th><th scope="col">Opened (UTC)</th><th scope="col">State</th></tr></template>
                    <tr v-for="run in briefing.runs" :key="run.id">
                        <td>{{ run.agent }}</td>
                        <td class="mono">{{ run.model }}</td>
                        <td>{{ run.purpose }}</td>
                        <td class="nowrap"><Time :at="run.opened_at" /></td>
                        <td><Badge v-if="run.closed_at === null" tone="accent">Open</Badge><Badge v-else tone="plain">Closed ({{ run.close_reason }})</Badge></td>
                    </tr>
                </DataTable>
            </Panel>

            <Panel title="Revisions" :count="briefing.history.length">
                <ol class="stack">
                    <li v-for="item in briefing.history" :key="item.id" class="stack">
                        <p>
                            <strong>Revision {{ item.number }}</strong>
                            <Badge :tone="statusTones[item.status]">{{ statusLabels[item.status] }}</Badge>
                            <span class="muted"> recorded <Time :at="item.recorded_at" suffix /> by {{ item.recorded_by }}<template v-if="item.agent_run_id"> in Agent Run <code class="mono">{{ item.agent_run_id }}</code></template></span>
                        </p>
                        <p v-if="item.reason">{{ item.reason }}</p>
                    </li>
                </ol>
            </Panel>
        </div>

        <template #aside>
            <Panel title="Resume from a terminal">
                <p>Start from the Briefing, not from the Incident's lists:</p>
                <p><code class="mono">imladris investigation briefing {{ incident }} {{ investigation.reference }}</code></p>
            </Panel>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Incident</dt><dd><Link :href="`/incidents/${incident}`" class="mono">{{ incident }}</Link></dd>
                    <dt>Created</dt><dd><Time :at="investigation.created_at" suffix /></dd>
                    <dt>Briefing read</dt><dd><Time :at="briefing.generated_at" suffix /></dd>
                </dl>
            </Panel>
        </template>
    </RecordView>
</template>

<style scoped>
.entity { display: block; }
</style>
