<script setup lang="ts">
import { computed, ref } from 'vue';
import TagChips from '@/components/tags/TagChips.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { plural } from '@/lib/format';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';
import { buildNarrative, kindIcon, limitRows, type NarrativeRow, parseStatusChange, type StatusChange } from './narrative';
import { clock, kindLabel } from './query';

type Row = NarrativeRow<App.Data.EventData>;
type Group = { day: Extract<Row, { type: 'day' }>; items: ((Exclude<Row, { type: 'gap' | 'day' }> & { change: StatusChange | null }) | Extract<Row, { type: 'gap' }>)[] };

/** Events past this count are drawn in steps, so a Timeline of thousands stays responsive. */
const STEP = 250;

const props = defineProps<{ label: string; events: readonly App.Data.EventData[]; openCode: string | null }>();
const emit = defineEmits<{ open: [code: string] }>();

const rows = computed(() => buildNarrative(props.events));
const wanted = ref(STEP);
const shown = computed(() => {
    const at = props.openCode === null ? -1 : props.events.findIndex((e) => e.code === props.openCode);
    return Math.max(wanted.value, at + 1);
});
const visible = computed(() => limitRows(rows.value, shown.value));
const hidden = computed(() => Math.max(props.events.length - shown.value, 0));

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

function flags(e: App.Data.EventData): { review: boolean; uncited: boolean; tlp: boolean; pap: boolean } {
    const status = e.kind === 'incident_status';
    return { review: e.review_state !== 'accepted', uncited: e.uncited && !status, tlp: !e.tlp_inherited, pap: !e.pap_inherited };
}
function statusChange(e: App.Data.EventData): StatusChange | null {
    return e.kind === 'incident_status' ? parseStatusChange(e.description) : null;
}
const hasFlags = (e: App.Data.EventData): boolean => Object.values(flags(e)).some(Boolean);
</script>

<template>
    <section class="spine" :aria-label="label">
        <div v-for="group in groups" :key="group.day.key">
            <h2 class="s-day">{{ group.day.label }} <span class="muted">{{ plural(group.day.count, 'Event') }}</span></h2>
            <ul class="s-list">
                <template v-for="item in group.items" :key="item.key">
                    <li v-if="item.type === 'gap'" class="s-grid s-gap"><span></span><span class="s-node"></span><span class="lbl">{{ item.label }}</span></li>
                    <li v-else><a class="s-grid s-row" :class="[highlightClass(item.event.tags), { 'is-open': openCode === item.event.code, 'is-proposed': item.event.review_state === 'proposed', 's-status': item.event.kind === 'incident_status' }]" :href="`?event=${item.event.code}`" :data-event="item.event.code" :aria-current="openCode === item.event.code ? 'true' : undefined" @click.prevent="emit('open', item.event.code)">
                        <div class="s-time">
                            <time :datetime="item.event.time">{{ clock(item.event.time).slice(0, 5) }}</time>
                            <template v-if="item.range"><span class="to">to <time :datetime="item.event.end_time ?? undefined">{{ item.range.end }}</time></span><span class="to">{{ item.range.length }}</span></template>
                        </div>
                        <div class="s-node">
                            <span class="k" :class="{ 'is-proposed': item.event.review_state === 'proposed', 'is-status': item.event.kind === 'incident_status' }" :title="kindLabel(item.event.kind)"><Icon :name="kindIcon[item.event.kind]" /></span>
                            <span v-if="item.range" class="range"></span>
                        </div>
                        <template v-if="item.change">
                            <div class="s-body">
                                <div class="title"><StateBadge :table="states.incidentStatus" :state="item.change.to" /><span>from {{ states.incidentStatus[item.change.from].label }}</span></div>
                                <div class="meta"><span v-if="item.change.reason">{{ item.change.reason }}</span><span>{{ item.event.author }}</span></div>
                            </div>
                        </template>
                        <div v-else class="s-body">
                            <div class="title">{{ item.event.description }}</div>
                            <div class="meta">
                                <span class="sr">{{ kindLabel(item.event.kind) }}</span>
                                <span class="mono">{{ item.event.code }}</span>
                                <span v-for="h in item.event.hosts" :key="h.code" class="mono" :title="h.code">{{ h.name }}</span>
                                <span v-for="a in item.event.attack_patterns" :key="a" class="mono">{{ a }}</span>
                                <span v-if="item.event.author_kind === 'agent'"><Icon name="agent" size="sm" />{{ item.event.author }}</span>
                                <TagChips :tags="item.event.tags" />
                            </div>
                        </div>
                        <div class="s-flags">
                            <template v-if="hasFlags(item.event)">
                                <StateBadge v-if="flags(item.event).review" :table="states.reviewState" :state="item.event.review_state" />
                                <Badge v-if="flags(item.event).uncited" tone="warn" icon="alert">Uncited</Badge>
                                <span v-if="flags(item.event).tlp || flags(item.event).pap" class="markings">
                                    <MarkingBadge v-if="flags(item.event).tlp" kind="TLP" :value="item.event.tlp" />
                                    <MarkingBadge v-if="flags(item.event).pap" kind="PAP" :value="item.event.pap" />
                                </span>
                            </template>
                        </div>
                    </a></li>
                </template>
            </ul>
        </div>
        <div v-if="hidden > 0" class="s-more">
            <span class="small muted">Showing {{ shown }} of {{ plural(events.length, 'Event') }}</span>
            <Btn size="sm" @click="wanted = shown + STEP">Show {{ Math.min(STEP, hidden) }} more</Btn>
            <Btn size="sm" variant="ghost" @click="wanted = events.length">Show all</Btn>
        </div>
    </section>
</template>

<style scoped>
.spine { background: var(--panel); border: 1px solid var(--line); border-radius: var(--r); overflow: clip; }
.s-day { position: sticky; top: var(--top-h); z-index: 3; display: flex; align-items: baseline; gap: 10px; margin: 0; padding: 10px 20px; background: var(--panel); border-bottom: 1px solid var(--line); font-size: var(--t-sm); font-weight: 600; }
.s-day .muted { font-size: var(--t-xs); font-weight: 400; }
.s-grid { display: grid; grid-template-columns: 76px 44px minmax(0, 1fr) auto; padding: 0 16px 0 12px; }
.s-list { margin: 0; padding: 0; list-style: none; }
.s-row { cursor: pointer; color: inherit; text-decoration: none; }
.s-row:hover { background: var(--hover); }
.s-row.is-open { background: var(--accent-soft); }
.s-row:focus-visible { outline: 2px solid var(--focus); outline-offset: -2px; border-radius: 0; }
.s-time { padding: 12px 8px 12px 0; text-align: right; font: 500 var(--t-sm)/1.4 var(--mono); font-variant-numeric: tabular-nums; }
.s-time > time { display: block; }
.s-time .to { display: block; font: 400 var(--t-xs)/1.5 var(--mono); color: var(--text-3); }
.s-node { position: relative; display: flex; justify-content: center; }
.s-node::before { content: ""; position: absolute; top: 0; bottom: 0; left: 50%; width: 2px; margin-left: -1px; background: var(--line); }
.s-node .range { position: absolute; left: 50%; top: 36px; bottom: 6px; width: 6px; margin-left: -3px; border-radius: 3px; background: var(--neu-line); }
.k { position: relative; display: inline-grid; place-items: center; width: 24px; height: 24px; margin-top: 9px; border-radius: 50%; background: var(--panel); border: 1.5px solid var(--line-strong); color: var(--text-2); }
.k .icon { width: 12px; height: 12px; }
.k.is-proposed { border-style: dashed; }
.k.is-status { background: var(--top); border-color: var(--top); color: var(--top-text); }
[data-theme="dark"] .k.is-status { background: var(--text-2); border-color: var(--text-2); color: var(--panel); }
.s-row.is-open .k { border-color: var(--accent); color: var(--accent-text); }
.s-body { min-width: 0; padding: 12px 12px 12px 6px; }
.s-body .title { font-size: var(--t-md); line-height: 1.4; text-wrap: pretty; }
.s-row.is-proposed .title { color: var(--text-2); }
.s-body .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; margin-top: 4px; font-size: var(--t-xs); color: var(--text-3); }
.s-body .meta > span { display: inline-flex; align-items: center; gap: 4px; }
.s-body .meta .mono { color: var(--text-2); }
.s-flags { display: flex; flex-wrap: wrap; justify-content: flex-end; align-content: flex-start; gap: 6px; max-width: 220px; padding: 12px 0; }
.s-gap .s-node::before { background: repeating-linear-gradient(to bottom, var(--line-strong) 0 3px, transparent 3px 7px); }
.s-gap .lbl { padding: 8px 6px; font: var(--t-xs)/1.4 var(--mono); color: var(--text-3); }
.s-status { background: color-mix(in srgb, var(--top) 6%, var(--panel)); border-block: 1px solid var(--line); }
[data-theme="dark"] .s-status { background: var(--panel-2); }
.s-status .title { display: flex; align-items: center; gap: 8px; }
.s-more { display: flex; align-items: center; gap: 12px; padding: 12px 20px; border-top: 1px solid var(--line); }
@media (max-width: 720px) {
    .s-grid { grid-template-columns: 52px 32px minmax(0, 1fr); padding: 0 12px 0 4px; }
    .s-flags { grid-column: 3; justify-content: flex-start; max-width: none; padding: 0 0 12px 6px; }
    .s-flags:empty { display: none; }
    .s-day { padding: 10px 12px; }
}
@media print {
    .s-day { position: static; }
}
</style>
