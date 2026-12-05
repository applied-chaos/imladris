<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { anchor, bounds, force as forceLayout, type LayoutName, layered, NODE_H, NODE_W, type Placed } from '@/components/observations/graphLayout';
import { kindIcon, kindLabel, kinds } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { errorMessage, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ observations: App.Data.ObservationChoiceData[]; root: string }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const list = computed(() => incidentPath(code.value, 'observations'));

const root = ref(props.observations.some((item) => item.code === props.root) ? props.root : (props.observations[0]?.code ?? ''));
// Depth 3 is the most the API draws; a small Incident shows nearly everything without the user asking.
const depth = ref(props.observations.length < 25 ? 3 : 2);
const includeProposed = ref(true);
const showVerdicts = ref(true);
const layoutName = ref<LayoutName>('layered');
const hiddenKinds = ref<Set<string>>(new Set());
const types = ref<Set<string>>(new Set());
const expanded = ref<Set<string>>(new Set());
const selected = ref('');
const scale = ref(1);
const graph = ref<App.Data.GraphData | null>(null);
const failure = ref('');
const loading = ref(false);
const view = ref<HTMLElement | null>(null);
const svg = ref<SVGSVGElement | null>(null);
const rootQuery = ref('');

const verdictRank = { malicious: 3, suspicious: 2, benign: 1, unknown: 0 } as const;

/** Only the newest request may set the graph; a slow earlier one is dropped. */
let ticket = 0;

async function load(): Promise<void> {
    if (root.value === '') {
        return;
    }
    const mine = ++ticket;
    loading.value = true;
    failure.value = '';
    const query = new URLSearchParams({ root: root.value, depth: String(depth.value), review_state: includeProposed.value ? 'include_proposed' : 'accepted' });
    for (const type of types.value) {
        query.append('type[]', type);
    }
    for (const node of expanded.value) {
        query.append('expand[]', node);
    }
    try {
        const fetched = await api.get<App.Data.GraphData>(`/api/incidents/${code.value}/graph?${query.toString()}`);
        if (mine !== ticket) {
            return;
        }
        graph.value = fetched;
        if (!graph.value.nodes.some((node) => node.code === selected.value)) {
            selected.value = root.value;
        }
        await nextTick();
        fit();
    } catch (error) {
        if (mine === ticket) {
            failure.value = errorMessage(error);
        }
    } finally {
        if (mine === ticket) {
            loading.value = false;
        }
    }
}

// Sync, so clearing `expanded` lands in the same flush as the root change and the graph loads once.
watch(
    root,
    () => {
        expanded.value = new Set();
        selected.value = root.value;
        router.get(`${incidentPath(code.value, 'graph')}`, { root: root.value }, { preserveState: true, replace: true, only: [] });
    },
    { flush: 'sync' },
);
watch([root, depth, includeProposed, types, expanded], () => void load(), { deep: true });
onMounted(load);

const visibleNodes = computed(() => graph.value?.nodes.filter((node) => !hiddenKinds.value.has(node.kind)) ?? []);
const visibleCodes = computed(() => new Set(visibleNodes.value.map((node) => node.code)));
const visibleEdges = computed(() => graph.value?.edges.filter((edge) => visibleCodes.value.has(edge.source) && visibleCodes.value.has(edge.target)) ?? []);
const placed = computed<Placed[]>(() =>
    layoutName.value === 'layered' ? layered(visibleNodes.value) : forceLayout(visibleNodes.value, visibleEdges.value),
);
const at = computed(() => new Map(placed.value.map((point) => [point.code, point])));
const box = computed(() => bounds(placed.value));
const proposedEdges = computed(() => visibleEdges.value.filter((edge) => edge.review_state === 'proposed').length);
const present = computed(() => kinds.filter((kind) => graph.value?.nodes.some((node) => node.kind === kind)));

interface DrawnEdge {
    edge: App.Data.GraphEdgeData;
    d: string;
    lx: number;
    ly: number;
    width: number;
    tag: boolean;
}

const drawn = computed<DrawnEdge[]>(() => {
    const groups = new Map<string, App.Data.GraphEdgeData[]>();
    for (const edge of visibleEdges.value) {
        const key = [edge.source, edge.target].sort().join('|');
        groups.set(key, [...(groups.get(key) ?? []), edge]);
    }
    const out: DrawnEdge[] = [];
    for (const group of groups.values()) {
        group.forEach((edge, index) => {
            const a = at.value.get(edge.source);
            const b = at.value.get(edge.target);
            if (a === undefined || b === undefined) {
                return;
            }
            const offset = (index - (group.length - 1) / 2) * 30;
            const length = Math.max(1, Math.hypot(b.x - a.x, b.y - a.y));
            const nx = (-(b.y - a.y) / length) * offset;
            const ny = ((b.x - a.x) / length) * offset;
            const start = anchor({ ...a, x: a.x + nx, y: a.y + ny }, { ...b, x: b.x + nx, y: b.y + ny });
            const end = anchor({ ...b, x: b.x + nx, y: b.y + ny }, { ...a, x: a.x + nx, y: a.y + ny });
            const width = edge.type.length * 6.6 + 18;
            out.push({ edge, d: `M${start.x} ${start.y} L${end.x} ${end.y}`, lx: (start.x + end.x) / 2, ly: (start.y + end.y) / 2, width, tag: edge.review_state === 'proposed' });
        });
    }
    return out;
});

function worst(node: App.Data.GraphNodeData): App.Observations.VerdictValue | null {
    const live = node.verdicts.filter((item) => item.review_state !== 'rejected');
    let best: App.Observations.VerdictValue | null = null;
    for (const item of live) {
        if (best === null || verdictRank[item.verdict] > verdictRank[best]) {
            best = item.verdict;
        }
    }
    return best;
}

const current = computed(() => graph.value?.nodes.find((node) => node.code === selected.value) ?? null);
const touching = computed(() => (current.value === null ? [] : visibleEdges.value.filter((edge) => edge.source === selected.value || edge.target === selected.value)));
const nameOf = (node: string): string => graph.value?.nodes.find((item) => item.code === node)?.name ?? '';
const nodeLabel = (node: App.Data.GraphNodeData): string => {
    const verdict = showVerdicts.value ? worst(node) : null;
    return `${node.code} ${node.name}${verdict ? `, verdict ${verdict}` : ''}${node.review_state === 'proposed' ? ', Proposed' : ''}${node.code === selected.value ? ', selected' : ''}`;
};
const truncate = (text: string, max = 17): string => (text.length > max ? `${text.slice(0, max - 1)}…` : text);
const positionLabel = (index: number): string => `${index + 1} of ${visibleNodes.value.length}`;

function setZoom(next: number): void {
    scale.value = Math.max(0.4, Math.min(2.5, Math.round(next * 100) / 100));
}

function fit(): void {
    const width = view.value?.clientWidth ?? box.value.width;
    setZoom(Math.min(1.4, width / box.value.width));
}

function toggleKind(kind: string): void {
    const next = new Set(hiddenKinds.value);
    next.has(kind) ? next.delete(kind) : next.add(kind);
    hiddenKinds.value = next;
}

function toggleType(type: string): void {
    const next = new Set(types.value);
    next.has(type) ? next.delete(type) : next.add(type);
    types.value = next;
}

function expand(node: string): void {
    expanded.value = new Set([...expanded.value, node]);
}

function onNodeKey(event: KeyboardEvent, node: string): void {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        selected.value = node;
    }
}

const EXPORTED_STYLES = ['color', 'fill', 'stroke', 'stroke-width', 'stroke-dasharray', 'font-family', 'font-size', 'font-weight', 'opacity'] as const;

/** The page's scoped CSS is not in the exported file, so each element carries the styles it resolved to. */
function inlineStyles(from: Element, to: Element): void {
    const sources = [from, ...from.querySelectorAll('*')];
    const targets = [to, ...to.querySelectorAll('*')];
    sources.forEach((source, index) => {
        const computed = getComputedStyle(source);
        const target = targets[index];
        for (const property of EXPORTED_STYLES) {
            target?.setAttribute('style', `${target.getAttribute('style') ?? ''}${property}:${computed.getPropertyValue(property)};`);
        }
    });
}

function exportView(): void {
    if (svg.value === null) {
        return;
    }
    const copy = svg.value.cloneNode(true) as SVGSVGElement;
    copy.setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    inlineStyles(svg.value, copy);
    const blob = new Blob([copy.outerHTML], { type: 'image/svg+xml' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `${code.value}-graph-${root.value}.svg`;
    link.click();
    URL.revokeObjectURL(link.href);
}

const filteredRoots = computed(() => {
    const needle = rootQuery.value.trim().toLowerCase();
    const matches = props.observations.filter((item) => needle === '' || item.code.toLowerCase().includes(needle) || item.name.toLowerCase().includes(needle)).slice(0, 200);
    const selectedRoot = props.observations.find((item) => item.code === root.value);
    return selectedRoot === undefined || matches.includes(selectedRoot) ? matches : [selectedRoot, ...matches];
});
</script>

<template>
    <div class="main--split">
        <div>
            <PageHeader title="Graph">
                <template #meta>
                    <span>Showing {{ visibleNodes.length }} of {{ plural(graph?.total_observations ?? 0, 'Observation') }}</span><span class="sep"></span>
                    <span>{{ plural(visibleEdges.length, 'Relationship') }}</span>
                    <template v-if="proposedEdges > 0"><span class="sep"></span><span>{{ proposedEdges }} Proposed</span></template>
                    <span class="sep"></span><span>Read-only, layout not saved</span>
                </template>
                <template #actions><Btn icon="export" :disabled="graph === null" @click="exportView">Export view</Btn></template>
            </PageHeader>

            <EmptyState v-if="observations.length === 0" title="Nothing to draw yet" icon="graph">
                <p>{{ code }} has no Observations. Record some, or import a bundle, and the graph appears here.</p>
            </EmptyState>
            <template v-else>
                <div class="toolbar">
                    <label class="row small gap-6">
                        <span class="muted">Root</span>
                        <input v-model="rootQuery" class="input find" type="search" placeholder="Find" aria-label="Find a root Observation" />
                        <select v-model="root" class="select sel-200" aria-label="Root Observation">
                            <option v-for="item in filteredRoots" :key="item.code" :value="item.code">{{ item.code }} {{ item.name }}</option>
                        </select>
                    </label>
                    <label class="row small gap-6">
                        <span class="muted">Layout</span>
                        <select v-model="layoutName" class="select sel-150" aria-label="Layout"><option value="layered">Layered</option><option value="force">Force-directed</option></select>
                    </label>
                    <fieldset class="seg">
                        <legend class="sr">Depth</legend>
                        <button v-for="hops in [1, 2, 3]" :key="hops" type="button" :aria-pressed="depth === hops" @click="depth = hops">{{ hops }} {{ hops === 1 ? 'hop' : 'hops' }}</button>
                    </fieldset>
                    <label class="row small gap-6 ml-8"><input v-model="includeProposed" type="checkbox" /> Include proposed</label>
                    <label class="row small gap-6"><input v-model="showVerdicts" type="checkbox" /> Show Verdicts</label>
                    <span class="row ml-auto gap-4">
                        <Btn size="sm" icon="zoom-out" icon-only aria-label="Zoom out" @click="setZoom(scale - 0.1)" />
                        <span class="small muted min-40 text-center" aria-live="polite">{{ Math.round(scale * 100) }}%</span>
                        <Btn size="sm" icon="zoom-in" icon-only aria-label="Zoom in" @click="setZoom(scale + 0.1)" />
                        <Btn size="sm" icon="maximize" icon-only aria-label="Fit to view" @click="fit" />
                    </span>
                </div>
                <div class="toolbar">
                    <span class="small muted">Kind</span>
                    <button v-for="kind in present" :key="kind" type="button" class="filter-chip" :class="{ 'is-set': !hiddenKinds.has(kind) }" :aria-pressed="!hiddenKinds.has(kind)" @click="toggleKind(kind)">
                        <Icon :name="kindIcon[kind]" size="sm" />{{ kindLabel[kind] }}
                    </button>
                    <template v-if="(graph?.available_types.length ?? 0) > 0">
                        <span class="small muted ml-8">Type</span>
                        <button v-for="type in graph?.available_types ?? []" :key="type" type="button" class="filter-chip" :class="{ 'is-set': types.has(type) }" :aria-pressed="types.has(type)" @click="toggleType(type)">{{ type }}</button>
                    </template>
                </div>

                <Alert v-if="failure" tone="bad" role="alert" class="mb-12"><p>{{ failure }}</p><template #action><Btn size="sm" @click="load">Retry</Btn></template></Alert>

                <section class="panel overflow-hidden" aria-label="Relationship graph">
                    <div ref="view" class="viewport">
                        <svg
                            v-if="graph"
                            ref="svg"
                            class="gc"
                            :viewBox="`${box.x} ${box.y} ${box.width} ${box.height}`"
                            :style="{ width: `${box.width * scale}px`, height: `${box.height * scale}px` }"
                            aria-labelledby="gt gd"
                        >
                            <title id="gt">Relationship graph for {{ code }}</title>
                            <desc id="gd">{{ plural(visibleNodes.length, 'Observation') }} and {{ plural(visibleEdges.length, 'Relationship') }} around {{ root }}. {{ selected }} is selected. Proposed Relationships are drawn dashed.</desc>
                            <defs>
                                <marker id="ar" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse"><path d="M0 1L9 5L0 9z" class="fill-muted" /></marker>
                                <marker id="ars" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="8" markerHeight="8" orient="auto-start-reverse"><path d="M0 1L9 5L0 9z" class="fill-accent" /></marker>
                            </defs>
                            <g v-for="item in drawn" :key="item.edge.code">
                                <path class="e" :class="{ p: item.tag, sel: item.edge.source === selected || item.edge.target === selected }" :d="item.d" :marker-end="item.edge.source === selected || item.edge.target === selected ? 'url(#ars)' : 'url(#ar)'" />
                                <title>{{ item.edge.code }} {{ item.edge.source }} {{ item.edge.type }} {{ item.edge.target }}{{ item.tag ? ', Proposed' : '' }}</title>
                                <rect class="lb" :x="item.lx - item.width / 2" :y="item.ly - 10" :width="item.width" height="20" rx="4" />
                                <text class="lt" :x="item.lx" :y="item.ly + 4" text-anchor="middle">{{ item.edge.type }}</text>
                                <template v-if="item.tag">
                                    <rect class="tg" :x="item.lx - 31" :y="item.ly + 13" width="62" height="18" rx="4" />
                                    <text class="tt" :x="item.lx" :y="item.ly + 26" text-anchor="middle">Proposed</text>
                                </template>
                            </g>
                            <g
                                v-for="(node, index) in visibleNodes"
                                :key="node.code"
                                class="n"
                                :class="{ sel: node.code === selected }"
                                tabindex="0"
                                role="button"
                                :aria-pressed="node.code === selected"
                                :aria-label="nodeLabel(node)"
                                :aria-description="positionLabel(index)"
                                @click="selected = node.code"
                                @keydown="onNodeKey($event, node.code)"
                            >
                                <template v-if="at.get(node.code)">
                                    <rect :x="at.get(node.code)?.x" :y="at.get(node.code)?.y" :width="NODE_W" :height="NODE_H" rx="10" :class="{ prop: node.review_state === 'proposed' }" />
                                    <svg class="icon" aria-hidden="true" :x="(at.get(node.code)?.x ?? 0) + 10" :y="(at.get(node.code)?.y ?? 0) + 10" width="16" height="16"><use :href="`/icons.svg#${kindIcon[node.kind]}`" /></svg>
                                    <text class="c" :x="(at.get(node.code)?.x ?? 0) + 32" :y="(at.get(node.code)?.y ?? 0) + 22">{{ node.code }}</text>
                                    <text class="nm" :x="(at.get(node.code)?.x ?? 0) + 10" :y="(at.get(node.code)?.y ?? 0) + 40">{{ truncate(node.name) }}</text>
                                    <template v-if="showVerdicts && worst(node)">
                                        <svg class="icon vbad" aria-hidden="true" :class="{ vwarn: worst(node) === 'suspicious', vok: worst(node) === 'benign' || worst(node) === 'unknown' }" :x="(at.get(node.code)?.x ?? 0) + NODE_W - 72" :y="(at.get(node.code)?.y ?? 0) + 8" width="13" height="13"><use :href="`/icons.svg#v-${worst(node)}`" /></svg>
                                        <text class="v" :class="{ vwarn: worst(node) === 'suspicious', vok: worst(node) === 'benign' || worst(node) === 'unknown' }" text-anchor="end" :x="(at.get(node.code)?.x ?? 0) + NODE_W - 8" :y="(at.get(node.code)?.y ?? 0) + 19">{{ states.verdict[worst(node) ?? 'unknown'].label }}</text>
                                    </template>
                                    <text v-if="node.hidden_neighbours > 0" class="more" :x="(at.get(node.code)?.x ?? 0) + NODE_W - 8" :y="(at.get(node.code)?.y ?? 0) + 50" text-anchor="end">+{{ node.hidden_neighbours }} more</text>
                                </template>
                            </g>
                        </svg>
                        <p v-else class="muted pad-24">{{ loading ? 'Loading the graph.' : 'No graph loaded.' }}</p>
                    </div>
                    <div class="panel-foot btn--flat">
                        <details class="legend-fold">
                        <summary class="small muted">Legend</summary>
                        <div class="legend">
                            <span><i class="swatch"></i>Solid line: accepted Relationship, with its type on the line</span>
                            <span><i class="swatch swatch--p"></i>Dashed line with a Proposed label: not counted until a person accepts it</span>
                            <span><i class="swatch swatch--s"></i>Heavy purple line and node outline: selected</span>
                            <span><Icon name="v-malicious" size="sm" class="text-bad" />Malicious: the Observation has a Verdict</span>
                        </div>
                        </details>
                    </div>
                </section>
            </template>
        </div>

        <aside class="aside" aria-label="Selected Observation">
            <section v-if="current" class="panel">
                <div class="panel-head"><h2>Selected Observation</h2><span class="muted small">{{ visibleNodes.findIndex((node) => node.code === selected) + 1 }} of {{ visibleNodes.length }}</span></div>
                <div class="panel-body stack">
                    <div>
                        <Link class="code text-lg" :href="`${list}/${current.code}`">{{ current.code }}</Link>
                        <b class="text-lg ml-8">{{ current.name }}</b>
                        <div class="small muted">{{ kindLabel[current.kind] }}<template v-if="current.depth > 0">, {{ plural(current.depth, 'hop') }} from the root</template></div>
                    </div>
                    <dl class="dl">
                        <dt>Review State</dt><dd><StateBadge :table="states.reviewState" :state="current.review_state" /></dd>
                        <dt>Verdict</dt>
                        <dd>
                            <span v-if="current.verdicts.length === 0" class="muted">None</span>
                            <span v-for="item in current.verdicts" :key="item.code" class="row gap-6 mb-4"><StateBadge :table="states.verdict" :state="item.verdict" /><StateBadge :table="states.reviewState" v-if="item.review_state !== 'accepted'" :state="item.review_state" /></span>
                        </dd>
                        <dt>Events</dt><dd>{{ current.events.length === 0 ? 'None linked' : `${current.events.length} linked` }}</dd>
                        <template v-if="current.reach.length > 0">
                            <dt>Reach</dt>
                            <dd>
                                <span v-for="r in current.reach" :key="`${r.exposure}-${r.host}-${r.via}`" class="code small block">
                                    <template v-if="current.kind === 'host'">{{ r.exposure }} via {{ r.software }} / {{ r.via }}</template>
                                    <template v-else>{{ r.exposure }} reaches {{ r.host }} via {{ r.software }} / {{ r.via }}</template>
                                </span>
                                <span class="small muted">Derived, not a claim.</span>
                            </dd>
                        </template>
                    </dl>
                    <div class="row row--wrap">
                        <Btn size="sm" :href="`${list}/${current.code}`">Open record</Btn>
                        <Btn v-if="current.code !== root" size="sm" @click="root = current.code">Make root</Btn>
                        <Btn v-if="current.hidden_neighbours > 0" size="sm" icon="plus" @click="expand(current.code)">Show {{ current.hidden_neighbours }} more</Btn>
                    </div>
                </div>
            </section>
            <section v-if="current" class="panel">
                <div class="panel-head"><h2>Relationships</h2><span class="count">{{ touching.length }}</span></div>
                <div class="panel-body">
                    <p v-if="touching.length === 0" class="small muted">No Relationship is drawn at this Observation.</p>
                    <ul v-else class="feed">
                        <li v-for="edge in touching" :key="edge.code">
                            <div class="feed-body">
                                <span class="code">{{ edge.code }}</span> <code>{{ edge.type }}</code>
                                {{ edge.source === selected ? 'to' : 'from' }}
                                <button type="button" class="link-btn code" @click="selected = edge.source === selected ? edge.target : edge.source">{{ edge.source === selected ? edge.target : edge.source }}</button>
                                <span class="small muted"> {{ nameOf(edge.source === selected ? edge.target : edge.source) }}</span>
                                <StateBadge :table="states.reviewState" v-if="edge.review_state !== 'accepted'" :state="edge.review_state" />
                            </div>
                        </li>
                    </ul>
                </div>
            </section>
        </aside>
    </div>
</template>

<style scoped>
.viewport { overflow: auto; max-height: 640px; background: var(--panel); }
.gc { display: block; background: var(--panel); }
.gc .n { cursor: pointer; }
.gc .n rect { fill: var(--panel); stroke: var(--line-strong); stroke-width: 1.5; }
.gc .n rect.prop { stroke-dasharray: 5 4; }
.gc .n.sel rect { stroke: var(--accent); stroke-width: 2.5; fill: var(--accent-soft); }
.gc .n .icon { color: var(--text-2); }
.gc .n .icon.vbad { color: var(--bad-text); }
.gc .n .icon.vwarn { color: var(--warn-text); }
.gc .n .icon.vok { color: var(--text-3); }
.gc .c { font: 600 12px var(--mono); fill: var(--text); }
.gc .nm { font: 400 12px var(--font); fill: var(--text-2); }
.gc .v { font: 600 10px var(--font); fill: var(--bad-text); }
.gc .v.vwarn { fill: var(--warn-text); }
.gc .v.vok { fill: var(--text-3); }
.gc .more { font: 500 10px var(--font); fill: var(--accent-text); }
.gc .e { fill: none; stroke: var(--text-3); stroke-width: 1.5; }
.gc .e.p { stroke-dasharray: 6 5; }
.gc .e.sel { stroke: var(--accent); stroke-width: 2.5; }
.gc .lb { fill: var(--panel); stroke: var(--line); }
.gc .lt { font: 500 11px var(--mono); fill: var(--text-2); }
.gc .tg { fill: var(--panel); stroke: var(--text-3); stroke-dasharray: 3 3; }
.gc .tt { font: 500 10px var(--font); fill: var(--text-2); }
.gc .n:focus-visible { outline: none; }
.gc .n:focus-visible rect { stroke: var(--focus); stroke-width: 3; }
.find { width: 160px; height: 30px; }
.legend-fold > summary { cursor: pointer; }
.legend-fold[open] > summary { margin-bottom: 8px; }
.legend { display: flex; flex-wrap: wrap; gap: 8px 24px; font-size: var(--t-xs); color: var(--text-2); }
.legend span { display: inline-flex; align-items: center; gap: 8px; }
.swatch { width: 28px; height: 0; border-top: 2px solid var(--text-3); }
.swatch--p { border-top-style: dashed; }
.swatch--s { border-top: 3px solid var(--accent); }
</style>
