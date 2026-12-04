<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import AttributeFields, { type Values } from '@/components/observations/AttributeFields.vue';
import CitationFields, { type CitationDraft, emptyCitation } from '@/components/observations/CitationFields.vue';
import { kindFields, kindIcon, kindLabel, payloadFrom, valuesFrom } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import ReviewStateBadge from '@/components/ui/ReviewStateBadge.vue';
import StanceBadge from '@/components/ui/StanceBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import VerdictBadge from '@/components/ui/VerdictBadge.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { incidentPath, pathFor } from '@/lib/codes';
import { formatUtc, plural } from '@/lib/format';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.ObservationPageData }>();

const shared = usePage();
const incident = computed(() => (shared.props.incident as App.Data.IncidentContextData).incident);
const code = computed(() => incident.value.code);
const o = computed(() => props.page.observation);
const base = computed(() => `/api/incidents/${code.value}`);
const closed = computed(() => incident.value.status === 'closed');
const canWrite = computed(() => props.page.can_write && !closed.value);
const list = computed(() => incidentPath(code.value, 'observations'));
const here = computed(() => `${list.value}/${o.value.code}`);
const links = computed(() => [...o.value.outgoing, ...o.value.incoming]);
const proposedLinks = computed(() => links.value.filter((link) => link.review_state === 'proposed'));
const isHost = computed(() => o.value.kind === 'host');

const attributeRows = computed(() =>
    kindFields[o.value.kind]
        .map((field) => ({ label: field.label, value: o.value.attributes[field.name] ?? null, instant: field.type === 'instant', key: field.name }))
        .filter((row) => row.value !== null && row.value !== ''),
);

function reload(): void {
    router.reload({ only: ['page', 'incident'] });
    void loadLazy();
}

function failure(error: unknown, fallback: string): string {
    return error instanceof Error ? error.message : fallback;
}

/* Lazy panels: Events, Clock Skew, Merges and History come from the API. */
const events = ref<App.Data.GraphEventData[] | null>(null);
const skew = ref<App.Data.SkewData | null>(null);
const merges = ref<App.Data.MergeRecordData[]>([]);
const history = ref<App.Data.HistoryEntryData[]>([]);
const historyTotal = ref(0);
const historyNext = ref<number | null>(null);
const lazyError = ref('');

async function loadLazy(): Promise<void> {
    lazyError.value = '';
    try {
        const [graph, mergeList, page] = await Promise.all([
            api.get<App.Data.GraphData>(`${base.value}/graph?root=${o.value.code}&depth=1`),
            api.get<App.Data.MergeRecordData[]>(`${base.value}/observations/${o.value.code}/merges`),
            api.get<App.Data.ObservationHistoryData>(`${base.value}/observations/${o.value.code}/history?limit=10`),
        ]);
        events.value = graph.nodes.find((node) => node.code === o.value.code)?.events ?? [];
        merges.value = mergeList;
        history.value = page.entries;
        historyTotal.value = page.total;
        historyNext.value = page.next_cursor;
        skew.value = null;
        if (isHost.value) {
            try {
                skew.value = await api.get<App.Data.SkewData>(`${base.value}/hosts/${o.value.code}/clock-skew`);
            } catch (error) {
                if (!(error instanceof ApiError && error.status === 404)) {
                    throw error;
                }
            }
        }
    } catch (error) {
        lazyError.value = failure(error, 'Part of this page did not load.');
    }
}

async function moreHistory(): Promise<void> {
    if (historyNext.value === null) {
        return;
    }
    const page = await api.get<App.Data.ObservationHistoryData>(`${base.value}/observations/${o.value.code}/history?limit=10&cursor=${historyNext.value}`);
    history.value = [...history.value, ...page.entries];
    historyNext.value = page.next_cursor;
}

onMounted(loadLazy);

/* Edit */
const editing = ref(false);
const editValues = ref<Values>({});
const editErrors = ref<Record<string, string[]>>({});
const editFailure = ref('');

function openEdit(): void {
    editValues.value = valuesFrom(o.value.kind, o.value.attributes);
    editErrors.value = {};
    editFailure.value = '';
    editing.value = true;
}

async function saveEdit(): Promise<void> {
    editErrors.value = {};
    editFailure.value = '';
    try {
        await api.patch(`${base.value}/observations/${o.value.code}`, { version: o.value.version, ...payloadFrom(o.value.kind, editValues.value) });
        editing.value = false;
        toast(`${o.value.code} was updated.`);
        reload();
    } catch (error) {
        if (isStale<App.Data.ObservationData>(error)) {
            editFailure.value = `${error.body.message} Reload to see version ${error.body.current.version}, then repeat your change.`;
        } else if (error instanceof ApiError && error.status === 422) {
            editErrors.value = error.errors;
        } else {
            editFailure.value = failure(error, 'The change was not applied.');
        }
    }
}

/* Relationship */
const relating = ref(false);
const relation = reactive({ type: 'related-to', other: '', direction: 'out' as 'out' | 'in', description: '' });
const relationErrors = ref<Record<string, string[]>>({});
const relationFailure = ref('');
const types = ref<App.Data.RelationshipTypeData[]>([]);
const choices = ref<App.Data.ObservationData[]>([]);

async function openRelation(): Promise<void> {
    relationErrors.value = {};
    relationFailure.value = '';
    Object.assign(relation, { type: 'related-to', other: '', direction: 'out', description: '' });
    relating.value = true;
    if (types.value.length === 0) {
        [types.value, choices.value] = await Promise.all([
            api.get<App.Data.RelationshipTypeData[]>(`${base.value}/relationship-types`),
            api.get<App.Data.ObservationData[]>(`${base.value}/observations`),
        ]);
    }
}

const typeOptions = computed(() => types.value.filter((type) => type.name !== 'duplicate-of'));
const otherOptions = computed(() => choices.value.filter((item) => item.code !== o.value.code));

async function saveRelation(): Promise<void> {
    relationErrors.value = {};
    relationFailure.value = '';
    const outgoing = relation.direction === 'out';
    try {
        await api.post(`${base.value}/relationships`, {
            type: relation.type,
            source: outgoing ? o.value.code : relation.other,
            target: outgoing ? relation.other : o.value.code,
            description: relation.description,
        });
        relating.value = false;
        toast('Relationship recorded.');
        reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            relationErrors.value = error.errors;
        } else {
            relationFailure.value = failure(error, 'The Relationship was not recorded.');
        }
    }
}

/* Citations */
const citing = ref(false);
const citation = ref<CitationDraft[]>([emptyCitation()]);
const citationErrors = ref<Record<string, string[]>>({});
const citationFailure = ref('');
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);

async function openCite(): Promise<void> {
    citationErrors.value = {};
    citationFailure.value = '';
    citing.value = true;
    if (evidence.value.length === 0) {
        const rows = await api.get<App.Data.EvidenceData[]>(`${base.value}/evidence`);
        evidence.value = rows.filter((row) => row.status === 'registered').map((row) => ({ code: row.code, title: row.title, sha256: row.sha256 }));
    }
    citation.value = [emptyCitation(evidence.value[0]?.code)];
}

async function saveCitation(): Promise<void> {
    citationErrors.value = {};
    citationFailure.value = '';
    const draft = citation.value[0];
    if (draft === undefined) {
        return;
    }
    try {
        await api.post(`${base.value}/observations/${o.value.code}/citations`, { ...draft });
        citing.value = false;
        toast('Citation added.');
        reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            citationErrors.value = Object.fromEntries(Object.entries(error.errors).map(([key, messages]) => [`citations.0.${key}`, messages]));
        } else {
            citationFailure.value = failure(error, 'The Citation was not added.');
        }
    }
}

async function withdraw(item: App.Data.CitationData): Promise<void> {
    try {
        await api.delete(`${base.value}/observations/${o.value.code}/citations/${item.id}?version=${item.version}`);
        toast(`Citation of ${item.evidence} withdrawn.`);
        reload();
    } catch (error) {
        toast(failure(error, 'The Citation was not withdrawn.'), 'bad');
    }
}

/* Clock Skew */
const skewing = ref(false);
const skewForm = reactive({ offset: '0', note: '' });
const skewCitations = ref<CitationDraft[]>([emptyCitation()]);
const skewErrors = ref<Record<string, string[]>>({});
const skewFailure = ref('');

async function openSkew(): Promise<void> {
    skewErrors.value = {};
    skewFailure.value = '';
    Object.assign(skewForm, { offset: String(skew.value?.offset_seconds ?? 0), note: skew.value?.note ?? '' });
    skewing.value = true;
    if (evidence.value.length === 0) {
        const rows = await api.get<App.Data.EvidenceData[]>(`${base.value}/evidence`);
        evidence.value = rows.filter((row) => row.status === 'registered').map((row) => ({ code: row.code, title: row.title, sha256: row.sha256 }));
    }
    skewCitations.value = [emptyCitation(evidence.value[0]?.code)];
}

async function saveSkew(): Promise<void> {
    skewErrors.value = {};
    skewFailure.value = '';
    try {
        await api.put(`${base.value}/hosts/${o.value.code}/clock-skew`, { offset_seconds: Number(skewForm.offset), note: skewForm.note, citations: skewCitations.value });
        skewing.value = false;
        toast('Clock Skew set.');
        await loadLazy();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            skewErrors.value = error.errors;
        } else {
            skewFailure.value = failure(error, 'The Clock Skew was not set.');
        }
    }
}

async function clearSkew(): Promise<void> {
    if (skew.value === null) {
        return;
    }
    try {
        await api.delete(`${base.value}/hosts/${o.value.code}/clock-skew?version=${skew.value.version}`);
        toast('Clock Skew cleared.');
        await loadLazy();
    } catch (error) {
        toast(failure(error, 'The Clock Skew was not cleared.'), 'bad');
    }
}

const signed = (seconds: number): string => `${seconds >= 0 ? '+' : '−'}${Math.abs(seconds)} s`;
const otherEnd = (link: App.Data.RelationshipData): { ref: App.Data.RelationshipRefData; direction: string } =>
    link.source.code === o.value.code ? { ref: link.target, direction: 'outgoing' } : { ref: link.source, direction: 'incoming' };
const historyIcon = (action: string): 'plus' | 'pencil' | 'merge' | 'link' | 'trash' =>
    (({ created: 'plus', updated: 'pencil', deleted: 'trash' }) as Record<string, 'plus' | 'pencil' | 'trash'>)[action] ?? 'link';
const verdictsOpen = computed(() => props.page.verdicts.filter((verdict) => verdict.review_state !== 'rejected'));
</script>

<template>
    <div class="split">
    <div>
        <PageHeader :crumbs="[{ label: 'Observations', href: list }, { label: o.code }]" :code="o.code" :title="o.name">
            <template #meta>
                <Badge tone="plain" :icon="kindIcon[o.kind]">{{ kindLabel[o.kind] }}</Badge>
                <ReviewStateBadge :state="o.review_state" />
                <span class="markings">
                    <MarkingBadge kind="TLP" :value="page.tlp" :inherited-from="page.tlp_inherited ? code : undefined" />
                    <MarkingBadge kind="PAP" :value="page.pap" :inherited-from="page.pap_inherited ? code : undefined" />
                </span>
                <Author :username="o.created_by" />
                <span>Updated <Time :at="o.updated_at" suffix /></span>
            </template>
            <template v-if="canWrite && o.merged_into === null" #actions>
                <Btn icon="pencil" @click="openEdit">Edit</Btn>
                <Btn variant="primary" icon="plus" @click="openRelation">Add Relationship</Btn>
            </template>
        </PageHeader>

        <Alert v-if="o.merged_into" tone="warn" style="margin-bottom: 20px" icon="merge">
            <p><b>Merged.</b> {{ o.code }} was absorbed by <Link class="code" :href="`${list}/${o.merged_into}`">{{ o.merged_into }}</Link> and keeps its code as a tombstone. It cannot be edited.</p>
        </Alert>
        <Alert v-if="closed" tone="info" style="margin-bottom: 20px"><p>{{ code }} is closed. This record is read-only until the Incident is reopened.</p></Alert>
        <Alert v-if="lazyError" tone="warn" role="alert" style="margin-bottom: 20px"><p>{{ lazyError }}</p><template #action><Btn size="sm" @click="loadLazy">Retry</Btn></template></Alert>
        <Alert v-if="proposedLinks.length > 0" style="margin-bottom: 20px" icon="s-proposed">
            <p>
                <b>{{ plural(proposedLinks.length, 'Relationship') }} {{ proposedLinks.length === 1 ? 'is' : 'are' }} Proposed.</b>
                {{ proposedLinks.map((link) => link.code).join(', ') }} {{ proposedLinks.length === 1 ? 'does' : 'do' }} not count toward any Finding until a person accepts {{ proposedLinks.length === 1 ? 'it' : 'them' }}.
            </p>
        </Alert>

        <section class="panel" style="margin-bottom: 20px" aria-labelledby="h-attr">
            <div class="panel-head"><h2 id="h-attr">Attributes</h2></div>
            <div class="panel-body">
                <dl v-if="attributeRows.length > 0" class="dl" style="grid-template-columns: 140px minmax(0, 1fr) 140px minmax(0, 1fr)">
                    <template v-for="row in attributeRows" :key="row.key">
                        <dt>{{ row.label }}</dt>
                        <dd>
                            <Time v-if="row.instant" :at="String(row.value)" suffix />
                            <Link v-else-if="row.key === 'host' || row.key === 'target'" class="code" :href="`${list}/${row.value}`">{{ row.value }}</Link>
                            <span v-else>{{ row.value }}</span>
                        </dd>
                    </template>
                </dl>
                <p v-else class="muted small">No attributes recorded.</p>
            </div>
        </section>

        <nav class="tabs" :aria-label="`Sections of ${o.code}`">
            <a href="#relationships" aria-current="page">Relationships <span class="count">{{ links.length }}</span></a>
            <a href="#events">Events <span class="count">{{ events?.length ?? 0 }}</span></a>
            <a href="#citations">Citations <span class="count">{{ o.citations.length }}</span></a>
            <a href="#history">History <span class="count">{{ historyTotal }}</span></a>
        </nav>

        <section id="relationships" aria-labelledby="h-rel" style="margin-bottom: 28px">
            <div class="section-title" style="margin-top: 0">
                <h2 id="h-rel">Relationships</h2>
                <Btn size="sm" icon="graph" :href="`${incidentPath(code, 'graph')}?root=${o.code}`">Open in graph</Btn>
            </div>
            <DataTable :caption="`Relationships of ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Type</th><th scope="col">Other Observation</th><th scope="col">Review State</th><th scope="col" class="num">Citations</th></tr>
                </template>
                <tr v-if="links.length === 0"><td colspan="5" class="muted">No Relationships yet.</td></tr>
                <tr v-for="link in links" :key="link.code">
                    <td><span class="code">{{ link.code }}</span></td>
                    <td><code>{{ link.type }}</code><span class="sub">{{ otherEnd(link).direction }}</span></td>
                    <td>
                        <Link class="code" :href="`${list}/${otherEnd(link).ref.code}`">{{ otherEnd(link).ref.code }}</Link>
                        <span class="sub">{{ otherEnd(link).ref.name }}<template v-if="link.author_kind === 'agent'">, recorded by {{ link.created_by }}</template></span>
                    </td>
                    <td><ReviewStateBadge :state="link.review_state" /></td>
                    <td class="num">{{ link.citations.length }}</td>
                </tr>
            </DataTable>
        </section>

        <section aria-labelledby="h-vd" style="margin-bottom: 28px">
            <div class="section-title" style="margin-top: 0">
                <h2 id="h-vd">Verdicts</h2>
                <Btn v-if="canWrite && o.merged_into === null" size="sm" icon="plus" :href="`${here}/verdicts/new`">Add Verdict</Btn>
            </div>
            <div v-if="page.verdicts.length === 0" class="panel">
                <EmptyState :title="`No Verdict on this ${kindLabel[o.kind]} yet`" icon="v-unknown">
                    <p>A Verdict is a claim with its own Citations. Add one when Evidence shows whether {{ o.name }} is malicious, suspicious or benign.</p>
                </EmptyState>
            </div>
            <DataTable v-else :caption="`Verdicts on ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Verdict</th><th scope="col">Review State</th><th scope="col">Author</th><th scope="col" class="num">Citations</th><th scope="col" class="num">Recorded (UTC)</th></tr>
                </template>
                <tr v-for="verdict in page.verdicts" :key="verdict.code">
                    <td><span class="code">{{ verdict.code }}</span></td>
                    <td><VerdictBadge :state="verdict.verdict" /><span v-if="verdict.confidence_label" class="sub">Confidence {{ verdict.confidence_label }}</span></td>
                    <td><ReviewStateBadge :state="verdict.review_state" /></td>
                    <td><Author :username="verdict.created_by" /></td>
                    <td class="num">{{ verdict.citations.length }}</td>
                    <td class="num"><Time :at="verdict.created_at" /></td>
                </tr>
            </DataTable>
            <p v-if="verdictsOpen.length > 1" class="hint" style="margin-top: 8px">Several Verdicts stand together. Review resolves them; none replaces another.</p>
        </section>

        <section v-if="isHost" aria-labelledby="h-svc" style="margin-bottom: 28px">
            <div class="section-title" style="margin-top: 0"><h2 id="h-svc">Services and Files on this Host</h2></div>
            <DataTable :caption="`Services and Files on ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th></tr>
                </template>
                <tr v-if="page.children.length === 0"><td colspan="5" class="muted">No Service or File is recorded on this Host.</td></tr>
                <tr v-for="row in page.children" :key="row.observation.code">
                    <td><Link class="code" :href="`${list}/${row.observation.code}`">{{ row.observation.code }}</Link></td>
                    <td>{{ kindLabel[row.observation.kind] }}</td>
                    <td class="wrap">{{ row.observation.name }}</td>
                    <td><VerdictBadge v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
                    <td><ReviewStateBadge :state="row.observation.review_state" /></td>
                </tr>
            </DataTable>
        </section>

        <section v-if="isHost" id="clock-skew" aria-labelledby="h-cs" style="margin-bottom: 28px">
            <div class="section-title" style="margin-top: 0">
                <h2 id="h-cs">Clock Skew</h2>
                <template v-if="canWrite">
                    <Btn size="sm" icon="refresh" @click="openSkew">{{ skew ? 'Replace Clock Skew' : 'Set Clock Skew' }}</Btn>
                    <Btn v-if="skew" size="sm" variant="danger-outline" icon="x" @click="clearSkew">Clear</Btn>
                </template>
            </div>
            <div class="panel">
                <div v-if="skew" class="panel-body">
                    <div class="row row--wrap" style="gap: 12px 16px">
                        <span style="font-size: var(--t-xl); font-weight: 600" class="mono">{{ skew.code }} {{ signed(skew.offset_seconds) }}</span>
                        <ReviewStateBadge :state="skew.review_state" />
                        <Author :username="skew.recorded_by" />
                        <span class="muted small">Corrects times this Host recorded. Linked Events are shifted on read; the recorded time stays as logged.</span>
                    </div>
                    <template v-if="skew.note || skew.evidence.length > 0">
                        <hr class="divider" />
                        <div class="row row--wrap">
                            <template v-if="skew.evidence.length > 0">
                                <span class="small muted">Cited by</span>
                                <Link v-for="item in skew.evidence" :key="item" class="code" :href="pathFor(code, item)">{{ item }}</Link>
                            </template>
                            <span v-if="skew.note" class="small">{{ skew.note }}</span>
                        </div>
                    </template>
                </div>
                <EmptyState v-else title="No Clock Skew on this Host" icon="clock">
                    <p>Event times are shown as the Host recorded them. Set a Clock Skew when Evidence shows its clock was off.</p>
                </EmptyState>
            </div>
        </section>

        <section id="events" aria-labelledby="h-ev" style="margin-bottom: 28px">
            <div class="section-title" style="margin-top: 0">
                <h2 id="h-ev">Events linked</h2>
            </div>
            <DataTable :caption="`Events linked to ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Description</th><th scope="col">Review State</th><th scope="col" class="num">Time, skew applied (UTC)</th></tr>
                </template>
                <tr v-if="events === null"><td colspan="4" class="muted">Loading Events.</td></tr>
                <tr v-else-if="events.length === 0"><td colspan="4" class="muted">No Event is linked to this Observation.</td></tr>
                <tr v-for="event in events ?? []" :key="event.code">
                    <td><Link class="code" :href="pathFor(code, event.code)">{{ event.code }}</Link></td>
                    <td class="wrap">{{ event.description }}</td>
                    <td><ReviewStateBadge :state="event.review_state" /></td>
                    <td class="num"><Time :at="event.time" /></td>
                </tr>
            </DataTable>
        </section>

        <section id="citations" aria-labelledby="h-ci" style="margin-bottom: 28px">
            <div class="section-title" style="margin-top: 0">
                <h2 id="h-ci">Citations</h2>
                <Btn v-if="canWrite && o.merged_into === null" size="sm" icon="plus" @click="openCite">Add Citation</Btn>
            </div>
            <DataTable :caption="`Citations of ${o.code}`">
                <template #head>
                    <tr><th scope="col">Evidence</th><th scope="col">Stance</th><th scope="col">Locator and excerpt</th><th scope="col">Cited by</th><th scope="col"><span class="sr">Actions</span></th></tr>
                </template>
                <tr v-if="o.citations.length === 0"><td colspan="5" class="muted">No Citation yet. A claim without Evidence is not Supported.</td></tr>
                <tr v-for="item in o.citations" :key="item.id">
                    <td>
                        <Link class="code" :href="pathFor(code, item.evidence)">{{ item.evidence }}</Link>
                        <span class="sub nowrap">{{ item.restricted ? 'Restricted Evidence' : item.evidence_title }}</span>
                    </td>
                    <td><StanceBadge :state="item.stance" /></td>
                    <td class="wrap">{{ item.locator }}<span v-if="item.excerpt" class="sub mono">{{ item.excerpt }}</span></td>
                    <td><Author :username="item.cited_by" /><span class="sub"><Time :at="item.cited_at" /></span></td>
                    <td class="num"><Btn v-if="canWrite" size="sm" variant="danger-outline" icon="x" :aria-label="`Withdraw Citation of ${item.evidence}`" @click="withdraw(item)">Withdraw</Btn></td>
                </tr>
            </DataTable>
        </section>

        <section id="history" aria-labelledby="h-hi">
            <div class="section-title" style="margin-top: 0"><h2 id="h-hi">History</h2><span class="muted small">Newest first, from the audit log</span></div>
            <div class="panel">
                <div class="panel-body">
                    <p v-if="history.length === 0" class="muted small">No history loaded.</p>
                    <ul v-else class="feed">
                        <li v-for="entry in history" :key="entry.id">
                            <span class="feed-icon"><Icon :name="historyIcon(entry.action)" /></span>
                            <div class="feed-body">
                                <b>{{ entry.subject }}</b> {{ entry.action }} by <Author :username="entry.author" />
                                <template v-for="change in entry.changes" :key="change.field">
                                    <br /><span class="small muted">{{ change.field }}: "{{ change.before }}" to "{{ change.after }}"</span>
                                </template>
                                <span class="time">{{ formatUtc(entry.occurred_at) }} UTC</span>
                            </div>
                        </li>
                    </ul>
                </div>
                <div v-if="historyNext !== null" class="panel-foot"><Btn size="sm" @click="moreHistory">Show older</Btn></div>
            </div>
        </section>
    </div>

    <aside class="aside" aria-label="Observation details">
        <section class="panel">
            <div class="panel-head"><h2>Details</h2></div>
            <div class="panel-body">
                <dl class="dl">
                    <dt>Kind</dt><dd>{{ kindLabel[o.kind] }}</dd>
                    <dt>Code</dt><dd class="code">{{ o.code }}</dd>
                    <dt>Review State</dt><dd><ReviewStateBadge :state="o.review_state" /></dd>
                    <dt>Author</dt><dd><Author :username="o.created_by" /></dd>
                    <dt>Created</dt><dd class="time">{{ formatUtc(o.created_at) }} UTC</dd>
                    <dt>Version</dt><dd class="mono">{{ o.version }}</dd>
                    <dt>Events</dt><dd>{{ events === null ? 'Loading' : `${events.length} linked` }}</dd>
                </dl>
            </div>
        </section>
        <section class="panel">
            <div class="panel-head"><h2>Markings</h2></div>
            <div class="panel-body">
                <div class="markings">
                    <MarkingBadge kind="TLP" :value="page.tlp" :inherited-from="page.tlp_inherited ? code : undefined" />
                    <MarkingBadge kind="PAP" :value="page.pap" :inherited-from="page.pap_inherited ? code : undefined" />
                </div>
                <p class="hint" style="margin-top: 8px">{{ page.tlp_inherited && page.pap_inherited ? `Inherited from ${code}.` : 'At least one marking is set on this record.' }} Only a Lead can loosen a marking.</p>
            </div>
        </section>
        <section v-if="o.merged_into === null" class="panel">
            <div class="panel-head"><h2>Merge</h2></div>
            <div class="panel-body stack--sm stack">
                <p class="small muted">Two Observations of the same Kind that describe the same thing. Recorded as a <code>duplicate-of</code> Relationship with a Citation, and reversible. People only.</p>
                <Btn v-if="page.can_merge && !closed" icon="merge" :href="`${here}/merge`">Merge with another {{ kindLabel[o.kind] }}</Btn>
                <p v-else class="small muted">{{ closed ? 'Closed Incidents are read-only.' : 'Merging needs an Analyst or Lead who is a person.' }}</p>
                <Link v-if="merges.length > 0" class="small" :href="`${here}/merge#merges`">{{ plural(merges.length, 'earlier Merge') }}</Link>
            </div>
        </section>
    </aside>
    </div>

    <Dialog :open="editing" :title="`Edit ${o.code}`" @close="editing = false">
        <form @submit.prevent="saveEdit">
            <div class="dialog-body">
                <Alert v-if="editFailure" tone="bad" role="alert"><p>{{ editFailure }}</p></Alert>
                <AttributeFields v-model="editValues" :kind="o.kind" :choices="[]" :errors="editErrors" />
                <p class="hint">Earlier values stay in the History. Editing needs version {{ o.version }}.</p>
            </div>
            <div class="dialog-foot"><Btn @click="editing = false">Cancel</Btn><Btn variant="primary" type="submit">Save changes</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="relating" title="Add Relationship" @close="relating = false">
        <form @submit.prevent="saveRelation">
            <div class="dialog-body">
                <Alert v-if="relationFailure" tone="bad" role="alert"><p>{{ relationFailure }}</p></Alert>
                <div class="form-grid">
                    <Field v-slot="{ id }" label="Direction">
                        <select :id="id" v-model="relation.direction" class="select"><option value="out">{{ o.code }} to the other Observation</option><option value="in">The other Observation to {{ o.code }}</option></select>
                    </Field>
                    <Field v-slot="{ id, describedBy, invalid }" label="Type" :error="relationErrors.type?.[0]">
                        <select :id="id" v-model="relation.type" class="select" :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy">
                            <option v-for="type in typeOptions" :key="type.name" :value="type.name">{{ type.name }}</option>
                        </select>
                    </Field>
                    <Field v-slot="{ id, describedBy, invalid }" label="Other Observation" :error="relationErrors.source?.[0] ?? relationErrors.target?.[0]">
                        <select :id="id" v-model="relation.other" class="select" required :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy">
                            <option value="">Choose</option>
                            <option v-for="item in otherOptions" :key="item.code" :value="item.code">{{ item.code }} {{ item.name }}</option>
                        </select>
                    </Field>
                    <Field v-slot="{ id }" label="Description" optional><input :id="id" v-model="relation.description" class="input" /></Field>
                </div>
                <p class="hint">A Relationship is a claim. Cite Evidence for it afterwards; your Review State is {{ page.can_write ? 'set by your role' : 'Proposed' }}.</p>
            </div>
            <div class="dialog-foot"><Btn @click="relating = false">Cancel</Btn><Btn variant="primary" type="submit">Record Relationship</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="citing" title="Add Citation" @close="citing = false">
        <form @submit.prevent="saveCitation">
            <div class="dialog-body">
                <Alert v-if="citationFailure" tone="bad" role="alert"><p>{{ citationFailure }}</p></Alert>
                <Alert v-if="evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence to cite yet.</p></Alert>
                <CitationFields v-model="citation" :evidence="evidence" :errors="citationErrors" prefix="cite" :min="1" />
            </div>
            <div class="dialog-foot"><Btn @click="citing = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="evidence.length === 0">Add Citation</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="skewing" :title="`${skew ? 'Replace' : 'Set'} Clock Skew on ${o.code}`" @close="skewing = false">
        <form @submit.prevent="saveSkew">
            <div class="dialog-body">
                <Alert v-if="skewFailure" tone="bad" role="alert"><p>{{ skewFailure }}</p></Alert>
                <div class="form-grid">
                    <Field v-slot="{ id, describedBy, invalid }" label="Seconds to add" hint="Negative when the Host clock was ahead." :error="skewErrors.offset_seconds?.[0]">
                        <input :id="id" v-model="skewForm.offset" class="input mono" type="number" required :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" />
                    </Field>
                    <Field v-slot="{ id }" label="Note" optional><input :id="id" v-model="skewForm.note" class="input" /></Field>
                </div>
                <CitationFields v-model="skewCitations" :evidence="evidence" :errors="skewErrors" prefix="citations" :min="1" />
            </div>
            <div class="dialog-foot"><Btn @click="skewing = false">Cancel</Btn><Btn variant="primary" type="submit">Save Clock Skew</Btn></div>
        </form>
    </Dialog>
</template>

<style scoped>
.split { display: grid; grid-template-columns: minmax(0, 1fr) var(--aside-w); gap: 24px; align-items: start; }
.split > * { min-width: 0; }
@media (max-width: 1100px) {
    .split { grid-template-columns: minmax(0, 1fr); }
    .split .aside { position: static; }
}
</style>
