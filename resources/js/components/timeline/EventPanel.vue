<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import CategoryPicker from '@/components/categories/CategoryPicker.vue';
import MarkingsDialog from '@/components/markings/MarkingsDialog.vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
import { changeLines } from '@/components/observations/historyText';
import ObservationPicker from '@/components/observations/ObservationPicker.vue';
import TagChips from '@/components/tags/TagChips.vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Markdown from '@/components/text/Markdown.vue';
import MarkdownField from '@/components/text/MarkdownField.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Field from '@/components/ui/Field.vue';
import Hash from '@/components/ui/Hash.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import TlpDot from '@/components/ui/TlpDot.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';
import { incidentPath, pathFor } from '@/lib/codes';
import { errorMessage, formatUtc, plural } from '@/lib/format';
import * as states from '@/lib/states';
import { fullStamp, recordedEnd } from './narrative';
import { actorOf, actorSides, bases, basisLabel, categoryText, clock, fromInputTime, kindLabel, skewText } from './query';

const props = defineProps<{ incident: string; event: App.Data.EventDetailData; canWrite: boolean; closed?: boolean; mayLoosen?: boolean }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const root = ref<HTMLElement | null>(null);
const e = computed(() => props.event);
const url = computed(() => `/api/incidents/${props.incident}/events/${props.event.code}`);
const isStatus = computed(() => e.value.kind === 'incident_status');
const mayWrite = computed(() => props.canWrite && props.closed !== true && !isStatus.value);
const pagePath = computed(() => `${incidentPath(props.incident, 'timeline')}?event=${props.event.code}`);

onMounted(async () => {
    await nextTick();
    root.value?.focus({ preventScroll: true });
});

const history = ref<App.Data.HistoryEntryData[]>([]);
const historyTotal = ref(0);
const historyError = ref('');
async function loadHistory(): Promise<void> {
    historyError.value = '';
    try {
        const page = await api.get<App.Data.ObservationHistoryData>(`${url.value}/history?limit=20`);
        history.value = page.entries;
        historyTotal.value = page.total;
    } catch (error) {
        historyError.value = errorMessage(error);
    }
}
watch(() => [e.value.code, e.value.version, e.value.citation_count], loadHistory, { immediate: true });

const seconds = computed(() => e.value.precision === 'second');
const timeText = computed(() => {
    const start = fullStamp(e.value.time, seconds.value);
    const end = e.value.end_time;
    if (end === null) {
        return start;
    }
    const sameDay = end.slice(0, 10) === e.value.time.slice(0, 10);
    return `${start} to ${sameDay ? (seconds.value ? clock(end) : clock(end).slice(0, 5)) : fullStamp(end, seconds.value)}`;
});
const leadMeta = computed(() => [e.value.basis === null ? null : basisLabel(e.value.basis).toLowerCase(), e.value.confidence === null ? null : `confidence ${e.value.confidence}`].filter((p) => p !== null).join(' · '));
const roleCodes = computed(() => new Set([...e.value.sources, ...e.value.targets].map((o) => o.code)));
const involved = computed(() => e.value.observations.filter((o) => !roleCodes.value.has(o.code)));

const citationsOpen = ref(false);
const citationSummary = computed(() => {
    const byStance = new Map<string, number>();
    for (const c of e.value.citations) {
        byStance.set(c.stance, (byStance.get(c.stance) ?? 0) + 1);
    }
    const parts = [...byStance].map(([stance, n]) => {
        const label = states.stance[stance as keyof typeof states.stance]?.label ?? stance;
        return byStance.size === 1 ? label : `${n} ${label}`;
    });
    return `${plural(e.value.citations.length, 'Citation')} · ${parts.join(', ')}`;
});

const markingsOpen = ref(false);
const markingsRecord = computed<App.Data.MarkingsData>(() => ({ code: e.value.code, tlp: e.value.tlp, pap: e.value.pap, version: e.value.version, tlp_inherited: e.value.tlp_inherited, pap_inherited: e.value.pap_inherited }));
function markingsSaved(): void {
    markingsOpen.value = false;
    emit('changed');
}

const mode = ref<'view' | 'edit' | 'cite'>('view');
const busy = ref(false);
const failure = ref('');

interface Draft {
    title: string;
    description: string;
    time: string;
    end: string;
    precision: App.Timeline.Precision;
    category: string | null;
    actor: App.Timeline.ActorSide | '';
    basis: App.Timeline.EventBasis | '';
    confidence: string | number;
    sources: string[];
    targets: string[];
}
const precisions: readonly App.Timeline.Precision[] = ['second', 'minute', 'hour', 'day'];
/** Times as the source clock recorded them: the shown times carry the Clock Skew, and saving those would shift the Event. */
function draftOf(ev: App.Data.EventDetailData): Draft {
    return {
        title: ev.title,
        description: ev.description,
        time: ev.recorded_time,
        end: recordedEnd(ev.end_time, ev.skew?.offset_seconds ?? 0) ?? '',
        precision: ev.precision,
        category: ev.category,
        actor: ev.actor_side ?? '',
        basis: ev.basis ?? '',
        confidence: ev.confidence ?? '',
        sources: ev.sources.map((o) => o.code),
        targets: ev.targets.map((o) => o.code),
    };
}
const draft = ref<Draft>(draftOf(props.event));
const editErrors = ref<Record<string, string[]>>({});
const fieldError = (key: string): string | undefined => editErrors.value[key]?.[0] ?? Object.entries(editErrors.value).find(([k]) => k.startsWith(`${key}.`))?.[1][0];
function startEdit(): void {
    draft.value = draftOf(e.value);
    editErrors.value = {};
    failure.value = '';
    mode.value = 'edit';
}
/** Only what changed, so an edit never rewrites fields the user did not touch. */
function changes(from: Draft, to: Draft): Record<string, unknown> {
    const out: Record<string, unknown> = {};
    const same = (a: unknown, b: unknown): boolean => JSON.stringify(a) === JSON.stringify(b);
    if (to.title !== from.title) out.title = to.title;
    if (to.description !== from.description) out.description = to.description;
    if (to.time !== from.time) out.time = fromInputTime(to.time) ?? '';
    if (to.end !== from.end) out.end_time = fromInputTime(to.end);
    if (to.precision !== from.precision) out.precision = to.precision;
    if (to.category !== from.category) out.category = to.category;
    if (to.actor !== from.actor) out.actor_side = to.actor === '' ? null : to.actor;
    if (to.basis !== from.basis) out.basis = to.basis === '' ? null : to.basis;
    if (String(to.confidence) !== String(from.confidence)) out.confidence = to.confidence === '' ? null : Number(to.confidence);
    if (!same(to.sources, from.sources)) out.sources = to.sources;
    if (!same(to.targets, from.targets)) out.targets = to.targets;
    return out;
}
async function saveEdit(): Promise<void> {
    const body = changes(draftOf(e.value), draft.value);
    if (Object.keys(body).length === 0) {
        mode.value = 'view';
        return;
    }
    busy.value = true;
    editErrors.value = {};
    failure.value = '';
    try {
        await api.patch(url.value, { version: e.value.version, ...body });
        mode.value = 'view';
        toast(`${e.value.code} updated.`);
        emit('changed');
        await nextTick();
        root.value?.focus({ preventScroll: true });
    } catch (error) {
        if (isStale(error)) {
            failure.value = `${e.value.code} changed since you opened it. Close and reopen it to see the current version.`;
            emit('changed');
        } else if (error instanceof ApiError && error.status === 422) {
            editErrors.value = error.errors;
        } else {
            failure.value = errorMessage(error);
        }
    } finally {
        busy.value = false;
    }
}

const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const citation = ref<CitationDraft[]>([emptyCitation()]);
const citationErrors = ref<Record<string, string[]>>({});
async function startCite(): Promise<void> {
    citationErrors.value = {};
    failure.value = '';
    mode.value = 'cite';
    try {
        if (evidence.value.length === 0) {
            evidence.value = await loadCitableEvidence(props.incident);
        }
    } catch (error) {
        failure.value = errorMessage(error);
    }
    citation.value = [emptyCitation(evidence.value[0]?.code)];
}
async function saveCite(): Promise<void> {
    const one = citation.value[0];
    if (one === undefined) {
        return;
    }
    busy.value = true;
    citationErrors.value = {};
    failure.value = '';
    try {
        await api.post(`${url.value}/citations`, { ...one });
        mode.value = 'view';
        toast('Citation added.');
        emit('changed');
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            citationErrors.value = Object.fromEntries(Object.entries(error.errors).map(([key, messages]) => [`citations.0.${key}`, messages]));
        } else {
            failure.value = errorMessage(error);
        }
    } finally {
        busy.value = false;
    }
}

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape' && !markingsOpen.value) {
        event.stopPropagation();
        emit('close');
    }
}
</script>

<template>
    <aside ref="root" class="tl-panel" role="dialog" aria-modal="false" :aria-label="`${e.code} details`" tabindex="-1" @keydown="onKey">
        <div class="panel">
            <div class="p-head">
                <span class="mono"><Link :href="pagePath">{{ e.code }}</Link> · {{ kindLabel(e.kind) }}</span>
                <Btn variant="ghost" size="sm" icon="x" icon-only :aria-label="`Close ${e.code}`" @click="emit('close')" />
            </div>
            <div class="panel-body">
                <h2 class="p-title">{{ e.title }}</h2>
                <div v-if="!isStatus" class="p-lead">
                    <StateBadge :table="states.actorSide" :state="actorOf(e)" />
                    <span v-if="e.category !== null" class="p-cat">{{ categoryText(e.category) }}<span v-if="e.category_retired" class="muted"> (retired)</span></span>
                    <span v-if="leadMeta" class="muted">· {{ leadMeta }}</span>
                    <StateBadge v-if="e.review_state !== 'accepted'" :table="states.reviewState" :state="e.review_state" />
                </div>

                <Alert v-if="failure" tone="bad"><p>{{ failure }}</p></Alert>

                <form v-if="mode === 'edit'" class="stack" :aria-label="`Edit ${e.code}`" @submit.prevent="saveEdit">
                    <Field label="Title" :error="fieldError('title')" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="draft.title" class="input" :aria-describedby="describedBy" :aria-invalid="invalid" required maxlength="200" /></Field>
                    <MarkdownField v-model="draft.description" label="Description" optional :error="fieldError('description')" :maxlength="20000" />
                    <Field label="Time (UTC, as recorded)" hint="Before Clock Skew" :error="fieldError('time')" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="draft.time" class="input input--time mono" :aria-describedby="describedBy" :aria-invalid="invalid" required /></Field>
                    <Field label="End time (UTC, as recorded)" optional :error="fieldError('end_time')" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="draft.end" class="input input--time mono" :aria-describedby="describedBy" :aria-invalid="invalid" /></Field>
                    <div class="two">
                        <Field label="Precision" v-slot="{ id }"><select :id="id" v-model="draft.precision" class="select"><option v-for="p in precisions" :key="p" :value="p">{{ p }}</option></select></Field>
                        <Field label="Confidence" optional hint="0 to 100" :error="fieldError('confidence')" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="draft.confidence" class="input mono" type="number" min="0" max="100" step="1" :aria-describedby="describedBy" :aria-invalid="invalid" /></Field>
                        <Field label="Actor" optional :error="fieldError('actor_side')" v-slot="{ id, describedBy, invalid }"><select :id="id" v-model="draft.actor" class="select" :aria-describedby="describedBy" :aria-invalid="invalid"><option value="">Not set</option><option v-for="a in actorSides" :key="a" :value="a">{{ states.actorSide[a].label }}</option></select></Field>
                        <Field label="Basis" optional :error="fieldError('basis')" v-slot="{ id, describedBy, invalid }"><select :id="id" v-model="draft.basis" class="select" :aria-describedby="describedBy" :aria-invalid="invalid"><option value="">Not set</option><option v-for="b in bases" :key="b" :value="b">{{ basisLabel(b) }}</option></select></Field>
                    </div>
                    <CategoryPicker v-model="draft.category" subject="event" :kind="null" :error="fieldError('category')" />
                    <Field label="Source" optional :error="fieldError('sources')" v-slot="{ id, describedBy, invalid }"><ObservationPicker v-model="draft.sources" :incident="incident" :id="id" :described-by="describedBy" :invalid="invalid" /></Field>
                    <Field label="Target" optional :error="fieldError('targets')" v-slot="{ id, describedBy, invalid }"><ObservationPicker v-model="draft.targets" :incident="incident" :id="id" :described-by="describedBy" :invalid="invalid" /></Field>
                    <div class="row"><Btn type="submit" variant="primary" size="sm" :disabled="busy">Save</Btn><Btn size="sm" @click="mode = 'view'">Cancel</Btn></div>
                </form>
                <Markdown v-else-if="e.description_html !== '' && e.description.trim() !== e.title" :html="e.description_html" />

                <form v-if="mode === 'cite'" class="stack" @submit.prevent="saveCite">
                    <Alert v-if="evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence you can cite yet.</p></Alert>
                    <CitationFields v-model="citation" :evidence="evidence" :errors="citationErrors" prefix="citations" :min="1" />
                    <div class="row"><Btn type="submit" variant="primary" size="sm" :disabled="busy || evidence.length === 0">Add Citation</Btn><Btn size="sm" @click="mode = 'view'">Cancel</Btn></div>
                </form>

                <dl class="facts">
                    <dt>Time</dt>
                    <dd>
                        <span class="mono" :title="`${formatUtc(e.time)} UTC`">{{ timeText }}</span>, {{ e.precision }}
                        <template v-if="e.skew"><span class="sub mono">recorded {{ clock(e.recorded_time) }}</span><span class="sub mono">skew {{ skewText(e.skew.label) }}, <span class="code">{{ e.skew.code }}</span></span></template>
                        <span v-if="e.other_skew_hosts.length > 0" class="sub">Also skewed: {{ e.other_skew_hosts.join(', ') }}</span>
                    </dd>
                    <template v-if="!isStatus">
                        <dt>Source</dt>
                        <dd class="links"><span v-for="o in e.sources" :key="o.code"><Code :code="o.code" :incident="incident" /> <span class="mono">{{ o.name }}</span></span><span v-if="e.sources.length === 0" class="muted">None</span></dd>
                        <dt>Target</dt>
                        <dd class="links"><span v-for="o in e.targets" :key="o.code"><Code :code="o.code" :incident="incident" /> <span class="mono">{{ o.name }}</span></span><span v-if="e.targets.length === 0" class="muted">None</span></dd>
                        <template v-if="involved.length > 0"><dt>Involved</dt><dd class="links"><span v-for="o in involved" :key="o.code"><Code :code="o.code" :incident="incident" /> {{ o.name }}</span></dd></template>
                    </template>
                    <template v-if="e.attack_patterns.length > 0"><dt>ATT&amp;CK</dt><dd class="links"><span v-for="a in e.attack_pattern_names" :key="a.attack_id"><span class="mono">{{ a.attack_id }}</span> {{ a.name }}</span></dd></template>
                    <template v-if="e.software.length > 0"><dt>Software</dt><dd class="links"><span v-for="s in e.software" :key="s" class="mono">{{ s }}</span></dd></template>
                    <dt>Author</dt><dd><Author :username="e.author" /><span class="sub"><Time :at="e.recorded_at" suffix /></span></dd>
                    <dt>TLP</dt>
                    <dd class="tlp-row">
                        <TlpDot :tlp="e.tlp" /><span class="mono">{{ e.tlp }}</span><span class="muted">{{ e.tlp_inherited ? 'Incident default' : 'Own marking' }}</span>
                        <MarkingBadge v-if="!e.pap_inherited" kind="PAP" :value="e.pap" />
                        <button v-if="mayWrite" type="button" class="linklike" :aria-label="`Change markings of ${e.code}`" @click="markingsOpen = true">Change</button>
                    </dd>
                    <dt>Tags</dt><dd><TagEditor v-if="mayWrite" :incident="incident" :url="`${url}/tags`" :tags="e.tags" can-write @changed="emit('changed')" /><TagChips v-else-if="e.tags.length > 0" :tags="e.tags" /><span v-else class="muted">None</span></dd>
                </dl>

                <div class="cites">
                    <template v-if="e.citations.length === 0">
                        <p v-if="isStatus" class="small muted">Outside Support. Status Events are written by the Lead and cannot be edited or cited.</p>
                        <template v-else>
                            <Badge tone="warn" icon="alert">Uncited</Badge>
                            <p class="small muted">This Event cannot support a Finding until Evidence is cited.</p>
                        </template>
                    </template>
                    <template v-else>
                        <div class="cites-head"><span>{{ citationSummary }}</span><button type="button" class="linklike" :aria-expanded="citationsOpen" aria-controls="event-citations" @click="citationsOpen = !citationsOpen">{{ citationsOpen ? 'Hide' : 'Show' }}</button></div>
                        <ul v-if="citationsOpen" id="event-citations" class="plain-list">
                            <li v-for="c in e.citations" :key="c.id" class="citation">
                                <Link class="code" :href="pathFor(incident, c.evidence)">{{ c.evidence }}</Link>
                                <StateBadge :table="states.stance" :state="c.stance" square />
                                <span v-if="c.restricted" class="sub">Restricted Evidence</span>
                                <template v-else>
                                    <span class="sub">{{ c.evidence_title }}</span>
                                    <span v-if="c.locator || c.excerpt" class="sub mono">{{ [c.locator, c.excerpt].filter(Boolean).join(' · ') }}</span>
                                </template>
                                <span class="sub"><Hash :value="c.sha256" /></span>
                            </li>
                        </ul>
                    </template>
                    <p v-if="e.cited_by.length > 0" class="small">Cited by <template v-for="f in e.cited_by" :key="f"><Code :code="f" :incident="incident" /> </template></p>
                </div>

                <div v-if="mayWrite && mode === 'view'" class="p-actions">
                    <Btn size="sm" variant="primary" icon="link" @click="startCite">Cite Evidence</Btn>
                    <Btn size="sm" icon="pencil" @click="startEdit">Edit</Btn>
                </div>

                <details class="history">
                    <summary>History <span class="count">{{ historyTotal }}</span></summary>
                    <Alert v-if="historyError" tone="bad"><p>{{ historyError }}</p></Alert>
                    <p v-else-if="history.length === 0" class="small muted">No history loaded.</p>
                    <ul v-else class="plain-list">
                        <li v-for="entry in history" :key="entry.id">
                            <b>{{ entry.subject }}</b> {{ entry.action }} by <Author :username="entry.author" />
                            <template v-for="line in changeLines(entry.action, entry.changes)" :key="line"><br /><span class="small muted">{{ line }}</span></template>
                            <span class="sub muted">{{ formatUtc(entry.occurred_at) }} UTC</span>
                        </li>
                    </ul>
                </details>
            </div>
        </div>
        <p class="kbd-hint"><kbd>J</kbd><kbd>K</kbd> next and previous Event <kbd>Esc</kbd> close</p>
        <MarkingsDialog v-if="markingsOpen" open :incident="incident" :record="markingsRecord" :label="e.code" :may-loosen="mayLoosen === true" @close="markingsOpen = false" @saved="markingsSaved" @stale="markingsSaved" />
    </aside>
</template>

<style scoped>
.tl-panel { display: flex; flex-direction: column; gap: 16px; }
.tl-panel:focus { outline: none; }
.p-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 8px 0 16px; font-size: var(--t-xs); color: var(--text-3); }
.p-head a { color: inherit; }
.tl-panel .panel-body { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; padding-top: 4px; font-size: var(--t-sm); }
.tl-panel .panel-body :deep(.md) { overflow-wrap: anywhere; }
.p-title { margin: 0; font-size: var(--t-lg); line-height: 1.35; font-weight: 600; letter-spacing: -0.01em; text-wrap: pretty; }
.p-lead { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: -6px; font-size: var(--t-xs); }
.p-cat { color: var(--text-2); font-weight: 500; }
.tl-panel .small.muted { margin: 6px 0 0; }
.facts { display: grid; grid-template-columns: 76px minmax(0, 1fr); gap: 8px 10px; margin: 0; font-size: var(--t-xs); }
.facts dt { color: var(--text-3); }
.facts dd { margin: 0; min-width: 0; overflow-wrap: anywhere; }
.sub { display: block; color: var(--text-3); }
.links { display: flex; flex-direction: column; gap: 4px; }
.tlp-row { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.plain-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.cites { border-top: 1px solid var(--line); padding-top: 10px; }
.cites-head { display: flex; justify-content: space-between; gap: 8px; color: var(--text-2); }
.cites .plain-list { margin-top: 10px; }
.linklike { padding: 0; border: 0; background: none; color: var(--accent-text); font: inherit; cursor: pointer; }
.linklike:hover { text-decoration: underline; }
.two { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
.p-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.history summary { cursor: pointer; font-size: var(--t-xs); font-weight: 600; color: var(--text-2); }
.history .plain-list { margin-top: 8px; }
.kbd-hint { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 6px; margin: 0; font-size: var(--t-xs); color: var(--text-3); }
kbd { padding: 2px 5px; border: 1px solid var(--line-strong); border-radius: 4px; background: var(--panel-2); color: var(--text-2); font: 500 11px/1 var(--mono); }
@media (max-width: 1100px) {
    .tl-panel { position: fixed; z-index: 30; top: var(--top-h); right: 0; bottom: 0; width: min(380px, 100%); padding: 16px; overflow-y: auto; background: var(--bg); border-left: 1px solid var(--line); box-shadow: var(--shadow-pop); }
}
@media (max-width: 720px) {
    .tl-panel { width: 100%; border-left: 0; }
}
</style>
