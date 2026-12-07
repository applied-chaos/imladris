<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import CategoryLabel from '@/components/categories/CategoryLabel.vue';
import CategoryPicker from '@/components/categories/CategoryPicker.vue';
import SoftwarePicker from '@/components/claims/SoftwarePicker.vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import ObservationPicker from '@/components/observations/ObservationPicker.vue';
import RecordBulkBar from '@/components/records/RecordBulkBar.vue';
import SelectionNote from '@/components/records/SelectionNote.vue';
import TagChips from '@/components/tags/TagChips.vue';
import Markdown from '@/components/text/Markdown.vue';
import MarkdownField from '@/components/text/MarkdownField.vue';
import EventPanel from '@/components/timeline/EventPanel.vue';
import FilterPopover from '@/components/timeline/FilterPopover.vue';
import NarrativeView from '@/components/timeline/NarrativeView.vue';
import {
    type AuthorOption,
    actorSides,
    addressesByHost,
    authorOptions,
    authorSummary,
    bases,
    basisLabel,
    categoryText,
    clock,
    codeSummary,
    countOf,
    emptyFilter,
    type Filter,
    filterQuery,
    fromInputTime,
    kindLabel,
    kinds,
    nameSummary,
    normaliseFilter,
    parseTags,
    presetRange,
    queryString,
    type RangePreset,
    rangeErrors,
    rangeLabel,
    recordableKinds,
    reviewStateFrom,
    reviewStates,
    roleCodes,
    skewText,
    toInputTime,
    withRoleCodes,
} from '@/components/timeline/query';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfidenceInput from '@/components/ui/ConfidenceInput.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import Menu from '@/components/ui/Menu.vue';
import MoreFields from '@/components/ui/MoreFields.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { emptySelection, pageSelected, type Selection, toggleOne, togglePage } from '@/lib/bulk';
import type { ConflictField } from '@/lib/conflict';
import { useDismiss } from '@/lib/dismiss';
import { errorMessage, formatUtc, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import { ignored, usePageKeys } from '@/lib/shortcuts';
import * as states from '@/lib/states';
import { stripeClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.TimelinePageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const base = computed(() => `/incidents/${code.value}/timeline`);
const apiBase = computed(() => `/api/incidents/${code.value}`);
const filter = computed(() => props.page.filter);
const columns = computed(() => props.page.timeline.columns);
const columnKeys = computed(() => columns.value.map((c) => c.key));
const events = computed(() => props.page.timeline.events);
const selection = ref<Selection>(emptySelection);
const closed = computed(() => incident.value.status === 'closed');
const canBulk = computed(() => props.page.can_write && !closed.value);
const selectable = computed(() => events.value.filter((e) => !isStatus(e)).map((e) => e.code));

const openCode = computed(() => props.page.event?.code ?? null);

const views = ['timeline', 'table'] as const;
type View = (typeof views)[number];
const [defaultView, tableView] = views;
/** What the Table opens with when switched to; the narrative view ignores columns. */
const LEAN_COLUMNS: readonly string[] = ['time', 'event', 'title', 'actor_side', 'target', 'citations', 'review_state'];
const viewLabels: Record<View, string> = { table: 'Table', timeline: 'Timeline' };
const viewOptions = views.map((value) => ({ value, label: viewLabels[value] }));
const parseView = (raw: string | null): View => views.find((v) => v === raw) ?? defaultView;
const inertia = usePage();
const view = computed<View>(() => parseView(new URLSearchParams(inertia.url.split('?')[1] ?? '').get('view')));

function go(next: Filter, nextColumns: readonly string[] = columnKeys.value, event: string | null = openCode.value, nextView: View = view.value): void {
    const query: Record<string, string | string[]> = filterQuery(next, nextView === tableView ? nextColumns : []);
    if (event !== null) {
        query.event = event;
    }
    if (nextView !== defaultView) {
        query.view = nextView;
    }
    router.get(base.value, query, { preserveScroll: true, preserveState: true, replace: true, only: ['page'] });
}
const viewModel = computed({
    get: () => view.value,
    set: (next: string) => {
        const target = parseView(next);
        const switching = target === tableView && view.value !== tableView;
        go(filter.value, switching ? leanColumns() : columnKeys.value, openCode.value, target);
    },
});

const leanColumns = (): string[] => {
    const available = props.page.timeline.available_columns.map((c) => c.key);
    return LEAN_COLUMNS.filter((k) => available.includes(k));
};
onMounted(() => {
    if (view.value === tableView && !/[?&]columns(\[|%5B)/.test(inertia.url)) {
        go(filter.value, leanColumns());
    }
});

function openEvent(code: string): void {
    go(filter.value, columnKeys.value, code);
}
function onRowClick(event: MouseEvent, code: string): void {
    if (!(event.target instanceof Element) || event.target.closest('a, button, input, select, textarea') === null) {
        openEvent(code);
    }
}
async function closeEvent(): Promise<void> {
    const code = openCode.value;
    go(filter.value, columnKeys.value, null);
    await nextTick();
    document.querySelector<HTMLElement>(`[data-event="${code}"]`)?.focus();
}
function step(by: 1 | -1): void {
    const at = events.value.findIndex((e) => e.code === openCode.value);
    const next = events.value[at + by];
    if (at >= 0 && next !== undefined) {
        openEvent(next.code);
        void nextTick().then(() => document.querySelector<HTMLElement>(`[data-event="${next.code}"]`)?.scrollIntoView({ block: 'nearest' }));
    }
}
function onNavKey(event: KeyboardEvent): void {
    if (ignored(event) || openCode.value === null) {
        return;
    }
    const key = event.key.toLowerCase();
    if (key === 'j' || key === 'k') {
        event.preventDefault();
        step(key === 'j' ? 1 : -1);
    } else if (event.key === 'Escape') {
        void closeEvent();
    }
}
usePageKeys({
    shortcuts: () => [
        { keys: ['Enter'], label: 'Open the focused Event' },
        { keys: ['j', 'k'], label: 'Next or previous Event, while one is open' },
        { keys: ['Esc'], label: 'Close the open Event' },
    ],
    focusFilter: () => {
        const input = document.querySelector<HTMLInputElement>('.tl-bar input[type="search"]');
        input?.focus();
        return input !== null;
    },
});
function reloadPage(): void {
    router.reload({ only: ['page'] });
}
function patch(change: Partial<Filter>): void {
    go({ ...filter.value, ...change });
}

const uncitedHref = computed(() => `${base.value}${queryString({ ...filterQuery({ ...filter.value, citations: 'without' }, view.value === tableView ? columnKeys.value : []), ...(view.value !== defaultView ? { view: view.value } : {}) })}`);
const eventCount = computed(() => props.page.timeline.matched === props.page.timeline.total
    ? plural(props.page.timeline.total, 'Event')
    : `${props.page.timeline.matched} of ${plural(props.page.timeline.total, 'Event')}`);
const exportHref = computed(() => `${base.value}/export${queryString(filterQuery(filter.value, columnKeys.value))}`);

// Search box: apply once typing pauses, or at once on Enter.
const search = ref(filter.value.text);
watch(() => filter.value.text, (text) => { search.value = text; });
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, (text) => {
    clearTimeout(timer);
    if (text !== filter.value.text) {
        timer = setTimeout(() => patch({ text }), 350);
    }
});
function searchNow(): void {
    clearTimeout(timer);
    if (search.value !== filter.value.text) {
        patch({ text: search.value });
    }
}

// Chip drafts, reset when a chip opens.
const draft = reactive({ threatActor: [] as string[], userAccounts: [] as string[], observations: [] as string[], author: '', hosts: [] as string[], hostIps: true, kind: [] as App.Timeline.EventKind[], attack: '', review: [] as App.Records.ReviewState[], from: '', to: '', citations: 'all' as App.Timeline.CitationFilter, tags: '', category: null as string | null, highlighted: false, actors: [] as App.Timeline.ActorSide[], bases: [] as App.Timeline.EventBasis[], sources: [] as string[], targets: [] as string[] });
function openDraft(): void {
    Object.assign(draft, {
        threatActor: filter.value.threat_actor === '' ? [] : [filter.value.threat_actor],
        userAccounts: [...filter.value.user_account],
        observations: [...filter.value.observation],
        author: filter.value.author,
        hosts: [...filter.value.host],
        hostIps: filter.value.include_host_ips,
        kind: [...filter.value.kind],
        attack: filter.value.attack_pattern,
        review: [...filter.value.review_state],
        from: toInputTime(filter.value.time_from),
        to: toInputTime(filter.value.time_to),
        citations: filter.value.citations,
        tags: filter.value.tag.join(', '),
        category: filter.value.category === '' ? null : filter.value.category,
        highlighted: filter.value.highlighted,
        actors: [...filter.value.actor_side],
        bases: [...filter.value.basis],
        sources: roleCodes(filter.value.filter, 'source'),
        targets: roleCodes(filter.value.filter, 'target'),
    });
}
const rangePresets: { value: RangePreset; label: string }[] = [
    { value: 'last_24_hours', label: 'Last 24 hours' },
    { value: 'last_7_days', label: 'Last 7 days' },
    { value: 'whole_incident', label: 'Whole Incident' },
    { value: 'event_day', label: 'Same day as selected Event' },
];
const openEventTime = computed(() => props.page.event?.time ?? null);
const rangeError = computed(() => rangeErrors(draft.from, draft.to));
const rangeValid = computed(() => rangeError.value.from === null && rangeError.value.to === null);
function applyPreset(preset: RangePreset): void {
    const range = presetRange(preset, new Date(), openEventTime.value);
    if (range !== null) {
        draft.from = range.from;
        draft.to = range.to;
    }
}
const citationLabels: Record<App.Timeline.CitationFilter, string> = { all: 'All', cites: 'Cited', without: 'Uncited' };

// Names for chip summaries: the Incident's Observations, members and Agents, read once.
const observationNames = ref<ReadonlyMap<string, string>>(new Map());
const hostAddresses = ref<ReadonlyMap<string, string>>(new Map());
const authors = ref<AuthorOption[]>([]);
onMounted(async () => {
    const [observations, members, tokens, relationships] = await Promise.allSettled([
        api.get<App.Data.ObservationData[]>(`${apiBase.value}/observations`),
        api.get<App.Data.MemberData[]>(`${apiBase.value}/members`),
        api.get<App.Data.AgentTokenData[]>(`${apiBase.value}/agent-tokens`),
        api.get<App.Data.RelationshipData[]>(`${apiBase.value}/relationships`),
    ]);
    if (relationships.status === 'fulfilled') {
        hostAddresses.value = addressesByHost(relationships.value);
    }
    if (observations.status === 'fulfilled') {
        observationNames.value = new Map(observations.value.map((o) => [o.code, o.name]));
    }
    authors.value = authorOptions(
        members.status === 'fulfilled' ? members.value : [],
        [...(tokens.status === 'fulfilled' ? tokens.value.map((t) => t.agent) : []), ...events.value.filter((e) => e.author_kind === 'agent').map((e) => e.author)],
    );
});
const summaries = computed(() => ({
    threatActor: codeSummary(filter.value.threat_actor === '' ? [] : [filter.value.threat_actor], observationNames.value),
    userAccount: codeSummary(filter.value.user_account, observationNames.value),
    observation: codeSummary(filter.value.observation, observationNames.value),
    author: authorSummary(filter.value.author, authors.value),
    host: nameSummary(filter.value.host, observationNames.value),
    kind: filter.value.kind.length > 0 ? filter.value.kind.map(kindLabel).join(', ') : null,
    attack: filter.value.attack_pattern === '' ? null : filter.value.attack_pattern,
    review: filter.value.review_state.length > 0 ? filter.value.review_state.map((s) => states.reviewState[s].label).join(', ') : null,
    range: filter.value.time_from === null && filter.value.time_to === null ? null : rangeLabel(filter.value),
    citations: filter.value.citations === 'all' ? null : citationLabels[filter.value.citations],
    tag: filter.value.tag.length > 0 ? filter.value.tag.join(', ') : null,
    category: filter.value.category === '' ? null : categoryText(filter.value.category),
    highlighted: filter.value.highlighted ? 'Yes' : null,
    actor: filter.value.actor_side.length > 0 ? filter.value.actor_side.map((a) => states.actorSide[a].label).join(', ') : null,
    basis: filter.value.basis.length > 0 ? filter.value.basis.map(basisLabel).join(', ') : null,
    source: nameSummary(roleCodes(filter.value.filter, 'source'), observationNames.value),
    target: nameSummary(roleCodes(filter.value.filter, 'target'), observationNames.value),
    facts: filter.value.facts ? 'Yes' : null,
}));
type FilterKey = 'host' | 'kind' | 'attack' | 'review' | 'citations' | 'threatActor' | 'userAccount' | 'observation' | 'author' | 'tag' | 'highlighted' | 'basis';
/** Behind More filters; Actor, Source, Target, Category, When and Facts only are always on the bar. */
const filterKeys: { key: FilterKey; label: string }[] = [
    { key: 'host', label: 'Host' },
    { key: 'kind', label: 'Kind' },
    { key: 'attack', label: 'ATT&CK id' },
    { key: 'review', label: 'Review State' },
    { key: 'citations', label: 'Citations' },
    { key: 'threatActor', label: 'Threat Actor' },
    { key: 'userAccount', label: 'User Account' },
    { key: 'observation', label: 'Observation' },
    { key: 'author', label: 'Author' },
    { key: 'basis', label: 'Basis' },
    { key: 'tag', label: 'Tag' },
    { key: 'highlighted', label: 'Highlighted only' },
];
const addingFilter = ref<FilterKey | null>(null);
// chipClosed also fires after Apply/Clear; only a bare dismiss should remove the empty chip
let committed = false;
const show = (key: FilterKey): boolean => summaries.value[key] !== null || addingFilter.value === key;
const addItems = computed(() => filterKeys.filter(({ key }) => !show(key)).map(({ key, label }) => ({ label, onSelect: () => { addingFilter.value = key; } })));
function commit(change: Partial<Filter>): void {
    committed = true;
    patch(change);
}
function chipClosed(): void {
    if (!committed) {
        addingFilter.value = null;
    }
    committed = false;
}
watch(filter, () => { addingFilter.value = null; });

const anyFilter = computed(() => Object.values(summaries.value).some((s) => s !== null) || filter.value.text !== '');
const counts = computed(() => props.page.timeline.counts);
function toggleKind(kind: App.Timeline.EventKind): void {
    draft.kind = draft.kind.includes(kind) ? draft.kind.filter((k) => k !== kind) : [...draft.kind, kind];
}
function addHost(code: string): void {
    draft.hosts = draft.hosts.includes(code) ? draft.hosts : [...draft.hosts, code];
}
function toggleReview(state: App.Records.ReviewState): void {
    draft.review = draft.review.includes(state) ? draft.review.filter((s) => s !== state) : [...draft.review, state];
}
function toggleIn<T>(list: readonly T[], value: T): T[] {
    return list.includes(value) ? list.filter((v) => v !== value) : [...list, value];
}
function commitRole(field: 'source' | 'target', codes: readonly string[]): void {
    commit({ filter: withRoleCodes(filter.value.filter, field, codes) });
}
function clearAll(): void {
    search.value = '';
    go(emptyFilter());
}

// Columns dialog
const eventTable = ref<{ resetAll: () => void; customised: boolean } | null>(null);
const columnsOpen = ref(false);
const pickedColumns = ref<string[]>([]);
function openColumns(): void {
    pickedColumns.value = [...columnKeys.value];
    columnsOpen.value = true;
}
function toggleColumn(key: string): void {
    pickedColumns.value = pickedColumns.value.includes(key) ? pickedColumns.value.filter((k) => k !== key) : [...pickedColumns.value, key];
}
function applyColumns(): void {
    const ordered = props.page.timeline.available_columns.map((c) => c.key).filter((key) => key === 'time' || pickedColumns.value.includes(key));
    columnsOpen.value = false;
    go(filter.value, ordered);
}

// Saved filters
const savedOpen = ref(false);
const saveOpen = ref(false);
const saveName = ref('');
const saveError = ref<string | undefined>(undefined);
const saving = ref(false);
const savedRoot = ref<HTMLElement | null>(null);
const savedTrigger = ref<HTMLButtonElement | null>(null);
useDismiss(savedRoot, savedOpen, () => savedTrigger.value);
function openSaved(): void {
    savedOpen.value = !savedOpen.value;
}
function applySaved(saved: App.Data.SavedFilterData): void {
    savedOpen.value = false;
    if (saved.filters === null) return;
    go(normaliseFilter(saved.filters), saved.columns);
}
async function saveFilter(): Promise<void> {
    saveError.value = undefined;
    saving.value = true;
    try {
        await api.post(`${apiBase.value}/timeline/filters`, { name: saveName.value, filters: filter.value, columns: columnKeys.value });
        toast(`Saved filter ${saveName.value}.`);
        saveOpen.value = false;
        saveName.value = '';
        router.reload({ only: ['page'] });
    } catch (error) {
        saveError.value = error instanceof ApiError ? (error.firstError('name') ?? error.message) : errorMessage(error);
    } finally {
        saving.value = false;
    }
}
type SavedKey = 'name' | 'columns' | 'filters';
const savedFields: ConflictField<SavedKey>[] = [
    { key: 'name', label: 'Name' },
    { key: 'columns', label: 'Columns' },
    { key: 'filters', label: 'Filter', kind: 'long' },
];
const savedValues = (name: string, columns: readonly string[], filters: Filter | null) => ({ name, columns, filters: filters === null ? '' : JSON.stringify(filterQuery(filters)) });
const savedConflict = ref<{ base: App.Data.SavedFilterData; current: App.Data.SavedFilterData } | null>(null);

async function replaceSaved(saved: App.Data.SavedFilterData, version = saved.version): Promise<void> {
    try {
        await api.put(`${apiBase.value}/timeline/filters/${saved.id}`, { name: saved.name, version, filters: filter.value, columns: columnKeys.value });
        toast(`Updated ${saved.name}.`);
    } catch (error) {
        if (isStale<App.Data.SavedFilterData>(error)) {
            savedConflict.value = { base: saved, current: error.body.current };
            return;
        }
        toast(errorMessage(error), 'bad');
    }
    router.reload({ only: ['page'] });
}
function reapplySaved(version: number): void {
    const conflict = savedConflict.value;
    savedConflict.value = null;
    if (conflict !== null) {
        void replaceSaved(conflict.current, version);
    }
}
function keepCurrentSaved(): void {
    savedConflict.value = null;
    router.reload({ only: ['page'] });
}
async function removeSaved(saved: App.Data.SavedFilterData): Promise<void> {
    try {
        await api.delete(`${apiBase.value}/timeline/filters/${saved.id}?version=${saved.version}`);
        toast(`Deleted ${saved.name}.`);
    } catch (error) {
        toast(isStale<App.Data.SavedFilterData>(error) ? `${saved.name} changed since you opened this page. Reloaded.` : errorMessage(error), 'bad');
    }
    router.reload({ only: ['page'] });
}

// Add Event
const addOpen = ref(false);
const addErrors = ref<Record<string, string[]>>({});
const adding = ref(false);
const blankAdd = () => ({ title: '', description: '', time: '', end: '', kind: 'other' as App.Timeline.EventKind, precision: 'second' as App.Timeline.Precision, observations: [] as string[], software: [] as string[], category: null as string | null, actor: '' as App.Timeline.ActorSide | '', basis: '' as App.Timeline.EventBasis | '', confidence: null as number | null, sources: [] as string[], targets: [] as string[] });
const add = reactive(blankAdd());
const precisions: readonly App.Timeline.Precision[] = ['second', 'minute', 'hour', 'day'];

interface EventBody {
    title: string;
    description: string;
    time: string;
    kind: App.Timeline.EventKind;
    precision: App.Timeline.Precision;
    end_time?: string | null;
    observations?: string[];
    software?: string[];
    category?: string;
    actor_side?: App.Timeline.ActorSide;
    basis?: App.Timeline.EventBasis;
    confidence?: number;
    sources?: string[];
    targets?: string[];
}
function roleError(errors: Record<string, string[]>, key: string): string | undefined {
    return errors[key]?.[0] ?? Object.entries(errors).find(([k]) => k.startsWith(`${key}.`))?.[1][0];
}
async function addEvent(): Promise<void> {
    addErrors.value = {};
    adding.value = true;
    const body: EventBody = { title: add.title, description: add.description, time: fromInputTime(add.time) ?? '', kind: add.kind, precision: add.precision };
    if (add.end !== '') {
        body.end_time = fromInputTime(add.end);
    }
    if (add.observations.length > 0) {
        body.observations = add.observations;
    }
    if (add.software.length > 0) {
        body.software = add.software;
    }
    if (add.category !== null) {
        body.category = add.category;
    }
    if (add.actor !== '') {
        body.actor_side = add.actor;
    }
    if (add.basis !== '') {
        body.basis = add.basis;
    }
    if (add.confidence !== null) {
        body.confidence = add.confidence;
    }
    if (add.sources.length > 0) {
        body.sources = add.sources;
    }
    if (add.targets.length > 0) {
        body.targets = add.targets;
    }
    try {
        const created = await api.post<App.Data.EventData>(`${apiBase.value}/events`, body);
        toast(`${created.code} recorded.`);
        addOpen.value = false;
        Object.assign(add, blankAdd());
        router.reload({ only: ['page'] });
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            addErrors.value = error.errors;
        } else {
            toast(errorMessage(error), 'bad');
        }
    } finally {
        adding.value = false;
    }
}

const linkColumns: readonly string[] = ['host', 'user_account', 'threat_actor', 'attack_pattern'];
// Dropped under 1100px so Citations and Markings stay on screen; Columns still lists them.
const narrowHidden: readonly string[] = ['precision', 'host'];
function linksOf(e: App.Data.EventData, key: string): { text: string; title?: string }[] {
    switch (key) {
        case 'host':
            return e.hosts.map((h) => ({ text: h.name, title: h.code }));
        case 'user_account':
            return e.user_accounts.map((u) => ({ text: u.name, title: u.code }));
        case 'threat_actor':
            return e.threat_actors.map((text) => ({ text }));
        case 'attack_pattern':
            return e.attack_patterns.map((text) => ({ text }));
        default:
            return [];
    }
}

function isStatus(e: App.Data.EventData): boolean {
    return e.kind === 'incident_status';
}
function timeSub(e: App.Data.EventData): string | null {
    return e.skew === null ? null : `recorded ${clock(e.recorded_time)}, skew ${skewText(e.skew.label)}`;
}
function endText(e: App.Data.EventData): string {
    if (e.end_time === null) {
        return '';
    }
    const end = formatUtc(e.end_time);
    return end.slice(0, 10) === formatUtc(e.time).slice(0, 10) ? end.slice(11) : end;
}
function note(e: App.Data.EventData): string | null {
    if (isStatus(e)) {
        return 'Status Event, written by the Lead, cannot be edited or cited';
    }
    if (e.review_state === 'proposed' && e.author_kind === 'agent') {
        return `Proposed by ${e.author}, not counted in Support`;
    }
    return null;
}
</script>

<template>
    <PageHeader title="Timeline">
        <template #actions>
            <Segmented v-model="viewModel" label="View" :options="viewOptions" />
            <Btn icon="export" :href="exportHref">Export</Btn>
            <Btn v-if="page.can_write" variant="primary" icon="plus" @click="addOpen = true">Add Event</Btn>
        </template>
    </PageHeader>

    <LiveBanner :show="() => router.reload({ only: ['page'] })" />

    <div class="tl-bar-wrap">
    <form class="toolbar tl-bar" aria-label="Filter the Timeline" @submit.prevent="searchNow">
        <label class="input-icon search"><Icon name="search" /><input v-model="search" class="input" type="search" placeholder="Search Events" aria-label="Search Events" /></label>
        <FilterPopover label="Actor" empty="Any" :summary="summaries.actor" @open="openDraft" @apply="commit({ actor_side: actorSides.filter((a) => draft.actors.includes(a)) })" @clear="commit({ actor_side: [] })">
            <fieldset class="stack stack--sm plain">
                <legend class="label">Actor side</legend>
                <label v-for="a in actorSides" :key="a" class="row"><input type="checkbox" :checked="draft.actors.includes(a)" @change="draft.actors = toggleIn(draft.actors, a)" /><span class="actor-bar" :class="`actor--${a}`" aria-hidden="true"></span>{{ states.actorSide[a].label }}<span class="count">{{ countOf(counts.actor_side, a) }}</span></label>
            </fieldset>
        </FilterPopover>
        <FilterPopover label="Source" empty="Any" :summary="summaries.source" @open="openDraft" @apply="commitRole('source', draft.sources)" @clear="commitRole('source', [])">
            <Field label="Source is any of" hint="Where the action came from" v-slot="{ id, describedBy }"><ObservationPicker v-model="draft.sources" :incident="code" :id="id" :described-by="describedBy" /></Field>
        </FilterPopover>
        <FilterPopover label="Target" empty="Any" :summary="summaries.target" @open="openDraft" @apply="commitRole('target', draft.targets)" @clear="commitRole('target', [])">
            <Field label="Target is any of" hint="What the action was done to" v-slot="{ id, describedBy }"><ObservationPicker v-model="draft.targets" :incident="code" :id="id" :described-by="describedBy" /></Field>
        </FilterPopover>
        <FilterPopover label="Category" empty="Any" :summary="summaries.category" @open="openDraft" @apply="commit({ category: draft.category ?? '' })" @clear="commit({ category: '' })">
            <CategoryPicker v-model="draft.category" subject="event" :kind="null" />
        </FilterPopover>
        <FilterPopover label="When" empty="Any" :summary="summaries.range" :valid="rangeValid" @open="openDraft" @apply="commit({ time_from: fromInputTime(draft.from), time_to: fromInputTime(draft.to) })" @clear="commit({ time_from: null, time_to: null })">
            <div class="row">
                <Btn v-for="p in rangePresets" :key="p.value" size="sm" type="button" :disabled="p.value === 'event_day' && openEventTime === null" @click="applyPreset(p.value)">{{ p.label }}</Btn>
            </div>
            <Field label="From (UTC)" :error="rangeError.from ?? undefined" hint="For example 2026-12-04 09:00" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="draft.from" class="input input--time mono" placeholder="2026-12-04 09:00" :aria-invalid="invalid" :aria-describedby="describedBy" /></Field>
            <Field label="To (UTC)" :error="rangeError.to ?? undefined" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="draft.to" class="input input--time mono" placeholder="2026-12-04 17:00" :aria-invalid="invalid" :aria-describedby="describedBy" /></Field>
        </FilterPopover>
        <label class="facts" title="Measured and accepted Events only"><input type="checkbox" :checked="filter.facts" @change="patch({ facts: ($event.target as HTMLInputElement).checked })" />Facts only</label>
        <FilterPopover v-if="show('host')" label="Host" :summary="summaries.host" :start-open="addingFilter === 'host'" @closed="chipClosed" @open="openDraft" @apply="commit({ host: draft.hosts, include_host_ips: draft.hostIps })" @clear="commit({ host: [], include_host_ips: true })">
            <Field label="Hosts" hint="Search by name, code or an assigned IP Address" v-slot="{ id, describedBy }"><ObservationPicker v-model="draft.hosts" :incident="code" :id="id" :described-by="describedBy" :kinds="['host']" :aliases="hostAddresses" /></Field>
            <label class="row"><input v-model="draft.hostIps" type="checkbox" />Include Events on this Host's IP Addresses</label>
            <ul v-if="counts.host.length > 0" class="stack stack--sm plain" aria-label="Hosts by Events">
                <li v-for="h in counts.host" :key="h.value"><button type="button" class="linklike" @click="addHost(h.value)">{{ h.label }}</button><span class="count">{{ h.count }}</span></li>
            </ul>
        </FilterPopover>
        <FilterPopover v-if="show('kind')" label="Kind" :summary="summaries.kind" :start-open="addingFilter === 'kind'" @closed="chipClosed" @open="openDraft" @apply="commit({ kind: draft.kind })" @clear="commit({ kind: [] })">
            <fieldset class="stack stack--sm plain">
                <legend class="label">Kind</legend>
                <label v-for="k in kinds" :key="k.value" class="row"><input type="checkbox" :checked="draft.kind.includes(k.value)" @change="toggleKind(k.value)" />{{ k.label }}<span class="count">{{ countOf(counts.kind, k.value) }}</span></label>
            </fieldset>
        </FilterPopover>
        <FilterPopover v-if="show('attack')" label="ATT&CK id" :summary="summaries.attack" :start-open="addingFilter === 'attack'" @closed="chipClosed" @open="openDraft" @apply="commit({ attack_pattern: draft.attack.trim() })" @clear="commit({ attack_pattern: '' })">
            <Field label="ATT&CK id contains" hint="For example T1021" v-slot="{ id }"><input :id="id" v-model="draft.attack" class="input" /></Field>
        </FilterPopover>
        <FilterPopover v-if="show('review')" label="Review State" :summary="summaries.review" :start-open="addingFilter === 'review'" @closed="chipClosed" @open="openDraft" @apply="commit({ review_state: reviewStateFrom(draft.review) })" @clear="commit({ review_state: [] })">
            <fieldset class="stack stack--sm plain">
                <legend class="label">Review State</legend>
                <label v-for="state in reviewStates" :key="state" class="row"><input type="checkbox" :checked="draft.review.includes(state)" @change="toggleReview(state)" />{{ states.reviewState[state].label }}<span class="count">{{ countOf(counts.review_state, state) }}</span></label>
            </fieldset>
        </FilterPopover>
        <FilterPopover v-if="show('tag')" label="Tag" :summary="summaries.tag" :start-open="addingFilter === 'tag'" @closed="chipClosed" @open="openDraft" @apply="commit({ tag: parseTags(draft.tags) })" @clear="commit({ tag: [] })">
            <Field label="Tag names" hint="Any of these, for example phishing, c2" v-slot="{ id }"><input :id="id" v-model="draft.tags" class="input" /></Field>
        </FilterPopover>
        <FilterPopover v-if="show('highlighted')" label="Highlighted only" :summary="summaries.highlighted" :start-open="addingFilter === 'highlighted'" @closed="chipClosed" @open="openDraft" @apply="commit({ highlighted: draft.highlighted })" @clear="commit({ highlighted: false })">
            <label class="row"><input v-model="draft.highlighted" type="checkbox" />Only Events with a coloured Tag</label>
        </FilterPopover>
        <FilterPopover v-if="show('citations')" label="Citations" :summary="summaries.citations" :start-open="addingFilter === 'citations'" @closed="chipClosed" @open="openDraft" @apply="commit({ citations: draft.citations })" @clear="commit({ citations: 'all' })">
            <Field label="Citations" v-slot="{ id }">
                <select :id="id" v-model="draft.citations" class="select"><option value="all">All Events</option><option value="cites">Cited ({{ countOf(counts.citations, 'cites') }})</option><option value="without">Uncited ({{ countOf(counts.citations, 'without') }})</option></select>
            </Field>
        </FilterPopover>
        <FilterPopover v-if="show('threatActor')" label="Threat Actor" :summary="summaries.threatActor" :start-open="addingFilter === 'threatActor'" @closed="chipClosed" @open="openDraft" @apply="commit({ threat_actor: draft.threatActor[0] ?? '' })" @clear="commit({ threat_actor: '' })">
            <Field label="Threat Actor" v-slot="{ id, describedBy }"><ObservationPicker v-model="draft.threatActor" :incident="code" :id="id" :described-by="describedBy" :kinds="['threat_actor']" :max="1" /></Field>
            <ul v-if="counts.threat_actor.length > 0" class="stack stack--sm plain" aria-label="Threat Actors by Events">
                <li v-for="t in counts.threat_actor" :key="t.value"><button type="button" class="linklike" @click="draft.threatActor = [t.value]">{{ t.label }}</button><span class="count">{{ t.count }}</span></li>
            </ul>
        </FilterPopover>
        <FilterPopover v-if="show('userAccount')" label="User Account" :summary="summaries.userAccount" :start-open="addingFilter === 'userAccount'" @closed="chipClosed" @open="openDraft" @apply="commit({ user_account: draft.userAccounts })" @clear="commit({ user_account: [] })">
            <Field label="User Accounts" v-slot="{ id, describedBy }"><ObservationPicker v-model="draft.userAccounts" :incident="code" :id="id" :described-by="describedBy" :kinds="['user_account']" /></Field>
        </FilterPopover>
        <FilterPopover v-if="show('observation')" label="Observation" :summary="summaries.observation" :start-open="addingFilter === 'observation'" @closed="chipClosed" @open="openDraft" @apply="commit({ observation: draft.observations })" @clear="commit({ observation: [] })">
            <Field label="Linked to any of" v-slot="{ id, describedBy }"><ObservationPicker v-model="draft.observations" :incident="code" :id="id" :described-by="describedBy" /></Field>
        </FilterPopover>
        <FilterPopover v-if="show('author')" label="Author" :summary="summaries.author" :start-open="addingFilter === 'author'" @closed="chipClosed" @open="openDraft" @apply="commit({ author: draft.author })" @clear="commit({ author: '' })">
            <Field label="Author" v-slot="{ id }">
                <select :id="id" v-model="draft.author" class="select"><option value="">Anyone</option><option v-for="a in authors" :key="a.value" :value="a.value">{{ a.label }}</option></select>
            </Field>
        </FilterPopover>
        <Menu v-if="addItems.length > 0" label="More filters" trigger-class="btn btn--ghost" :items="addItems"><template #trigger><Icon name="filter" />More filters</template></Menu>
        <Btn v-if="anyFilter" variant="ghost" @click="clearAll">Clear all</Btn>
        <div ref="savedRoot" class="saved">
            <button ref="savedTrigger" class="btn btn--ghost" type="button" aria-haspopup="menu" aria-label="Saved filters" title="Saved filters" :aria-expanded="savedOpen" @click="openSaved">Saved <Icon name="chevron-down" size="sm" /></button>
            <div v-if="savedOpen" class="menu saved-menu" role="menu" aria-label="Saved filters">
                <p v-if="page.saved_filters.length === 0" class="small muted saved-empty">No saved filters yet.</p>
                <div v-for="saved in page.saved_filters" :key="saved.id" class="saved-row">
                    <button type="button" role="menuitem" class="grow" @click="applySaved(saved)"><span class="grow">{{ saved.name }}<span class="sub small muted">{{ saved.saved_by }}, {{ saved.columns.length }} columns</span></span></button>
                    <template v-if="page.can_write">
                        <Btn variant="ghost" size="sm" icon="refresh" icon-only :aria-label="`Replace ${saved.name} with the current filter and columns`" @click="replaceSaved(saved)" />
                        <Btn variant="ghost" size="sm" icon="trash" icon-only :aria-label="`Delete ${saved.name}`" @click="removeSaved(saved)" />
                    </template>
                </div>
                <template v-if="page.can_write"><hr /><button type="button" role="menuitem" @click="saveOpen = true; savedOpen = false"><Icon name="plus" />Save current filter</button></template>
            </div>
        </div>
    </form>
    </div>

    <div class="tl-summary">
        <p role="status">{{ eventCount }}. UTC, corrected for clock skew.<template v-if="filter.citations !== 'without' && page.timeline.uncited > 0"> <a :href="uncitedHref" @click.prevent="patch({ citations: 'without' })">{{ page.timeline.uncited }} uncited</a></template></p>
        <span class="grow"></span>
        <Btn v-if="view === tableView" size="sm" icon="columns" @click="openColumns">Columns <span class="count">{{ columns.length + 1 }}</span></Btn>
    </div>

    <div class="tl-split" role="group" aria-label="Events and details" :class="{ 'has-panel': page.event }" @keydown="onNavKey">
    <div class="tl-main">
    <RecordBulkBar v-if="canBulk" :incident="code" category-subject="event" v-model:selection="selection" />
    <SelectionNote v-if="canBulk" v-model:selection="selection" :codes="selectable" />

    <NarrativeView v-if="events.length > 0 && view !== tableView" :label="`Timeline of ${code}`" :events="events" :open-code="openCode" :default-tlp="incident.default_tlp" :actor-counts="counts.actor_side" @open="openEvent" />
    <DataTable v-else-if="events.length > 0" ref="eventTable" :caption="`Timeline of ${code}, skew applied`">
        <template #head>
            <tr>
                <th v-if="canBulk" scope="col" class="check"><input type="checkbox" aria-label="Select all shown" :checked="pageSelected(selection, selectable)" @change="selection = togglePage(selection, selectable)" /></th>
                <template v-for="col in columns" :key="col.key">
                    <th v-if="col.key === 'time'" scope="col">Time (UTC, skew applied)</th>
                    <th v-else scope="col" :class="{ num: col.key === 'citations' || col.key === 'confidence', 'hide-narrow': narrowHidden.includes(col.key) }">{{ col.label }}</th>
                </template>
                <th scope="col">Markings</th>
            </tr>
        </template>
        <tr v-for="e in events" :key="e.code" :data-event="e.code" tabindex="0" class="event-row" :class="[{ 'is-status': isStatus(e), 'is-open': openCode === e.code }, stripeClass(e.highlight)]" :aria-current="openCode === e.code ? 'true' : undefined" @click="onRowClick($event, e.code)" @keydown.enter.self.prevent="openEvent(e.code)">
            <td v-if="canBulk" class="check"><input type="checkbox" :aria-label="`Select ${e.code}`" :checked="selection.codes.has(e.code)" :disabled="isStatus(e)" @change="selection = toggleOne(selection, e.code)" /></td>
            <template v-for="col in columns" :key="col.key">
                <td v-if="col.key === 'time'" class="nowrap"><Time :at="e.time" /><template v-if="e.end_time"> to <span class="time">{{ endText(e) }}</span></template><span v-if="timeSub(e)" class="sub muted">{{ timeSub(e) }}</span></td>
                <td v-else-if="col.key === 'precision'" class="hide-narrow">{{ e.precision }}</td>
                <td v-else-if="col.key === 'event'"><span class="code">{{ e.code }}</span><span class="sub">{{ kindLabel(e.kind) }}</span></td>
                <td v-else-if="col.key === 'title'" class="wrap"><b>{{ e.title }}</b><span v-if="note(e)" class="sub">{{ note(e) }}</span></td>
                <td v-else-if="col.key === 'description'" class="wrap"><Markdown :html="e.description_html" clamp /></td>
                <td v-else-if="linkColumns.includes(col.key)" class="nowrap" :class="{ 'hide-narrow': narrowHidden.includes(col.key) }">
                    <template v-if="linksOf(e, col.key).length > 0"><span v-for="link in linksOf(e, col.key)" :key="link.text" class="code" :title="link.title">{{ link.text }} </span></template>
                    <span v-else class="muted">none</span>
                </td>
                <td v-else-if="col.key === 'tags'"><TagChips :tags="e.tags" /></td>
                <td v-else-if="col.key === 'category'"><CategoryLabel v-if="e.category !== null" :category="e.category" :retired="e.category_retired" /></td>
                <td v-else-if="col.key === 'author'"><Author :username="e.author" /></td>
                <td v-else-if="col.key === 'recorded_at'" class="nowrap"><Time :at="e.recorded_at" /></td>
                <td v-else-if="col.key === 'citations'" class="num">
                    <span v-if="isStatus(e)" class="muted small">Outside Support</span>
                    <Badge v-else-if="e.uncited" tone="warn" icon="alert">Uncited</Badge>
                    <span v-else class="small">{{ e.citation_count }}</span>
                </td>
                <td v-else-if="col.key === 'review_state'"><StateBadge :table="states.reviewState" :state="e.review_state" /></td>
                <td v-else-if="col.key === 'actor_side'"><StateBadge v-if="!isStatus(e)" :table="states.actorSide" :state="e.actor_side ?? 'unknown'" /></td>
                <td v-else-if="col.key === 'basis'">{{ e.basis === null ? '' : basisLabel(e.basis) }}</td>
                <td v-else-if="col.key === 'confidence'" class="num mono">{{ e.confidence ?? '' }}</td>
                <td v-else-if="col.key === 'source' || col.key === 'target'" class="nowrap"><span v-for="o in col.key === 'source' ? e.sources : e.targets" :key="o.code" class="code" :title="`${o.code} ${o.name}`">{{ o.name }} </span></td>
                <td v-else></td>
            </template>
            <td><MarkingGroup :tlp="e.tlp" :inherited-from="e.tlp_inherited ? code : undefined" /></td>
        </tr>
        <template #foot>
            <span class="small muted">Showing {{ events.length }} of {{ plural(page.timeline.matched, 'matched Event') }}</span><span class="grow"></span><span class="small muted">Status Events sit outside Support and are never counted as uncited</span>
        </template>
    </DataTable>
    <EmptyState v-else :title="anyFilter ? 'No Events match this filter' : 'No Events yet'" icon="timeline">
        {{ anyFilter ? 'Remove a filter to see more of the Timeline.' : 'Events appear here as they are recorded or imported.' }}
    </EmptyState>

    </div>
    <EventPanel v-if="page.event" :key="page.event.code" :incident="code" :event="page.event" :can-write="page.can_write" :closed="closed" :may-loosen="incident.your_role === 'lead'" @close="closeEvent" @changed="reloadPage" />
    </div>

    <Dialog :open="columnsOpen" title="Columns" @close="columnsOpen = false">
        <form @submit.prevent="applyColumns">
            <div class="dialog-body stack stack--sm">
                <p class="small muted">Time is always shown first. Markings are always shown last.</p>
                <label v-for="c in page.timeline.available_columns" :key="c.key" class="row"><input type="checkbox" :checked="c.key === 'time' || pickedColumns.includes(c.key)" :disabled="c.key === 'time'" @change="toggleColumn(c.key)" />{{ c.label }}</label>
            </div>
            <div class="dialog-foot"><Btn v-if="eventTable?.customised" variant="ghost" class="foot-start" @click="eventTable?.resetAll()">Reset column widths</Btn><Btn @click="columnsOpen = false">Cancel</Btn><Btn variant="primary" type="submit">Apply</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="saveOpen" title="Save filter" @close="saveOpen = false">
        <form @submit.prevent="saveFilter">
            <div class="dialog-body stack">
                <Field label="Name" hint="Shared with every member of the Incident; names are unique ignoring case." :error="saveError" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="saveName" class="input" :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" :aria-invalid="invalid" required maxlength="100" /></Field>
                <p class="small muted">Saves the current filter and the {{ columns.length }} shown columns.</p>
            </div>
            <div class="dialog-foot"><Btn @click="saveOpen = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="saving">Save filter</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="addOpen" title="Add Event" @close="addOpen = false">
        <form @submit.prevent="addEvent">
            <div class="dialog-body stack">
                <Field label="Title" hint="One line, as it reads in the Timeline" :error="addErrors.title?.[0]" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="add.title" class="input" :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" :aria-invalid="invalid" required maxlength="200" /></Field>
                <MarkdownField v-model="add.description" label="Description" optional :error="addErrors.description?.[0]" :maxlength="20000" />
                <div class="grid-3 two-col">
                    <Field label="Time (UTC)" hint="As the source clock recorded it" :error="addErrors.time?.[0]" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="add.time" class="input input--time mono" placeholder="2026-12-04T23:03:00Z" :aria-describedby="describedBy" :aria-invalid="invalid" required /></Field>
                    <Field label="End time (UTC)" optional :error="addErrors.end_time?.[0]" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="add.end" class="input input--time mono" placeholder="2026-12-04T23:09:00Z" :aria-describedby="describedBy" :aria-invalid="invalid" /></Field>
                    <Field label="Kind" v-slot="{ id }"><select :id="id" v-model="add.kind" class="select"><option v-for="k in recordableKinds" :key="k.value" :value="k.value">{{ k.label }}</option></select></Field>
                    <Field label="Precision" v-slot="{ id }"><select :id="id" v-model="add.precision" class="select"><option v-for="p in precisions" :key="p" :value="p">{{ p }}</option></select></Field>
                </div>
                <CategoryPicker v-model="add.category" subject="event" :kind="null" :error="addErrors.category?.[0]" />
                <div class="grid-3">
                    <Field label="Actor" optional :error="addErrors.actor_side?.[0]" v-slot="{ id, describedBy, invalid }"><select :id="id" v-model="add.actor" class="select" :aria-describedby="describedBy" :aria-invalid="invalid"><option value="">Not set</option><option v-for="a in actorSides" :key="a" :value="a">{{ states.actorSide[a].label }}</option></select></Field>
                    <Field label="Basis" optional hint="How we know" :error="addErrors.basis?.[0]" v-slot="{ id, describedBy, invalid }"><select :id="id" v-model="add.basis" class="select" :aria-describedby="describedBy" :aria-invalid="invalid"><option value="">Not set</option><option v-for="b in bases" :key="b" :value="b">{{ basisLabel(b) }}</option></select></Field>
                    <Field label="Confidence" optional hint="0 to 100" :error="addErrors.confidence?.[0]" v-slot="{ id, describedBy, invalid }"><ConfidenceInput :id="id" v-model="add.confidence" :described-by="describedBy" :invalid="invalid" /></Field>
                </div>
                <Field label="Source" optional hint="Where the action came from" :error="roleError(addErrors, 'sources')" v-slot="{ id, describedBy, invalid }"><ObservationPicker v-model="add.sources" :incident="code" :id="id" :described-by="describedBy" :invalid="invalid" /></Field>
                <Field label="Target" optional hint="What the action was done to" :error="roleError(addErrors, 'targets')" v-slot="{ id, describedBy, invalid }"><ObservationPicker v-model="add.targets" :incident="code" :id="id" :described-by="describedBy" :invalid="invalid" /></Field>
                <Field label="Also involved" optional hint="Accounts, files and anything else this Event is about" :error="roleError(addErrors, 'observations')" v-slot="{ id, describedBy, invalid }"><ObservationPicker v-model="add.observations" :incident="code" :id="id" :described-by="describedBy" :invalid="invalid" /></Field>
                <MoreFields :count="1" :open="addErrors.software !== undefined || Object.keys(addErrors).some((key) => key.startsWith('software.'))">
                    <Field label="Malware and Tools" hint="Software this Event shows in use" :error="addErrors.software?.[0] ?? Object.entries(addErrors).find(([key]) => key.startsWith('software.'))?.[1][0]" class="full" v-slot="{ id, describedBy, invalid }"><SoftwarePicker v-model="add.software" :id="id" :described-by="describedBy" :invalid="invalid" /></Field>
                </MoreFields>
            </div>
            <div class="dialog-foot"><Btn @click="addOpen = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="adding">Add Event</Btn></div>
        </form>
    </Dialog>
    <ConflictDialog
        v-if="savedConflict"
        open
        noun="saved filter"
        :code="savedConflict.base.name"
        :fields="savedFields"
        :base="savedValues(savedConflict.base.name, savedConflict.base.columns, savedConflict.base.filters)"
        :mine="savedValues(savedConflict.base.name, columnKeys, filter)"
        :current="savedValues(savedConflict.current.name, savedConflict.current.columns, savedConflict.current.filters)"
        :base-version="savedConflict.base.version"
        :current-version="savedConflict.current.version"
        :current-by="savedConflict.current.saved_by"
        :current-at="savedConflict.current.saved_at"
        @reapply="(_, version) => reapplySaved(version)"
        @keep="keepCurrentSaved"
        @close="keepCurrentSaved"
    />
</template>

<style scoped>
.tl-split { display: block; min-width: 0; }
.tl-split.has-panel { display: grid; grid-template-columns: minmax(0, 1fr) var(--aside-w); gap: 24px; align-items: start; }
.tl-main { min-width: 0; }
@media (min-width: 1101px) {
    .tl-split :deep(.tl-panel) { position: sticky; top: calc(var(--top-h) + 24px); }
}
@media (max-width: 1100px) {
    .tl-split.has-panel { display: block; }
}
.tl-summary { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin: 0 0 12px; }
.tl-summary p { margin: 0; font-size: var(--t-sm); color: var(--text-2); }
.tl-summary a { color: var(--warn-text); text-decoration: underline; text-underline-offset: 2px; font-size: var(--t-xs); }
.saved { position: relative; }
.tl-bar-wrap { container-type: inline-size; }
.tl-bar { flex-wrap: wrap; }
.tl-bar .search { flex: 1 1 200px; min-width: 200px; }
.tl-bar :deep(.filter-chip) { gap: 6px; padding: 0 8px 0 10px; }
.tl-bar .saved { flex: none; margin-left: auto; }
.saved > .btn { white-space: nowrap; }
.tl-bar :deep(.btn--ghost) { padding: 0 10px; }
/* Below the width the one-row bar needs, search takes its own row and the filters follow. */
@container (max-width: 1125px) {
    .tl-bar .search { flex-basis: 100%; max-width: none; }
}
.foot-start { margin-right: auto; }
.facts { display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 4px; font-size: var(--t-sm); color: var(--text-2); cursor: pointer; }
.actor-bar { height: 14px; }
.two-col { grid-template-columns: 1fr 1fr; }
.event-row { cursor: pointer; }
.event-row.is-open { background: var(--accent-soft); }
.saved-menu { right: 0; top: calc(100% + 4px); width: 300px; }
.saved-row { display: flex; align-items: center; gap: 4px; }
.saved-row .sub { display: block; }
.saved-empty { padding: 8px 10px; }
.count { margin-left: auto; color: var(--text-muted); font-variant-numeric: tabular-nums; }
.linklike { padding: 0; border: 0; background: none; color: inherit; font: inherit; text-decoration: underline; cursor: pointer; }
</style>
