<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import TagChips from '@/components/tags/TagChips.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ColResizeHandle from '@/components/ui/ColResizeHandle.vue';
import Icon from '@/components/ui/Icon.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import TlpDot from '@/components/ui/TlpDot.vue';
import { trackDrag, useColumnWidths } from '@/lib/columnWidths';
import { plural } from '@/lib/format';
import * as states from '@/lib/states';
import { buildNarrative, limitRows, type NarrativeRow, ongoingBand, parseStatusChange, type StatusChange, splitOngoing } from './narrative';
import { actorOf, actorSides, basisLabel, categoryText, clock, kindLabel } from './query';

type E = App.Data.EventData;
type Row = NarrativeRow<E>;
type Item = (Extract<Row, { type: 'event' }> & { change: StatusChange | null }) | Extract<Row, { type: 'gap' }>;
type Group = { day: Extract<Row, { type: 'day' }>; items: Item[] };

/** Events past this count are drawn in steps, so a Timeline of thousands stays responsive. */
const STEP = 250;
const TLP_KEY: readonly App.Records.Tlp[] = ['RED', 'AMBER', 'GREEN', 'CLEAR'];

const props = withDefaults(defineProps<{ label: string; events: readonly E[]; openCode: string | null; defaultTlp?: App.Records.Tlp; actorCounts?: readonly App.Data.TimelineCountData[] }>(), { defaultTlp: 'AMBER', actorCounts: () => [] });
const emit = defineEmits<{ open: [code: string] }>();

type ColId = 'time' | 'category' | 'source' | 'target' | 'confidence';
const COLS: { id: ColId; label: string; css: string; px: number }[] = [
    { id: 'time', label: 'Time', css: '--w-time', px: 112 },
    { id: 'category', label: 'Category', css: '--w-cat', px: 136 },
    { id: 'source', label: 'Source', css: '--w-src', px: 128 },
    { id: 'target', label: 'Target', css: '--w-tgt', px: 150 },
    { id: 'confidence', label: 'Conf.', css: '--w-conf', px: 40 },
];
const col = (id: ColId) => COLS.find((c) => c.id === id) ?? { id, label: id, css: '', px: 100 };
const columns = useColumnWidths('timeline-narrative');
const widthOf = (id: ColId): number => columns.widths.value[id] ?? col(id).px;
const gridVars = computed(() => Object.fromEntries(COLS.map((c) => [c.css, `${widthOf(c.id)}px`])));
const customised = computed(() => COLS.some((c) => columns.widths.value[c.id] !== undefined));
function grab(id: ColId, event: PointerEvent): void {
    const start = widthOf(id);
    trackDrag(event, (dx) => columns.set(id, start + dx, false), () => columns.persist());
}

const split = computed(() => splitOngoing(props.events));
const band = computed(() => ongoingBand(split.value.windows, props.events));
const bandOpen = ref(false);
watch(() => props.openCode, (code) => {
    if (code !== null && split.value.windows.some((w) => w.code === code)) {
        bandOpen.value = true;
    }
}, { immediate: true });

const points = computed(() => split.value.points);
const rows = computed(() => buildNarrative(points.value));
const wanted = ref(STEP);
const shown = computed(() => {
    const at = props.openCode === null ? -1 : points.value.findIndex((e) => e.code === props.openCode);
    return Math.max(wanted.value, at + 1);
});
const visible = computed(() => limitRows(rows.value, shown.value));
const hidden = computed(() => Math.max(points.value.length - shown.value, 0));

const groups = computed(() => {
    const out: Group[] = [];
    for (const row of visible.value) {
        if (row.type === 'day') {
            out.push({ day: row, items: [] });
        } else {
            out.at(-1)?.items.push(row.type === 'event' ? { ...row, change: statusChange(row.event) } : row);
        }
    }
    return out;
});

function statusChange(e: E): StatusChange | null {
    return e.kind === 'incident_status' ? parseStatusChange(e.description) : null;
}
const actorLabel = (e: E): string => states.actorSide[actorOf(e)].label;
const flaggedBasis = (e: E): App.Timeline.EventBasis | null => (e.basis !== null && e.basis !== 'measured' ? e.basis : null);
const coloured = (e: E): App.Data.TagData[] => e.tags.filter((t) => t.color !== null);
function firstOf(refs: readonly App.Data.ObservationRefData[]): { text: string; more: number; title: string } | null {
    const [first] = refs;
    return first === undefined ? null : { text: first.name, more: refs.length - 1, title: refs.map((r) => `${r.code} ${r.name}`).join('\n') };
}
const hm = (iso: string): string => clock(iso).slice(0, 5);

const keyActors = computed(() => actorSides.map((side) => ({ side, label: states.actorSide[side].label, count: props.actorCounts.find((c) => c.value === side)?.count ?? 0 })).filter((a) => a.count > 0));
const sameColour = (a: string, b: string): boolean => a.replace('+STRICT', '') === b.replace('+STRICT', '');
const keyOthers = computed(() => TLP_KEY.filter((t) => !sameColour(t, props.defaultTlp)));
</script>

<template>
    <section class="tlv" :aria-label="label" :style="gridVars">
        <div v-if="band" class="band">
            <button type="button" class="band-toggle" :aria-expanded="bandOpen" aria-controls="tl-ongoing" @click="bandOpen = !bandOpen">
                <span><b>Ongoing windows · {{ band.bars.length }}</b>, {{ band.label }}</span>
                <span class="band-show"><Icon :name="bandOpen ? 'chevron-down' : 'chevron-right'" size="sm" />{{ bandOpen ? 'Hide' : 'Show' }}</span>
            </button>
            <div v-if="bandOpen" id="tl-ongoing" class="band-body">
                <div class="band-axis" aria-hidden="true"><span></span><span class="band-ticks"><span v-for="(t, i) in band.ticks" :key="t.left" class="mono" :class="{ last: i === band.ticks.length - 1 }" :style="{ left: `${t.left}%` }">{{ t.label }}</span></span></div>
                <ul class="band-list">
                    <li v-for="bar in band.bars" :key="bar.event.code">
                        <a class="band-row" :class="{ 'is-open': openCode === bar.event.code }" :href="`?event=${bar.event.code}`" :data-event="bar.event.code" :aria-current="openCode === bar.event.code ? 'true' : undefined" @click.prevent="emit('open', bar.event.code)">
                            <span class="band-lbl" :title="bar.event.title">{{ bar.event.title }}</span>
                            <span class="band-track"><span class="band-bar" :class="`actor--${actorOf(bar.event)}`" :style="{ left: `${bar.left}%`, width: `${bar.width}%` }"></span></span>
                            <span class="sr">{{ actorLabel(bar.event) }}, {{ bar.label }}</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="r r-head">
            <template v-for="h in ['time', 'category', 'event', 'source', 'target', 'confidence'] as const" :key="h">
                <span v-if="h === 'event'" class="hc">Event</span>
                <span v-else class="hc" :class="{ 'c-src': h === 'source', 'c-tgt': h === 'target', 'c-conf': h === 'confidence' }"><span class="hl">{{ col(h).label }}</span><ColResizeHandle :label="col(h).label" :width="widthOf(h)" @grab="grab(h, $event)" @step="columns.set(h, widthOf(h) + $event)" @reset="columns.reset(h)" /></span>
            </template>
        </div>

        <div v-for="group in groups" :key="group.day.key">
            <h2 class="s-day">{{ group.day.label }} <span class="muted">· {{ plural(group.day.count, 'Event') }}</span></h2>
            <ul class="s-list">
                <template v-for="item in group.items" :key="item.key">
                    <li v-if="item.type === 'gap'" class="s-gap">{{ item.label }}</li>
                    <li v-else-if="item.event.kind === 'incident_status'">
                        <a class="r r-status" :class="{ 'is-open': openCode === item.event.code }" :href="`?event=${item.event.code}`" :data-event="item.event.code" :aria-current="openCode === item.event.code ? 'true' : undefined" @click.prevent="emit('open', item.event.code)">
                            <span class="c-time"><time class="t" :datetime="item.event.time">{{ hm(item.event.time) }}</time></span>
                            <span class="status-text">
                                <Icon name="shield" size="sm" />
                                <template v-if="item.change">Incident status changed from {{ states.incidentStatus[item.change.from].label }} to {{ states.incidentStatus[item.change.to].label }}<span v-if="item.change.reason" class="muted"> · {{ item.change.reason }}</span></template>
                                <template v-else>{{ item.event.title }}</template>
                            </span>
                        </a>
                    </li>
                    <li v-else>
                        <a class="r" :class="{ 'is-open': openCode === item.event.code, 'is-proposed': item.event.review_state === 'proposed' }" :href="`?event=${item.event.code}`" :data-event="item.event.code" :aria-current="openCode === item.event.code ? 'true' : undefined" @click.prevent="emit('open', item.event.code)">
                            <span class="c-time">
                                <span class="t"><time :datetime="item.event.time">{{ hm(item.event.time) }}</time><template v-if="item.range && item.range.clock !== hm(item.event.time)">–<time :datetime="item.event.end_time ?? undefined">{{ item.range.clock }}</time></template></span>
                                <TlpDot v-if="!item.event.tlp_inherited" :tlp="item.event.tlp" />
                            </span>
                            <span class="c-cat">
                                <span class="actor-bar" :class="`actor--${actorOf(item.event)}`" aria-hidden="true"></span>
                                <span class="sr">{{ actorLabel(item.event) }}</span>
                                <span v-if="item.event.category !== null" class="cat">{{ categoryText(item.event.category) }}</span>
                                <span v-else class="cat muted">{{ kindLabel(item.event.kind) }}</span>
                            </span>
                            <span class="c-ev">
                                <span class="tt">{{ item.event.title }}</span>
                                <span v-if="flaggedBasis(item.event)" class="basis" :class="{ 'is-weak': item.event.basis === 'assumed' || item.event.basis === 'unresolved' }">{{ basisLabel(flaggedBasis(item.event) ?? 'measured').toLowerCase() }}</span>
                                <StateBadge v-if="item.event.review_state !== 'accepted'" class="flag" :table="states.reviewState" :state="item.event.review_state" />
                                <Badge v-if="item.event.uncited" class="flag" tone="warn" icon="alert">Uncited</Badge>
                                <span v-if="coloured(item.event).length > 0" class="r-tags"><TagChips :tags="coloured(item.event).slice(0, 2)" /><span v-if="coloured(item.event).length > 2" class="more">+{{ coloured(item.event).length - 2 }}</span></span>
                            </span>
                            <span class="c-src mono" :title="firstOf(item.event.sources)?.title">
                                <span class="sr">Source </span>
                                <template v-if="firstOf(item.event.sources)">{{ firstOf(item.event.sources)?.text }}<span v-if="(firstOf(item.event.sources)?.more ?? 0) > 0" class="more"> +{{ firstOf(item.event.sources)?.more }}</span></template>
                                <span v-else class="none">–</span>
                            </span>
                            <span class="c-tgt mono" :title="firstOf(item.event.targets)?.title">
                                <span class="sr">Target </span>
                                <template v-if="firstOf(item.event.targets)">{{ firstOf(item.event.targets)?.text }}<span v-if="(firstOf(item.event.targets)?.more ?? 0) > 0" class="more"> +{{ firstOf(item.event.targets)?.more }}</span></template>
                                <span v-else class="none">–</span>
                            </span>
                            <span class="c-conf mono" :class="{ low: item.event.confidence !== null && item.event.confidence < 50 }"><template v-if="item.event.confidence !== null"><span class="sr">Confidence </span>{{ item.event.confidence }}</template></span>
                        </a>
                    </li>
                </template>
            </ul>
        </div>
        <div v-if="hidden > 0" class="s-more">
            <span class="small muted">Showing {{ shown }} of {{ plural(points.length, 'Event') }}</span>
            <Btn size="sm" @click="wanted = shown + STEP">Show {{ Math.min(STEP, hidden) }} more</Btn>
            <Btn size="sm" variant="ghost" @click="wanted = points.length">Show all</Btn>
        </div>

        <div class="key">
            <button v-if="customised" type="button" class="reset-widths" @click="columns.resetAll()">Reset column widths</button>
            <span v-for="a in keyActors" :key="a.side" class="key-item"><span class="actor-bar key-bar" :class="`actor--${a.side}`" aria-hidden="true"></span>{{ a.label }} <span class="mono">{{ a.count }}</span></span>
            <span v-if="keyActors.length > 0" class="key-sep" aria-hidden="true"></span>
            <span class="key-item">TLP <TlpDot :tlp="defaultTlp" /> <span class="mono">{{ defaultTlp }}</span> unless marked:</span>
            <span v-for="t in keyOthers" :key="t" class="key-item"><TlpDot :tlp="t" /> <span class="mono">{{ t }}</span></span>
        </div>
    </section>
</template>

<style scoped>
.tlv { container-type: inline-size; background: var(--panel); border: 1px solid var(--line); border-radius: var(--r); overflow: clip; }

/* Ongoing windows */
.band { border-bottom: 1px solid var(--line); background: var(--panel-2); }
.band-toggle { display: flex; align-items: baseline; gap: 6px; width: 100%; padding: 8px 12px; border: 0; background: none; color: var(--text-2); font: var(--t-xs)/1.5 var(--font); text-align: left; cursor: pointer; }
.band-toggle b { font-weight: 600; color: var(--text); }
.band-toggle:focus-visible { outline: 2px solid var(--focus); outline-offset: -2px; }
.band-show { display: inline-flex; align-items: center; gap: 2px; margin-left: 4px; color: var(--accent-text); }
.band-toggle:hover .band-show { text-decoration: underline; }
.band-body { padding: 0 12px 10px; }
.band-axis, .band-row { display: grid; grid-template-columns: minmax(120px, 220px) minmax(0, 1fr); gap: 12px; align-items: center; }
.band-ticks { position: relative; height: 18px; border-bottom: 1px solid var(--line); }
.band-ticks > span { position: absolute; top: 0; font-size: 11px; color: var(--text-3); white-space: nowrap; }
.band-ticks > span.last { transform: translateX(-100%); }
.band-list { margin: 4px 0 0; padding: 0; list-style: none; }
.band-row { height: 26px; padding: 0 4px; margin: 0 -4px; border-radius: 4px; color: inherit; text-decoration: none; font-size: var(--t-xs); }
.band-row:hover { background: var(--hover); text-decoration: none; }
.band-row.is-open { background: var(--accent-soft); }
.band-row:focus-visible { outline: 2px solid var(--focus); outline-offset: -2px; }
.band-lbl { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--text-2); }
.band-track { position: relative; height: 10px; }
.band-bar { position: absolute; top: 0; height: 10px; min-width: 4px; border-radius: 999px; opacity: .7; }
.band-row.is-open .band-bar, .band-row:hover .band-bar { opacity: 1; }

/* Rows */
.r { position: relative; display: grid; grid-template-columns: var(--w-time) var(--w-cat) minmax(0, 1fr) var(--w-src) var(--w-tgt) var(--w-conf); gap: 0 12px; align-items: center; height: 36px; padding: 0 12px; border-bottom: 1px solid var(--line); white-space: nowrap; color: inherit; text-decoration: none; font-size: var(--t-sm); }
.r > * { min-width: 0; overflow: hidden; text-overflow: ellipsis; }
a.r { cursor: pointer; }
a.r:hover { background: var(--hover); text-decoration: none; }
a.r.is-open { background: var(--accent-soft); box-shadow: inset 3px 0 0 var(--accent); }
a.r:focus-visible { outline: 2px solid var(--focus); outline-offset: -2px; }
.c-conf { font-size: var(--t-xs); color: var(--text-2); text-align: right; }
.c-conf.low { color: var(--warn-text); }
.r-head > .hc { position: relative; display: flex; align-items: center; align-self: stretch; overflow: visible; }
.r-head > .c-conf { justify-content: flex-end; }
.r-head .hl { display: block; overflow: hidden; text-overflow: ellipsis; }
.r-head :deep(.col-grip) { left: calc(100% + 6px); }
.r-head .c-conf :deep(.col-grip) { left: calc(100% + 9px); }
.reset-widths { order: 99; margin-left: auto; padding: 0; border: 0; background: none; color: var(--text-3); font: inherit; text-decoration: underline; text-underline-offset: 2px; cursor: pointer; }
.reset-widths:hover, .reset-widths:focus-visible { color: var(--accent-text); }
.r-head { height: 32px; font-size: var(--t-xs); font-weight: 600; color: var(--text-3); border-bottom-color: var(--line-strong); }
.c-time { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
.c-time .t { font: var(--t-sm) var(--mono); font-variant-numeric: tabular-nums; overflow: hidden; text-overflow: ellipsis; }
.c-cat { display: flex; align-items: center; gap: 7px; font-size: 12.5px; font-weight: 500; }
.c-cat .cat { overflow: hidden; text-overflow: ellipsis; }
.c-cat .cat.muted { font-weight: 400; }
.c-ev { display: flex; align-items: center; gap: 8px; }
.c-ev .tt { min-width: 0; overflow: hidden; text-overflow: ellipsis; font-weight: 500; }
.r.is-proposed .tt { color: var(--text-2); }
.c-ev > :not(.tt) { flex: none; }
.basis { font-size: var(--t-xs); color: var(--text-3); }
.basis.is-weak { color: var(--warn-text); }
.flag { height: 20px; }
.r-tags { display: flex; align-items: center; gap: 4px; margin-left: auto; }
.r-tags :deep(.tag-chips) { flex-wrap: nowrap; }
.more { font-size: var(--t-xs); color: var(--text-3); }
.c-src, .c-tgt { font-size: var(--t-xs); }
.c-src { color: var(--text-2); border-left: 1px solid var(--line); padding-left: 12px; align-self: stretch; line-height: 35px; }
.c-tgt { color: var(--text); font-weight: 500; }
.c-src .more, .c-tgt .more { font-family: var(--font); font-weight: 400; }
.none { color: var(--line-strong); }
.r-head .c-src, .r-head .c-tgt { font: inherit; color: inherit; line-height: inherit; }

.r-status { grid-template-columns: var(--w-time) minmax(0, 1fr); background: color-mix(in srgb, var(--top) 6%, var(--panel)); }
[data-theme="dark"] .r-status { background: var(--panel-2); }
.status-text { display: flex; align-items: center; gap: 8px; font-weight: 500; overflow: hidden; text-overflow: ellipsis; }
.status-text .muted { font-weight: 400; }

.s-day { position: sticky; top: var(--top-h); z-index: 3; display: flex; align-items: baseline; gap: 6px; margin: 0; padding: 8px 12px; background: var(--panel-2); border-bottom: 1px solid var(--line); font-size: var(--t-sm); font-weight: 600; }
.s-day .muted { font-size: var(--t-xs); font-weight: 400; }
.s-list { margin: 0; padding: 0; list-style: none; }
.s-gap { padding: 2px 12px 2px 136px; border-bottom: 1px dashed var(--line); font: 11px/1.5 var(--mono); color: var(--text-3); }
.s-more { display: flex; align-items: center; gap: 12px; padding: 12px; border-bottom: 1px solid var(--line); }

.key { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; padding: 9px 12px; background: var(--panel-2); font-size: var(--t-xs); color: var(--text-2); }
.key-item { display: inline-flex; align-items: center; gap: 5px; }
.key-bar { height: 12px; }
.key-sep { width: 1px; height: 14px; background: var(--line-strong); }

@container (max-width: 900px) {
    .r { grid-template-columns: 112px 136px minmax(0, 1fr) 150px; }
    .r .c-src, .r .c-conf { display: none; }
    .r .c-tgt { border-left: 1px solid var(--line); padding-left: 12px; align-self: stretch; line-height: 35px; }
    .r-status { grid-template-columns: 112px minmax(0, 1fr); }
}
@container (max-width: 640px) {
    .r-head { display: none; }
    .r { grid-template-columns: 96px minmax(0, 1fr); grid-template-areas: "time cat" "ev ev"; height: auto; gap: 2px 10px; padding: 6px 12px; }
    .r .c-time { grid-area: time; }
    .r .c-cat { grid-area: cat; }
    .r .c-tgt { display: none; }
    .r .c-ev { grid-area: ev; }
    .r-status { grid-template-columns: 96px minmax(0, 1fr); grid-template-areas: none; height: auto; }
    .s-gap { padding-left: 12px; }
    .band-axis, .band-row { grid-template-columns: minmax(90px, 40%) minmax(0, 1fr); }
}
@media print {
    .s-day { position: static; }
}
</style>
