<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, useId, watch } from 'vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
import { changeLines } from '@/components/observations/historyText';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Field from '@/components/ui/Field.vue';
import Hash from '@/components/ui/Hash.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';
import { pathFor } from '@/lib/codes';
import { errorMessage, formatUtc, humanise } from '@/lib/format';
import * as states from '@/lib/states';
import { kindLabel, skewText } from './query';

const props = defineProps<{ incident: string; event: App.Data.EventDetailData; canWrite: boolean }>();
const emit = defineEmits<{ close: []; changed: [] }>();

const titleId = useId();
const root = ref<HTMLElement | null>(null);
const e = computed(() => props.event);
const url = computed(() => `/api/incidents/${props.incident}/events/${props.event.code}`);
const isStatus = computed(() => e.value.kind === 'incident_status');
const mayWrite = computed(() => props.canWrite && !isStatus.value);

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

const timeText = computed(() => {
    const end = e.value.end_time === null ? '' : ` to ${formatUtc(e.value.end_time)}`;
    return `${formatUtc(e.value.time)}${end} UTC`;
});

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
    <aside ref="root" class="event-panel" role="dialog" aria-modal="false" :aria-labelledby="titleId" tabindex="-1" @keydown="onKey">
        <header class="event-panel-head">
            <div class="grow">
                <h2 :id="titleId"><span class="code">{{ e.code }}</span> {{ kindLabel(e.kind) }}</h2>
            </div>
            <Btn variant="ghost" size="sm" icon="x" icon-only :aria-label="`Close ${e.code}`" @click="emit('close')" />
        </header>

        <div class="event-panel-body stack">
            <Alert v-if="failure" tone="bad"><p>{{ failure }}</p></Alert>

            <form v-if="mode === 'edit'" class="stack" @submit.prevent="saveEdit">
                <Field label="Description" :error="editErrors.description?.[0]" v-slot="{ id, describedBy, invalid }">
                    <textarea :id="id" v-model="description" class="textarea" :aria-describedby="describedBy" :aria-invalid="invalid" required maxlength="2000"></textarea>
                </Field>
                <div class="row"><Btn type="submit" variant="primary" size="sm" :disabled="busy">Save</Btn><Btn size="sm" @click="mode = 'view'">Cancel</Btn></div>
            </form>
            <p v-else class="event-description">{{ e.description }}</p>

            <form v-if="mode === 'cite'" class="stack" @submit.prevent="saveCite">
                <Alert v-if="evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence you can cite yet.</p></Alert>
                <CitationFields v-model="citation" :evidence="evidence" :errors="citationErrors" prefix="citations" :min="1" />
                <div class="row"><Btn type="submit" variant="primary" size="sm" :disabled="busy || evidence.length === 0">Add Citation</Btn><Btn size="sm" @click="mode = 'view'">Cancel</Btn></div>
            </form>

            <div v-if="mayWrite && mode === 'view'" class="row">
                <Btn size="sm" icon="pencil" @click="startEdit">Edit</Btn>
                <Btn size="sm" icon="plus" @click="startCite">Add Citation</Btn>
            </div>
            <p v-else-if="isStatus" class="small muted">Status Event, written by the Lead, cannot be edited or cited.</p>

            <dl class="facts">
                <dt>Time</dt><dd>{{ timeText }}<span class="sub muted">Precision {{ e.precision }}, skew applied</span></dd>
                <dt>Recorded time</dt><dd>{{ formatUtc(e.recorded_time) }} UTC<span class="sub muted">As written {{ e.original_timestamp || 'n/a' }}, source zone {{ e.source_zone || 'n/a' }}</span></dd>
                <dt>Clock Skew</dt>
                <dd>
                    <template v-if="e.skew"><span class="code">{{ e.skew.code }}</span> {{ skewText(e.skew.label) }} on <span class="code">{{ e.skew.host.code }}</span></template>
                    <span v-else class="muted">None applied</span>
                    <span v-if="e.other_skew_hosts.length > 0" class="sub muted">Also skewed: {{ e.other_skew_hosts.join(', ') }}</span>
                </dd>
                <dt>Kind</dt><dd>{{ kindLabel(e.kind) }}</dd>
                <dt>Review State</dt><dd><StateBadge :table="states.reviewState" :state="e.review_state" /></dd>
                <dt>Markings</dt><dd><MarkingGroup :tlp="e.tlp" :pap="e.pap" :inherited-from="e.tlp_inherited ? incident : undefined" /></dd>
                <dt>Recorded by</dt><dd><Author :username="e.author" /><span class="sub"><Time :at="e.recorded_at" suffix /></span></dd>
            </dl>

            <section aria-labelledby="ep-obs">
                <h3 id="ep-obs">Linked Observations</h3>
                <ul v-if="e.observations.length > 0" class="plain-list">
                    <li v-for="o in e.observations" :key="o.code"><Code :code="o.code" :incident="incident" /> {{ o.name }}<span class="sub muted">{{ humanise(o.kind) }}</span></li>
                </ul>
                <p v-else class="small muted">None linked.</p>
                <p v-if="e.threat_actors.length > 0" class="small">Threat Actors: {{ e.threat_actors.join(', ') }}</p>
            </section>

            <section aria-labelledby="ep-sw">
                <h3 id="ep-sw">Software</h3>
                <p v-if="e.software.length > 0" class="code-list"><span v-for="s in e.software" :key="s" class="code">{{ s }}</span></p>
                <p v-else class="small muted">None.</p>
            </section>

            <section aria-labelledby="ep-att">
                <h3 id="ep-att">ATT&amp;CK patterns</h3>
                <p v-if="e.attack_patterns.length > 0" class="code-list"><span v-for="a in e.attack_patterns" :key="a" class="code">{{ a }}</span></p>
                <p v-else class="small muted">None.</p>
            </section>

            <section aria-labelledby="ep-cit">
                <h3 id="ep-cit">Citations <span class="count">{{ e.citations.length }}</span></h3>
                <p v-if="e.citations.length === 0" class="small muted">{{ isStatus ? 'Outside Support.' : 'No Citation yet, so this Event is uncited.' }}</p>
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
            </section>

            <section aria-labelledby="ep-hist">
                <h3 id="ep-hist">History <span class="count">{{ historyTotal }}</span></h3>
                <Alert v-if="historyError" tone="bad"><p>{{ historyError }}</p></Alert>
                <p v-else-if="history.length === 0" class="small muted">No history loaded.</p>
                <ul v-else class="plain-list">
                    <li v-for="entry in history" :key="entry.id">
                        <b>{{ entry.subject }}</b> {{ entry.action }} by <Author :username="entry.author" />
                        <template v-for="line in changeLines(entry.action, entry.changes)" :key="line"><br /><span class="small muted">{{ line }}</span></template>
                        <span class="sub muted">{{ formatUtc(entry.occurred_at) }} UTC</span>
                    </li>
                </ul>
            </section>
        </div>
    </aside>
</template>

<style scoped>
.event-panel { position: fixed; top: var(--top-h); right: 0; bottom: 0; width: min(440px, 100vw); background: var(--panel); border-left: 1px solid var(--line-strong); box-shadow: var(--shadow-pop); display: flex; flex-direction: column; z-index: 30; }
.event-panel:focus { outline: none; }
.event-panel-head { display: flex; align-items: center; gap: 8px; padding: 12px 16px; border-bottom: 1px solid var(--line); }
.event-panel-head h2 { margin: 0; font-size: 16px; }
.event-panel-body { overflow-y: auto; padding: 16px; }
.event-description { margin: 0; white-space: pre-wrap; }
.facts { display: grid; grid-template-columns: 110px 1fr; gap: 8px 12px; margin: 0; }
.facts dt { color: var(--text-3); font-size: var(--t-xs); }
.facts dd { margin: 0; }
.sub { display: block; }
h3 { margin: 0 0 6px; font-size: 13px; }
.plain-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
.code-list { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; }
</style>
