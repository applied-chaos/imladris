<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { splitTimeline } from '@/components/lifecycle/report';
import Markdown from '@/components/text/Markdown.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Hash from '@/components/ui/Hash.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { pathFor } from '@/lib/codes';
import * as states from '@/lib/states';
import { incidentStatus } from '@/lib/states';
import FootnoteRefs from './FootnoteRefs.vue';

const props = defineProps<{ report: App.Data.ReportData; html: App.Data.ReportHtmlData }>();

const content = computed(() => props.report.content);
const incidentCode = computed(() => content.value.incident_code);
const split = computed(() => splitTimeline(content.value));
const detailHtml = (code: string): string => props.html.statements.find((s) => s.code === code)?.detail_html ?? '';

const open = ref(new Set<string>());
const withNarrative = computed(() => content.value.findings.filter((f) => f.detail !== '').map((f) => f.code));
const allOpen = computed(() => withNarrative.value.length > 0 && withNarrative.value.every((code) => open.value.has(code)));
function toggle(code: string): void {
    const next = new Set(open.value);
    next.has(code) ? next.delete(code) : next.add(code);
    open.value = next;
}
function toggleAll(): void {
    open.value = allOpen.value ? new Set() : new Set(withNarrative.value);
}
const openForPrint = (): void => {
    open.value = new Set(withNarrative.value);
};
onMounted(() => window.addEventListener('beforeprint', openForPrint));
onBeforeUnmount(() => window.removeEventListener('beforeprint', openForPrint));

interface Section {
    id: string;
    title: string;
}
const sections = computed<Section[]>(() =>
    [
        { id: 'report-summary', title: 'Summary', show: true },
        { id: 'report-findings', title: 'Findings', show: true },
        { id: 'report-timeline', title: 'Timeline of accepted Events', show: true },
        { id: 'report-status', title: 'Status changes', show: split.value.statusChanges.length > 0 },
        { id: 'report-actions-taken', title: 'Actions taken', show: content.value.actions_taken.length > 0 },
        { id: 'report-outstanding', title: 'Outstanding actions', show: content.value.outstanding_actions.length > 0 },
        { id: 'report-indicators', title: 'Appendix: Indicators', show: content.value.indicators.length > 0 },
        { id: 'report-footnotes', title: 'Footnotes', show: true },
    ].filter((s) => s.show),
);
const actionGroups = computed(() => [
    { id: 'report-actions-taken', title: 'Actions taken', rows: content.value.actions_taken },
    { id: 'report-outstanding', title: 'Outstanding actions', rows: content.value.outstanding_actions },
]);
</script>

<template>
    <article class="panel" aria-label="Report body">
        <div class="panel-head"><h2>Incident Report: {{ content.incident_title }}</h2><span class="markings"><MarkingBadge kind="TLP" :value="content.banner" /></span></div>
        <div class="panel-body prose doc">
            <p class="small muted">{{ content.incident_code }} · {{ incidentStatus[content.incident_status].label }} · Approved by: {{ report.approved_by ?? 'pending Lead' }}<template v-if="report.approved_at"> (<Time :at="report.approved_at" suffix />)</template></p>

            <nav class="toc" aria-label="Contents">
                <ol>
                    <li v-for="section in sections" :key="section.id">
                        <a :href="`#${section.id}`">{{ section.title }}</a>
                        <ol v-if="section.id === 'report-findings' && content.findings.length > 0">
                            <li v-for="finding in content.findings" :key="finding.code"><a :href="`#finding-${finding.code}`"><span class="code">{{ finding.code }}</span> {{ finding.text }}</a></li>
                        </ol>
                    </li>
                </ol>
            </nav>

            <h3 id="report-summary">Summary</h3>
            <Markdown :html="html.summary_html" />
            <p v-if="content.summary_footnotes.length > 0" data-summary-sources>Sources: <FootnoteRefs :notes="content.summary_footnotes" /></p>

            <div class="section-head">
                <h3 id="report-findings">Findings</h3>
                <button v-if="withNarrative.length > 0" type="button" class="link-btn small no-print" data-narratives @click="toggleAll">{{ allOpen ? 'Collapse narratives' : 'Expand narratives' }}</button>
            </div>
            <p v-if="content.findings.length === 0" class="muted">No Finding is accepted and Supported yet.</p>
            <section v-for="finding in content.findings" :key="finding.code" class="finding" :data-finding="finding.code">
                <h4 :id="`finding-${finding.code}`"><a class="code" :href="pathFor(incidentCode, finding.code)">{{ finding.code }}</a> {{ finding.text }}</h4>
                <p class="facts small muted">
                    <span v-if="finding.confidence !== null">Confidence {{ finding.confidence }}%</span>
                    <span v-if="finding.footnotes.length > 0">Sources: <FootnoteRefs :notes="finding.footnotes" /></span>
                </p>
                <template v-if="finding.detail !== ''">
                    <button type="button" class="link-btn small no-print" :aria-expanded="open.has(finding.code)" @click="toggle(finding.code)">{{ open.has(finding.code) ? 'Hide narrative' : 'Show narrative' }}</button>
                    <div class="narrative">
                        <Markdown v-if="open.has(finding.code)" :html="detailHtml(finding.code)" />
                    </div>
                </template>
            </section>

            <h3 id="report-timeline">Timeline of accepted Events</h3>
            <p v-if="split.events.length === 0" class="muted">No Event is accepted and Supported yet.</p>
            <DataTable v-else :caption="`Accepted Events in ${report.code}`">
                <template #head><tr><th scope="col">Time (UTC)</th><th scope="col">Event</th><th scope="col">Title</th><th scope="col">Citations</th></tr></template>
                <tr v-for="event in split.events" :key="event.code">
                    <td class="nowrap"><Time v-if="event.time" :at="event.time" /></td>
                    <td><a class="code" :href="pathFor(incidentCode, event.code)">{{ event.code }}</a></td>
                    <td class="wrap"><b>{{ event.title }}</b><span v-if="event.context !== ''" class="detail">{{ event.context }}</span><Markdown v-if="event.detail !== ''" :html="detailHtml(event.code)" /></td>
                    <td><FootnoteRefs :notes="event.footnotes" /></td>
                </tr>
            </DataTable>

            <template v-if="split.statusChanges.length > 0">
                <h3 id="report-status">Status changes</h3>
                <p v-for="change in split.statusChanges" :key="change.code">
                    <Time v-if="change.time" :at="change.time" suffix />: {{ change.text }} <FootnoteRefs :notes="change.footnotes" />
                </p>
            </template>

            <template v-for="group in actionGroups" :key="group.id">
                <template v-if="group.rows.length > 0">
                    <h3 :id="group.id">{{ group.title }}</h3>
                    <ul class="items">
                        <li v-for="action in group.rows" :key="action.code">
                            <a class="code" :href="pathFor(incidentCode, action.code)">{{ action.code }}</a> {{ action.name }} <FootnoteRefs :notes="action.footnotes" />
                            <span class="detail"><StateBadge :table="states.actionStatus" :state="action.status" /><template v-if="action.owner"> · owner {{ action.owner }}</template><template v-if="action.due"> · due {{ action.due }}</template><template v-if="action.targets.length > 0"> · {{ action.targets.map((t) => `${t.relation} ${t.code} (${t.name})`).join('; ') }}</template></span>
                        </li>
                    </ul>
                </template>
            </template>

            <template v-if="content.indicators.length > 0">
                <h3 id="report-indicators">Appendix: Indicators</h3>
                <ul class="items">
                    <li v-for="indicator in content.indicators" :key="indicator.code">
                        <a class="code" :href="pathFor(incidentCode, indicator.code)">{{ indicator.code }}</a> {{ indicator.name }} <FootnoteRefs :notes="indicator.footnotes" />
                        <span class="detail">{{ indicator.pattern_type }} · valid from {{ indicator.valid_from }}<template v-if="indicator.valid_until"> until {{ indicator.valid_until }}</template><template v-if="indicator.confidence !== null"> · confidence {{ indicator.confidence }}%</template></span>
                        <code class="pattern">{{ indicator.pattern }}</code>
                    </li>
                </ul>
            </template>

            <h3 id="report-footnotes">Footnotes</h3>
            <ol class="fn-list">
                <li v-for="note in content.footnotes" :id="`fn${note.n}`" :key="note.n">
                    <span class="mono">{{ note.n }}.</span>
                    <div>
                        <a v-if="note.kind === 'evidence'" class="code" :href="pathFor(incidentCode, note.reference)">{{ note.reference }}</a>
                        <span v-else class="code">{{ note.reference }}</span>
                        <StateBadge :table="states.stance" v-if="note.stance === 'supports' || note.stance === 'refutes' || note.stance === 'context'" :state="note.stance" />
                        <Hash v-if="note.sha256 !== ''" :value="note.sha256" />
                        <span class="sub small muted">{{ note.title }}<template v-if="note.locator !== ''"> · {{ note.locator }}</template><template v-if="note.excerpt !== ''"> · <span class="mono">{{ note.excerpt }}</span></template><template v-if="note.via !== ''"> · cited by {{ note.via }}</template></span>
                    </div>
                </li>
            </ol>
        </div>
    </article>
</template>

<style scoped>
.doc { overflow-wrap: anywhere; }
.toc { margin: 12px 0 4px; padding: 10px 14px; border: 1px solid var(--line); border-radius: var(--r-sm); background: var(--panel-2); font-size: var(--t-sm); }
.toc ol { margin: 0; padding-left: 18px; }
.toc ol ol { margin: 2px 0 4px; }
.toc a { color: var(--text-2); text-decoration: none; }
.toc a:hover { color: var(--accent-text); text-decoration: underline; }
.section-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; border-bottom: 1px solid var(--line); margin: 22px 0 6px; padding-bottom: 4px; }
.section-head h3 { margin: 0; padding: 0; border: 0; }
.prose h3 { margin: 22px 0 6px; padding-bottom: 4px; border-bottom: 1px solid var(--line); scroll-margin-top: 76px; }
.finding { margin-top: 14px; }
.finding h4 { margin: 0 0 2px; font-size: var(--t-md); scroll-margin-top: 76px; }
.facts { display: flex; flex-wrap: wrap; gap: 4px 16px; margin: 0 0 4px; }
.narrative { margin-top: 6px; }
.items { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.detail { display: block; font-size: var(--t-xs); color: var(--text-3); }
.pattern { display: block; font-size: var(--t-xs); white-space: pre-wrap; }
.sub { display: block; }
.fn-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 10px; }
.fn-list li { display: grid; grid-template-columns: 40px 1fr; gap: 8px; font-size: var(--t-sm); scroll-margin-top: 76px; }
@media print {
    .no-print { display: none; }
}
</style>
