<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import ActionsPanel from '@/components/actions/ActionsPanel.vue';
import { panelKinds } from '@/components/actions/actions';
import CategoryLabel from '@/components/categories/CategoryLabel.vue';
import CategoryPicker from '@/components/categories/CategoryPicker.vue';
import RelationshipsPanel from '@/components/claims/RelationshipsPanel.vue';
import SampleOfPanel from '@/components/claims/SampleOfPanel.vue';
import VerdictsPanel from '@/components/claims/VerdictsPanel.vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import AttributeFields, { type Values } from '@/components/observations/AttributeFields.vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
import { changeLines } from '@/components/observations/historyText';
import { attributeText, kindFields, kindIcon, kindLabel, payloadFrom, valuesFrom } from '@/components/observations/kinds';
import { noneYet } from '@/components/observations/sections';
import TagEditor from '@/components/tags/TagEditor.vue';
import MarkdownField from '@/components/text/MarkdownField.vue';
import ClockSkewPanel from '@/components/timeline/ClockSkewPanel.vue';
import { skewFor } from '@/components/timeline/query';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Excerpt from '@/components/ui/Excerpt.vue';
import Field from '@/components/ui/Field.vue';
import Hash from '@/components/ui/Hash.vue';
import Icon from '@/components/ui/Icon.vue';
import RecordView from '@/components/ui/RecordView.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Term from '@/components/ui/Term.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { incidentPath, pathFor } from '@/lib/codes';
import type { ConflictField, ConflictValue, Values as ConflictValues } from '@/lib/conflict';
import { errorMessage, formatUtc, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.ObservationPageData; focus: string | null }>();

const incident = useIncident();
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
const isSoftware = computed(() => o.value.kind === 'software');
const inertiaPage = usePage();
const withProposed = computed(() => new URLSearchParams(inertiaPage.url.split('?')[1] ?? '').get('review') === 'include_proposed');
const isExposure = computed(() => o.value.kind === 'exposure');

const attributeRows = computed(() =>
    kindFields[o.value.kind]
        .map((field) => ({ label: field.label, value: attributeText(o.value.attributes[field.name]), instant: field.type === 'instant', key: field.name }))
        .filter((row) => row.value !== null && row.value !== ''),
);

function reload(): void {
    router.reload({ only: ['page', 'incident'] });
    void loadLazy();
}

/* Lazy panels: Events, Clock Skew, Merges and History come from the API. */
const events = ref<App.Data.GraphEventData[] | null>(null);
const reachLabel = computed(() => (isHost.value ? 'Exposures reaching this Host' : 'Hosts reached'));
const emptyLine = computed(() =>
    noneYet([
        ...(isHost.value ? [{ label: 'Services and Files', rows: props.page.children.length }, { label: 'Software installed', rows: props.page.installs.length }] : []),
        ...(isHost.value || isExposure.value || isSoftware.value ? [{ label: reachLabel.value, rows: props.page.reach.length }] : []),
        ...(isSoftware.value ? [{ label: 'Hosts', rows: props.page.installs.length }, { label: 'Services', rows: props.page.children.length }] : []),
        { label: 'Events linked', rows: events.value?.length ?? null },
    ]),
);
const reachEmpty = computed(() => (isHost.value || isExposure.value || isSoftware.value) && props.page.reach.length === 0);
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
        skew.value = isHost.value ? skewFor(await api.get<App.Data.SkewData[]>(`${base.value}/clock-skews`), o.value.code) : null;
    } catch (error) {
        lazyError.value = errorMessage(error);
    }
}

async function moreHistory(): Promise<void> {
    if (historyNext.value === null) {
        return;
    }
    try {
        const page = await api.get<App.Data.ObservationHistoryData>(`${base.value}/observations/${o.value.code}/history?limit=10&cursor=${historyNext.value}`);
        history.value = [...history.value, ...page.entries];
        historyNext.value = page.next_cursor;
    } catch (error) {
        toast(errorMessage(error), 'bad');
    }
}

onMounted(loadLazy);

/* Edit */
const editing = ref(false);
const editValues = ref<Values>({});
const editErrors = ref<Record<string, string[]>>({});
const editFailure = ref('');
const editBusy = ref(false);
const editCategory = ref<string | null>(null);

const editVersion = ref(0);
const editBase = ref<Values>({});
const editConflict = ref<App.Data.ObservationData | null>(null);
const conflictFields = computed<ConflictField[]>(() =>
    kindFields[o.value.kind].map((f) => ({ key: f.name, label: f.label, kind: f.type === 'textarea' ? 'long' : 'scalar' })),
);
const flat = (values: Values): ConflictValues<string> => values;

function reapplyEdit(merged: ConflictValues<string>, version: number): void {
    const next = editConflict.value;
    const values: Values = {};
    for (const f of kindFields[o.value.kind]) {
        const v: ConflictValue | undefined = merged[f.name];
        values[f.name] = Array.isArray(v) ? [...v] : String(v ?? '');
    }
    editValues.value = values;
    editVersion.value = version;
    editBase.value = next === null ? values : valuesFrom(next.kind, next.attributes);
    editConflict.value = null;
}

function keepCurrent(): void {
    const next = editConflict.value;
    if (next !== null) {
        reapplyEdit(flat(valuesFrom(next.kind, next.attributes)), next.version);
    }
    editing.value = false;
    reload();
}

async function openEdit(): Promise<void> {
    editValues.value = valuesFrom(o.value.kind, o.value.attributes);
    editBase.value = valuesFrom(o.value.kind, o.value.attributes);
    editVersion.value = o.value.version;
    editCategory.value = o.value.category;
    editConflict.value = null;
    editErrors.value = {};
    editFailure.value = '';
    editing.value = true;
    try {
        await loadChoices();
    } catch (error) {
        editFailure.value = errorMessage(error);
    }
}

async function saveEdit(): Promise<void> {
    if (editBusy.value) {
        return;
    }
    editBusy.value = true;
    editErrors.value = {};
    editFailure.value = '';
    try {
        await api.patch(`${base.value}/observations/${o.value.code}`, { version: editVersion.value, ...payloadFrom(o.value.kind, editValues.value), category: editCategory.value });
        editing.value = false;
        toast(`${o.value.code} was updated.`);
        reload();
    } catch (error) {
        if (isStale<App.Data.ObservationData>(error)) {
            editConflict.value = error.body.current;
        } else if (error instanceof ApiError && error.status === 422) {
            editErrors.value = error.errors;
        } else {
            editFailure.value = errorMessage(error);
        }
    } finally {
        editBusy.value = false;
    }
}

/* Relationship */
const relating = ref(false);
const relation = reactive({ type: 'related-to', other: '', direction: 'out' as 'out' | 'in', description: '' });
const relationErrors = ref<Record<string, string[]>>({});
const relationFailure = ref('');
const relationBusy = ref(false);
const types = ref<App.Data.RelationshipTypeData[]>([]);
const choices = ref<App.Data.ObservationData[]>([]);

async function openRelation(): Promise<void> {
    relationErrors.value = {};
    relationFailure.value = '';
    Object.assign(relation, { type: 'related-to', other: '', direction: 'out', description: '' });
    relating.value = true;
    try {
        await loadChoices();
        if (types.value.length === 0) {
            types.value = await api.get<App.Data.RelationshipTypeData[]>(`${base.value}/relationship-types`);
        }
    } catch (error) {
        relationFailure.value = errorMessage(error);
    }
}

async function loadChoices(): Promise<void> {
    if (choices.value.length === 0) {
        choices.value = await api.get<App.Data.ObservationData[]>(`${base.value}/observations`);
    }
}

const typeOptions = computed(() => types.value.filter((type) => type.name !== 'duplicate-of'));
const otherOptions = computed(() => choices.value.filter((item) => item.code !== o.value.code));

async function saveRelation(): Promise<void> {
    if (relationBusy.value) {
        return;
    }
    relationBusy.value = true;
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
            relationFailure.value = errorMessage(error);
        }
    } finally {
        relationBusy.value = false;
    }
}

/* Citations */
const citing = ref(false);
const citation = ref<CitationDraft[]>([emptyCitation()]);
const citationErrors = ref<Record<string, string[]>>({});
const citationFailure = ref('');
const citationBusy = ref(false);
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);

async function openCite(): Promise<void> {
    citationErrors.value = {};
    citationFailure.value = '';
    citing.value = true;
    try {
        if (evidence.value.length === 0) {
            evidence.value = await loadCitableEvidence(code.value);
        }
    } catch (error) {
        citationFailure.value = errorMessage(error);
    }
    citation.value = [emptyCitation(evidence.value[0]?.code)];
}

async function saveCitation(): Promise<void> {
    citationErrors.value = {};
    citationFailure.value = '';
    const draft = citation.value[0];
    if (draft === undefined || citationBusy.value) {
        return;
    }
    citationBusy.value = true;
    try {
        await api.post(`${base.value}/observations/${o.value.code}/citations`, { ...draft });
        citing.value = false;
        toast('Citation added.');
        reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            citationErrors.value = Object.fromEntries(Object.entries(error.errors).map(([key, messages]) => [`citations.0.${key}`, messages]));
        } else {
            citationFailure.value = errorMessage(error);
        }
    } finally {
        citationBusy.value = false;
    }
}

async function withdraw(item: App.Data.CitationData): Promise<void> {
    try {
        await api.delete(`${base.value}/observations/${o.value.code}/citations/${item.id}?version=${item.version}`);
        toast(`Citation of ${item.evidence} withdrawn.`);
        reload();
    } catch (error) {
        toast(errorMessage(error), 'bad');
    }
}

const historyIcons = new Map<string, 'plus' | 'pencil' | 'trash'>([
    ['created', 'plus'],
    ['updated', 'pencil'],
    ['deleted', 'trash'],
]);
const historyIcon = (action: string): 'plus' | 'pencil' | 'trash' | 'link' => historyIcons.get(action) ?? 'link';
</script>

<template>
    <RecordView section="Observations" :list="list" :code="o.code" :title="o.name">
        <template #meta>
            <Badge tone="plain" :icon="kindIcon[o.kind]">{{ kindLabel[o.kind] }}</Badge>
            <StateBadge :table="states.reviewState" :state="o.review_state" />
            <RecordMarkings :tlp="page.tlp" :pap="page.pap" :tlp-inherited="page.tlp_inherited" :pap-inherited="page.pap_inherited" :incident="code" />
            <Author :username="o.created_by" />
            <span>Updated <Time :at="o.updated_at" suffix /></span>
        </template>
        <template v-if="canWrite && o.merged_into === null" #actions>
            <Btn icon="pencil" @click="openEdit">Edit</Btn>
            <Btn variant="primary" icon="plus" @click="openRelation">Add Relationship</Btn>
        </template>

        <LiveBanner />

        <Alert v-if="o.merged_into" tone="warn" icon="merge" class="mb-20">
            <p><b>Merged.</b> {{ o.code }} was absorbed by <Link class="code" :href="`${list}/${o.merged_into}`">{{ o.merged_into }}</Link> and keeps its code as a tombstone. It cannot be edited.</p>
        </Alert>
        <Alert v-if="closed" tone="info" class="mb-20"><p>{{ code }} is closed. This record is read-only until the Incident is reopened.</p></Alert>
        <Alert v-if="lazyError" tone="warn" role="alert" class="mb-20"><p>{{ lazyError }}</p><template #action><Btn size="sm" @click="loadLazy">Retry</Btn></template></Alert>
        <Alert v-if="proposedLinks.length > 0" class="mb-20" icon="s-proposed">
            <p>
                <b>{{ plural(proposedLinks.length, 'Relationship') }} {{ proposedLinks.length === 1 ? 'is' : 'are' }} Proposed.</b>
                {{ proposedLinks.map((link) => link.code).join(', ') }} {{ proposedLinks.length === 1 ? 'does' : 'do' }} not count toward any Finding until a person accepts {{ proposedLinks.length === 1 ? 'it' : 'them' }}.
            </p>
        </Alert>

        <section class="panel mb-20" aria-labelledby="h-tags">
            <div class="panel-head"><h2 id="h-tags">Tags</h2></div>
            <div class="panel-body">
                <TagEditor :incident="code" :url="`${base}/observations/${o.code}/tags`" :tags="o.tags" :can-write="canWrite && o.merged_into === null" />
                <p class="small mt-12"><span class="label">Category</span> <CategoryLabel :category="o.category" :retired="o.category_retired" /></p>
            </div>
        </section>

        <section class="panel mb-20" aria-labelledby="h-attr">
            <div class="panel-head"><h2 id="h-attr">Attributes</h2></div>
            <div class="panel-body">
                <dl v-if="attributeRows.length > 0" class="dl dl--wide">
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
            <a href="#relationships">Relationships <span class="count">{{ links.length }}</span></a>
            <a v-if="events !== null && events.length > 0" href="#events">Events <span class="count">{{ events.length }}</span></a>
            <a href="#citations">Citations <span class="count">{{ o.citations.length }}</span></a>
            <a href="#history">History <span class="count">{{ historyTotal }}</span></a>
        </nav>

        <div id="relationships">
            <RelationshipsPanel :incident="code" :observation="o.code" :outgoing="o.outgoing" :incoming="o.incoming" :can-write="canWrite && o.merged_into === null" :focus="focus">
                <template #actions>
                    <Btn size="sm" icon="graph" :href="`${incidentPath(code, 'graph')}?root=${o.code}`">Open in graph</Btn>
                </template>
            </RelationshipsPanel>
        </div>

        <VerdictsPanel :incident="code" :observation="o.code" :kind="kindLabel[o.kind]" :can-write="canWrite && o.merged_into === null" :focus="focus" />

        <ActionsPanel v-if="panelKinds.includes(o.kind)" :incident="code" :observation="o.code" :kind="kindLabel[o.kind]" :can-write="canWrite && o.merged_into === null" />

        <SampleOfPanel v-if="o.kind === 'file'" :incident="code" :observation="o.code" :can-write="canWrite && o.merged_into === null" :focus="focus" />

        <section v-if="isHost && page.children.length > 0" aria-labelledby="h-svc" class="mb-28">
            <div class="section-title mt-0"><h2 id="h-svc">Services and Files on this Host</h2></div>
            <DataTable :caption="`Services and Files on ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th></tr>
                </template>
                <tr v-for="row in page.children" :key="row.observation.code">
                    <td><Link class="code" :href="`${list}/${row.observation.code}`">{{ row.observation.code }}</Link></td>
                    <td>{{ kindLabel[row.observation.kind] }}</td>
                    <td class="wrap">{{ row.observation.name }}</td>
                    <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
                    <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
                </tr>
            </DataTable>
        </section>

        <section v-if="isHost && page.installs.length > 0" aria-labelledby="h-sw" class="mb-28">
            <div class="section-title mt-0"><h2 id="h-sw">Software installed</h2></div>
            <DataTable :caption="`Software installed on ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th></tr>
                </template>
                <tr v-for="row in page.installs" :key="row.observation.code">
                    <td><Link class="code" :href="`${list}/${row.observation.code}`">{{ row.observation.code }}</Link></td>
                    <td>{{ kindLabel[row.observation.kind] }}</td>
                    <td class="wrap">{{ row.observation.name }}</td>
                    <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
                    <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
                </tr>
            </DataTable>
        </section>

        <section v-if="(isHost || isExposure || isSoftware) && page.reach.length > 0" aria-labelledby="h-reach" class="mb-28">
            <div class="section-title mt-0"><h2 id="h-reach">{{ reachLabel }}</h2></div>
            <p class="muted">
                Derived from {{ withProposed ? 'accepted and proposed' : 'accepted' }} installed-on Relationships and Services naming the Software. Not a claim.
                <Link :href="withProposed ? `${list}/${o.code}` : `${list}/${o.code}?review=include_proposed`">{{ withProposed ? 'Accepted only' : 'Include proposed' }}</Link>
            </p>
            <DataTable :caption="isHost ? `Exposures reaching ${o.code}` : `Hosts reached through ${o.code}`">
                <template #head>
                    <tr><th scope="col">Exposure</th><th scope="col">Software</th><th scope="col">Host</th><th scope="col">Via</th></tr>
                </template>
                <tr v-for="r in page.reach" :key="`${r.exposure}-${r.host}-${r.via}`">
                    <td><Link class="code" :href="`${list}/${r.exposure}`">{{ r.exposure }}</Link> <span class="wrap">{{ r.exposure_name }}</span></td>
                    <td><Link class="code" :href="`${list}/${r.software}`">{{ r.software }}</Link></td>
                    <td><Link class="code" :href="`${list}/${r.host}`">{{ r.host }}</Link> <span class="wrap">{{ r.host_name }}</span></td>
                    <td><span class="code">via {{ r.software }} / {{ r.via }}</span></td>
                </tr>
            </DataTable>
        </section>

        <section v-if="isSoftware && page.installs.length > 0" aria-labelledby="h-hosts" class="mb-28">
            <div class="section-title mt-0"><h2 id="h-hosts">Hosts</h2></div>
            <DataTable :caption="`Hosts running ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th></tr>
                </template>
                <tr v-for="row in page.installs" :key="row.observation.code">
                    <td><Link class="code" :href="`${list}/${row.observation.code}`">{{ row.observation.code }}</Link></td>
                    <td>{{ kindLabel[row.observation.kind] }}</td>
                    <td class="wrap">{{ row.observation.name }}</td>
                    <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
                    <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
                </tr>
            </DataTable>
        </section>

        <section v-if="isSoftware && page.children.length > 0" aria-labelledby="h-svcs" class="mb-28">
            <div class="section-title mt-0"><h2 id="h-svcs">Services</h2></div>
            <DataTable :caption="`Services naming ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Kind</th><th scope="col">Name</th><th scope="col">Verdict</th><th scope="col">Review State</th></tr>
                </template>
                <tr v-for="row in page.children" :key="row.observation.code">
                    <td><Link class="code" :href="`${list}/${row.observation.code}`">{{ row.observation.code }}</Link></td>
                    <td>{{ kindLabel[row.observation.kind] }}</td>
                    <td class="wrap">{{ row.observation.name }}</td>
                    <td><StateBadge :table="states.verdict" v-if="row.verdict" :state="row.verdict" /><span v-else class="muted">None</span></td>
                    <td><StateBadge :table="states.reviewState" :state="row.observation.review_state" /></td>
                </tr>
            </DataTable>
        </section>

        <section v-if="isHost" id="clock-skew" class="mb-28">
            <ClockSkewPanel :incident="code" :host="o.code" :skew="skew" :can-write="canWrite" :linked-events="events?.length ?? 0" @changed="loadLazy" />
        </section>

        <section v-if="events === null || events.length > 0" id="events" aria-labelledby="h-ev" class="mb-28">
            <div class="section-title mt-0">
                <h2 id="h-ev">Events linked</h2>
            </div>
            <DataTable :caption="`Events linked to ${o.code}`">
                <template #head>
                    <tr><th scope="col">Code</th><th scope="col">Title</th><th scope="col">Review State</th><th scope="col" class="num">Time, skew applied (UTC)</th></tr>
                </template>
                <tr v-if="events === null"><td colspan="4" class="muted">Loading Events.</td></tr>
                <tr v-for="event in events ?? []" :key="event.code">
                    <td><Link class="code" :href="pathFor(code, event.code)">{{ event.code }}</Link></td>
                    <td class="wrap">{{ event.title }}</td>
                    <td><StateBadge :table="states.reviewState" :state="event.review_state" /></td>
                    <td class="num"><Time :at="event.time" /></td>
                </tr>
            </DataTable>
        </section>

        <p v-if="emptyLine" class="muted small mb-28" data-test="none-yet">
            {{ emptyLine }}
            <Link v-if="reachEmpty && !withProposed" :href="`${list}/${o.code}?review=include_proposed`">Include proposed in {{ reachLabel }}</Link>
        </p>

        <section id="citations" aria-labelledby="h-ci" class="mb-28">
            <div class="section-title mt-0">
                <h2 id="h-ci">Citations</h2>
                <Btn v-if="canWrite && o.merged_into === null" size="sm" icon="plus" @click="openCite">Add Citation</Btn>
            </div>
            <DataTable :caption="`Citations of ${o.code}`">
                <template #head>
                    <tr><th scope="col">Evidence</th><th scope="col">Stance</th><th scope="col">Locator and excerpt</th><th scope="col" class="num">SHA-256</th><th scope="col">Cited by</th><th scope="col"><span class="sr">Actions</span></th></tr>
                </template>
                <tr v-if="o.citations.length === 0"><td colspan="6" class="muted">No Citation yet. A claim without Evidence is not Supported.</td></tr>
                <tr v-for="item in o.citations" :key="item.id">
                    <td>
                        <Link class="code" :href="pathFor(code, item.evidence)">{{ item.evidence }}</Link>
                        <span class="sub">{{ item.restricted ? 'Restricted Evidence' : item.evidence_title }}</span>
                    </td>
                    <td><StateBadge :table="states.stance" :state="item.stance" /></td>
                    <td class="wrap">{{ item.locator }}<Excerpt v-if="item.excerpt" :text="item.excerpt" /></td>
                    <td class="num"><Hash :value="item.sha256" copy /></td>
                    <td><Author :username="item.cited_by" /><span class="sub"><Time :at="item.cited_at" /></span></td>
                    <td class="num"><Btn v-if="canWrite" size="sm" variant="danger-outline" icon="x" :aria-label="`Withdraw Citation of ${item.evidence}`" @click="withdraw(item)">Withdraw</Btn></td>
                </tr>
            </DataTable>
        </section>

        <section id="history" aria-labelledby="h-hi">
            <div class="section-title mt-0"><h2 id="h-hi">History</h2><span class="muted small">Newest first, from the audit log</span></div>
            <div class="panel">
                <div class="panel-body">
                    <p v-if="history.length === 0" class="muted small">No history loaded.</p>
                    <ul v-else class="feed">
                        <li v-for="entry in history" :key="entry.id">
                            <span class="feed-icon"><Icon :name="historyIcon(entry.action)" /></span>
                            <div class="feed-body">
                                <b>{{ entry.subject }}</b> {{ entry.action }} by <Author :username="entry.author" />
                                <template v-for="line in changeLines(entry.action, entry.changes)" :key="line">
                                    <br /><span class="small muted">{{ line }}</span>
                                </template>
                                <span class="time">{{ formatUtc(entry.occurred_at) }} UTC</span>
                            </div>
                        </li>
                    </ul>
                </div>
                <div v-if="historyNext !== null" class="panel-foot"><Btn size="sm" @click="moreHistory">Show older</Btn></div>
            </div>
        </section>

        <template #aside>
            <section class="panel">
                <div class="panel-head"><h2>Details</h2></div>
                <div class="panel-body">
                    <dl class="dl">
                        <dt>Kind</dt><dd>{{ kindLabel[o.kind] }}</dd>
                        <dt>Code</dt><dd class="code">{{ o.code }}</dd>
                        <dt><Term term="Review State" /></dt><dd><StateBadge :table="states.reviewState" :state="o.review_state" /></dd>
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
                    <RecordMarkings :tlp="page.tlp" :pap="page.pap" :tlp-inherited="page.tlp_inherited" :pap-inherited="page.pap_inherited" :incident="code" />
                    <p class="hint mt-8">{{ page.tlp_inherited && page.pap_inherited ? `Inherited from ${code}.` : 'At least one marking is set on this record.' }} Only a Lead can loosen a marking.</p>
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
        </template>
    </RecordView>

    <ConflictDialog
        v-if="editConflict"
        open
        noun="Observation"
        :code="o.code"
        :fields="conflictFields"
        :base="flat(editBase)"
        :mine="flat(editValues)"
        :current="flat(valuesFrom(editConflict.kind, editConflict.attributes))"
        :base-version="editVersion"
        :current-version="editConflict.version"
        @reapply="reapplyEdit"
        @keep="keepCurrent"
        @close="editConflict = null"
    />
    <Dialog :open="editing && editConflict === null" :title="`Edit ${o.code}`" @close="editing = false">
        <form novalidate @submit.prevent="saveEdit">
            <div class="dialog-body">
                <Alert v-if="editFailure" tone="bad" role="alert"><p>{{ editFailure }}</p></Alert>
                <AttributeFields v-model="editValues" :kind="o.kind" :choices="choices" :errors="editErrors" />
                <CategoryPicker v-model="editCategory" subject="observation" :kind="o.kind" :error="editErrors.category?.[0]" />
                <p class="hint">Earlier values stay in the History. Editing needs version {{ o.version }}.</p>
            </div>
            <div class="dialog-foot"><Btn @click="editing = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="editBusy">Save changes</Btn></div>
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
                    <MarkdownField v-model="relation.description" label="Description" optional :rows="3" />
                </div>
                <p class="hint">A Relationship is a claim. Cite Evidence for it afterwards; your Review State is {{ page.can_write ? 'set by your role' : 'Proposed' }}.</p>
            </div>
            <div class="dialog-foot"><Btn @click="relating = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="relationBusy">Record Relationship</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="citing" title="Add Citation" @close="citing = false">
        <form @submit.prevent="saveCitation">
            <div class="dialog-body">
                <Alert v-if="citationFailure" tone="bad" role="alert"><p>{{ citationFailure }}</p></Alert>
                <Alert v-if="evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence to cite yet.</p></Alert>
                <CitationFields v-model="citation" :evidence="evidence" :errors="citationErrors" prefix="cite" :min="1" />
            </div>
            <div class="dialog-foot"><Btn @click="citing = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="evidence.length === 0 || citationBusy">Add Citation</Btn></div>
        </form>
    </Dialog>
</template>
