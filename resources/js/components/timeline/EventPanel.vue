<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
import { changeLines } from '@/components/observations/historyText';
import TagChips from '@/components/tags/TagChips.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Field from '@/components/ui/Field.vue';
import Hash from '@/components/ui/Hash.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';
import { incidentPath, pathFor } from '@/lib/codes';
import { errorMessage, formatUtc } from '@/lib/format';
import * as states from '@/lib/states';
import { clock, kindLabel, skewText } from './query';

const props = defineProps<{ incident: string; event: App.Data.EventDetailData; canWrite: boolean; closed?: boolean }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const root = ref<HTMLElement | null>(null);
const e = computed(() => props.event);
const url = computed(() => `/api/incidents/${props.incident}/events/${props.event.code}`);
const isStatus = computed(() => e.value.kind === 'incident_status');
const mayWrite = computed(() => props.canWrite && props.closed !== true && !isStatus.value);
const pagePath = computed(() => `${incidentPath(props.incident, 'timeline')}?event=${props.event.code}`);

onMounted(async () => {
    await nextTick();
    root.value?.focus();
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

const shortClock = (iso: string): string => (e.value.precision === 'second' ? clock(iso) : clock(iso).slice(0, 5));
const timeText = computed(() => `${shortClock(e.value.time)}${e.value.end_time === null ? '' : ` to ${shortClock(e.value.end_time)}`}`);

const mode = ref<'view' | 'edit' | 'cite'>('view');
const busy = ref(false);
const failure = ref('');

const description = ref('');
const editErrors = ref<Record<string, string[]>>({});
function startEdit(): void {
    description.value = e.value.description;
    editErrors.value = {};
    failure.value = '';
    mode.value = 'edit';
}
async function saveEdit(): Promise<void> {
    busy.value = true;
    editErrors.value = {};
    failure.value = '';
    try {
        await api.patch(url.value, { version: e.value.version, description: description.value });
        mode.value = 'view';
        toast(`${e.value.code} updated.`);
        emit('changed');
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
    const draft = citation.value[0];
    if (draft === undefined) {
        return;
    }
    busy.value = true;
    citationErrors.value = {};
    failure.value = '';
    try {
        await api.post(`${url.value}/citations`, { ...draft });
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
    if (event.key === 'Escape') {
        event.stopPropagation();
        emit('close');
    }
}
</script>

<template>
    <aside ref="root" class="tl-panel" role="dialog" aria-modal="false" :aria-label="`${e.code} details`" tabindex="-1" @keydown="onKey">
        <div class="panel">
            <div class="panel-head">
                <h3><Link class="code" :href="pagePath">{{ e.code }}</Link> {{ kindLabel(e.kind) }}</h3>
                <StateBadge :table="states.reviewState" :state="e.review_state" />
                <Btn variant="ghost" size="sm" icon="x" icon-only :aria-label="`Close ${e.code}`" @click="emit('close')" />
            </div>
            <div class="panel-body">
                <Alert v-if="failure" tone="bad"><p>{{ failure }}</p></Alert>

                <form v-if="mode === 'edit'" class="stack" @submit.prevent="saveEdit">
                    <Field label="Description" :error="editErrors.description?.[0]" v-slot="{ id, describedBy, invalid }">
                        <textarea :id="id" v-model="description" class="textarea" :aria-describedby="describedBy" :aria-invalid="invalid" required maxlength="2000"></textarea>
                    </Field>
                    <div class="row"><Btn type="submit" variant="primary" size="sm" :disabled="busy">Save</Btn><Btn size="sm" @click="mode = 'view'">Cancel</Btn></div>
                </form>

                <form v-if="mode === 'cite'" class="stack" @submit.prevent="saveCite">
                    <Alert v-if="evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence you can cite yet.</p></Alert>
                    <CitationFields v-model="citation" :evidence="evidence" :errors="citationErrors" prefix="citations" :min="1" />
                    <div class="row"><Btn type="submit" variant="primary" size="sm" :disabled="busy || evidence.length === 0">Add Citation</Btn><Btn size="sm" @click="mode = 'view'">Cancel</Btn></div>
                </form>

                <div>
                    <h4>Citations <span v-if="e.citations.length > 0" class="count">{{ e.citations.length }}</span></h4>
                    <template v-if="e.citations.length === 0">
                        <p v-if="isStatus" class="small muted">Outside Support.</p>
                        <template v-else>
                            <Badge tone="warn" icon="alert">Uncited</Badge>
                            <p class="small muted">This Event cannot support a Finding until Evidence is cited.</p>
                        </template>
                    </template>
                    <ul v-else class="plain-list">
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
                    <p v-if="e.cited_by.length > 0" class="small">Cited by <template v-for="f in e.cited_by" :key="f"><Code :code="f" :incident="incident" /> </template></p>
                </div>

                <dl class="facts">
                    <dt>Time</dt>
                    <dd>
                        <span class="mono" :title="`${formatUtc(e.time)} UTC`">{{ timeText }}</span>, {{ e.precision }}
                        <span class="sub mono">recorded {{ clock(e.recorded_time) }}</span>
                        <span v-if="e.skew" class="sub mono">skew {{ skewText(e.skew.label) }}, <span class="code">{{ e.skew.code }}</span></span>
                        <span v-if="e.other_skew_hosts.length > 0" class="sub">Also skewed: {{ e.other_skew_hosts.join(', ') }}</span>
                    </dd>
                    <dt>Linked</dt>
                    <dd class="links">
                        <span v-for="o in e.observations" :key="o.code"><Code :code="o.code" :incident="incident" /> {{ o.name }}</span>
                        <span v-if="e.threat_actors.length > 0">Threat Actors: {{ e.threat_actors.join(', ') }}</span>
                        <span v-if="e.observations.length === 0 && e.threat_actors.length === 0" class="muted">None linked</span>
                    </dd>
                    <template v-if="e.attack_patterns.length > 0"><dt>ATT&amp;CK</dt><dd class="links"><span v-for="a in e.attack_pattern_names" :key="a.attack_id"><span class="mono">{{ a.attack_id }}</span> {{ a.name }}</span></dd></template>
                    <template v-if="e.software.length > 0"><dt>Software</dt><dd class="links"><span v-for="s in e.software" :key="s" class="mono">{{ s }}</span></dd></template>
                    <dt>Author</dt><dd><Author :username="e.author" /><span class="sub"><Time :at="e.recorded_at" suffix /></span></dd>
                    <dt>Markings</dt><dd><MarkingGroup :tlp="e.tlp" :pap="e.pap_inherited ? undefined : e.pap" :inherited-from="e.tlp_inherited ? incident : undefined" /></dd>
                    <dt>Tags</dt><dd><TagChips v-if="e.tags.length > 0" :tags="e.tags" /><span v-else class="muted">None</span></dd>
                </dl>

                <p v-if="isStatus" class="small muted">Status Event, written by the Lead, cannot be edited or cited.</p>
                <div v-else-if="mayWrite && mode === 'view'" class="p-actions">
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
    </aside>
</template>

<style scoped>
.tl-panel { display: flex; flex-direction: column; gap: 16px; }
.tl-panel:focus { outline: none; }
.tl-panel .panel-head h3 a { color: inherit; }
.tl-panel .panel-head .btn--icon { margin-right: -6px; }
.tl-panel .panel-body { display: grid; gap: 16px; font-size: var(--t-sm); }
.tl-panel h4 { margin: 0 0 6px; font-size: var(--t-xs); font-weight: 600; color: var(--text-2); }
.tl-panel .small.muted { margin: 6px 0 0; }
.facts { display: grid; grid-template-columns: 76px 1fr; gap: 8px 10px; margin: 0; font-size: var(--t-xs); }
.facts dt { color: var(--text-3); }
.facts dd { margin: 0; }
.sub { display: block; color: var(--text-3); }
.links { display: flex; flex-direction: column; gap: 4px; }
.p-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.plain-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.history summary { cursor: pointer; font-size: var(--t-xs); font-weight: 600; color: var(--text-2); }
.history .plain-list { margin-top: 8px; }
.kbd-hint { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 6px; margin: 0; font-size: var(--t-xs); color: var(--text-3); }
kbd { padding: 2px 5px; border: 1px solid var(--line-strong); border-radius: 4px; background: var(--panel-2); color: var(--text-2); font: 500 11px/1 var(--mono); }
@media (max-width: 1100px) {
    .tl-panel { position: fixed; z-index: 30; top: var(--top-h); right: 0; bottom: 0; width: min(340px, 100%); padding: 16px; overflow-y: auto; background: var(--bg); border-left: 1px solid var(--line); box-shadow: var(--shadow-pop); }
}
@media (max-width: 720px) {
    .tl-panel { width: 100%; border-left: 0; }
}
</style>
