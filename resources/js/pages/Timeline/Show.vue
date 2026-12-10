<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import TimelineTable from '@/components/timeline/TimelineTable.vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import MoreFields from '@/components/ui/MoreFields.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { confidenceLabels } from '@/lib/assertions';
import { formatInterval, formatUtc, parseUtc } from '@/lib/format';
import { statusLabels } from '@/lib/reviews';
import {
    axisTicks,
    domainOf,
    filterQuery,
    itemAnchor,
    kindLabels,
    kinds,
    layoutTrack,
    skewNote,
    trackHints,
    trackLabels,
    trackOrder,
} from '@/lib/timeline';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ timeline: App.Data.TimelinePageData }>();

const incident = computed(() => props.timeline.incident);
const page = computed(() => props.timeline.timeline);
const filters = props.timeline.filters;
const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Timeline' }]);

const form = ref({
    entity: filters.entity ?? '',
    kind: filters.kind ?? '',
    track: filters.track ?? '',
    type: filters.type ?? '',
    confidence: filters.confidence ?? '',
    review_status: filters.review_status ?? '',
    from: filters.from === null ? '' : formatUtc(filters.from),
    to: filters.to === null ? '' : formatUtc(filters.to),
    as_of: filters.as_of === null ? '' : formatUtc(filters.as_of),
});
const timeError = ref<string | null>(null);
const filtered = computed(() => Object.values(form.value).some((value) => value.trim() !== ''));
const moreSet = computed(() => [form.value.entity, form.value.type, form.value.confidence, form.value.review_status, form.value.as_of].some((value) => value.trim() !== ''));

const all = computed(() => [...page.value.data, ...page.value.unknown]);
const entityOptions = computed(() => [...new Set(all.value.flatMap((item) => item.entities.map((entity) => entity.reference)))].sort());
const typeOptions = computed(() => [...new Set(all.value.map((item) => item.type))].sort());

const domain = computed(() => domainOf(page.value.data));
const ticks = computed(() => (domain.value === null ? [] : axisTicks(domain.value)));
const lanes = computed(() => {
    const d = domain.value;
    return trackOrder.map((track) => {
        const items = page.value.data.filter((item) => item.track === track);
        return { track, count: items.length, ...(d === null ? { marks: [], rows: 1 } : layoutTrack(items, d)) };
    });
});

const url = `/incidents/${incident.value.reference}/timeline`;

function apply(): void {
    const query = filterQuery(form.value, parseUtc);
    if (query === null) {
        timeError.value = 'Type times as 2026-10-14 02:00 (UTC).';
        return;
    }
    timeError.value = null;
    router.get(url, query, { preserveState: true });
}

function clear(): void {
    router.get(url, {});
}

function markTitle(item: App.Data.TimelineItemData): string {
    const note = skewNote(item.time);
    return `${item.reference}: ${item.content_withheld ? 'content withheld' : item.title}, ${formatInterval(item.time, { unknown: item.time.source_timestamp ?? 'Time unknown', openEnded: true })}${note === null ? '' : `. ${note}`}`;
}
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Timeline for ${incident.reference}`" />
    <div class="stack">
        <Explainer id="timeline">Observations, Assertions and Actions on parallel tracks; anything with no known time is listed apart, never placed at its import time.</Explainer>

        <Alert v-if="filters.as_of" tone="info">Showing the Incident as it was recorded at {{ formatUtc(filters.as_of) }} UTC.</Alert>

        <search>
            <form class="stack" @submit.prevent="apply">
                <div class="row row--wrap row--top">
                    <Field v-slot="{ id }" label="Kind">
                        <select :id="id" v-model="form.kind" class="select">
                            <option value="">All kinds</option>
                            <option v-for="kind in kinds" :key="kind" :value="kind">{{ kindLabels[kind] }}</option>
                        </select>
                    </Field>
                    <Field v-slot="{ id }" label="Track">
                        <select :id="id" v-model="form.track" class="select">
                            <option value="">All tracks</option>
                            <option v-for="track in trackOrder" :key="track" :value="track">{{ trackLabels[track] }}</option>
                        </select>
                    </Field>
                    <Field v-slot="{ id }" label="From (UTC)" hint="YYYY-MM-DD HH:MM" :error="timeError ?? undefined">
                        <input :id="id" v-model="form.from" class="input mono" autocomplete="off" spellcheck="false">
                    </Field>
                    <Field v-slot="{ id }" label="To (UTC)" hint="YYYY-MM-DD HH:MM">
                        <input :id="id" v-model="form.to" class="input mono" autocomplete="off" spellcheck="false">
                    </Field>
                    <div class="field-actions">
                        <Btn type="submit" variant="primary" icon="filter">Apply filters</Btn>
                        <Btn v-if="filtered" variant="ghost" icon="x" @click="clear">Clear filters</Btn>
                    </div>
                </div>
                <MoreFields :count="5" :open="moreSet">
                    <Field v-slot="{ id }" label="Entity" hint="A reference such as ENT-1">
                        <input :id="id" v-model="form.entity" class="input mono" list="timeline-entities" autocomplete="off" spellcheck="false">
                    </Field>
                    <Field v-slot="{ id }" label="Type" hint="An Assertion type, Action purpose or OCSF class">
                        <input :id="id" v-model="form.type" class="input mono" list="timeline-types" autocomplete="off" spellcheck="false">
                    </Field>
                    <Field v-slot="{ id }" label="Confidence" hint="Assertions only">
                        <select :id="id" v-model="form.confidence" class="select">
                            <option value="">Any</option>
                            <option v-for="(label, value) in confidenceLabels" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </Field>
                    <Field v-slot="{ id }" label="Review" hint="Assertions only">
                        <select :id="id" v-model="form.review_status" class="select">
                            <option value="">Any</option>
                            <option v-for="(label, value) in statusLabels" :key="value" :value="value">{{ label }}</option>
                        </select>
                    </Field>
                    <Field v-slot="{ id }" label="As recorded at (UTC)" optional hint="YYYY-MM-DD HH:MM">
                        <input :id="id" v-model="form.as_of" class="input mono" autocomplete="off" spellcheck="false">
                    </Field>
                </MoreFields>
            </form>
            <datalist id="timeline-entities"><option v-for="reference in entityOptions" :key="reference" :value="reference" /></datalist>
            <datalist id="timeline-types"><option v-for="type in typeOptions" :key="type" :value="type" /></datalist>
        </search>

        <Panel v-if="domain" title="Tracks" :count="page.data.length">
            <p class="hint note">Oldest on the left. Each mark links to its row below.</p>
            <div class="chart">
                <div v-for="lane in lanes" :key="lane.track" class="lane" :class="{ 'lane--empty': lane.count === 0 }">
                    <div class="lane-label">
                        <strong>{{ trackLabels[lane.track] }}</strong>
                        <span class="muted">{{ lane.count }} {{ lane.count === 1 ? 'item' : 'items' }}</span>
                        <span class="hint">{{ trackHints[lane.track] }}</span>
                    </div>
                    <div class="lane-plot" :style="{ height: `${lane.rows * 26 + 8}px` }">
                        <a
                            v-for="mark in lane.marks"
                            :key="mark.item.id"
                            class="mark"
                            :class="[`mark--${mark.item.kind}`, { 'mark--bar': mark.width > 0, 'mark--skew': mark.item.time.skew, 'mark--retracted': mark.item.retracted, [`mark--open-${mark.open}`]: mark.open !== null }]"
                            :href="`#${itemAnchor(mark.item.reference)}`"
                            :title="markTitle(mark.item)"
                            :aria-label="markTitle(mark.item)"
                            :style="{ left: `${mark.left}%`, top: `${mark.row * 26 + 6}px`, ...(mark.width > 0 ? { width: `${mark.width}%` } : {}) }"
                        ><span v-if="mark.width === 0" class="glyph" />{{ mark.width > 0 ? mark.item.reference : '' }}<span v-if="mark.width === 0" class="sr">{{ mark.item.reference }}</span></a>
                    </div>
                </div>
                <div class="axis" aria-hidden="true">
                    <span v-for="tick in ticks" :key="tick.at" class="tick mono" :style="{ left: `${tick.at}%` }">{{ tick.label }}</span>
                </div>
            </div>
            <template #foot>
                <span class="legend"><span class="key key--observation" /> Observation</span>
                <span class="legend"><span class="key key--assertion" /> Assertion</span>
                <span class="legend"><span class="key key--action" /> Action</span>
                <span class="legend"><span class="key key--skew" /> Clock-skew corrected (partly, when one end of the range lay outside every window)</span>
                <span class="legend"><span class="key key--open" /> One end of the interval unknown</span>
            </template>
        </Panel>

        <TimelineTable v-if="page.data.length > 0" :incident="incident.reference" :items="page.data" caption="Items with a known time, oldest first" />
        <EmptyState v-else-if="page.unknown.length === 0" title="Nothing on the timeline" icon="timeline">
            <p v-if="filtered">No item matches these filters.</p>
            <p v-else>Submit Observations, propose Assertions or record Actions and they appear here.</p>
        </EmptyState>

        <Panel v-if="page.unknown.length > 0" title="Time unknown" :count="page.unknown.length" bare>
            <p class="muted pad">These have no known time, so they are not on a track. Their import time is not their time.<template v-if="page.unknown_truncated"> Showing the first {{ page.unknown.length }}.</template></p>
            <TimelineTable :incident="incident.reference" :items="page.unknown" caption="Items with no known time, by reference" />
        </Panel>
        <p v-if="page.next_cursor" class="muted">Showing the first {{ page.data.length }} items with a known time. Narrow the window to see the rest.</p>
    </div>
</template>

<style scoped>
.pad { margin: 0; padding: 12px 16px; }
.chart { position: relative; display: flex; flex-direction: column; gap: 4px; overflow-x: auto; }
.lane { display: grid; grid-template-columns: 11rem minmax(36rem, 1fr); gap: 12px; align-items: stretch; border-bottom: 1px solid var(--line); padding-bottom: 4px; }
.lane--empty { opacity: .6; }
.lane-label { display: flex; flex-direction: column; font-size: var(--t-sm); }
.lane-plot { position: relative; background: var(--panel-2); border-radius: 6px; }
.note { margin: 0 0 8px; }
.mark { position: absolute; display: block; height: 14px; width: 14px; transform: translateX(-7px); font-size: 0; white-space: nowrap; }
.mark:focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
.glyph { display: block; width: 14px; height: 14px; background: var(--text-2); border: 1px solid var(--text-2); }
.mark--observation .glyph { border-radius: 50%; }
.mark--assertion .glyph { border-radius: 4px; transform: rotate(45deg) scale(.8); }
.mark--action .glyph { border-radius: 4px; }
.mark--skew .glyph { outline: 2px dotted var(--text); outline-offset: 2px; }
.mark--retracted .glyph { opacity: .45; background: transparent; }
.mark--bar { width: auto; transform: none; overflow: hidden; font-size: 10px; line-height: 10px; color: var(--text-2); padding: 0 4px; background: var(--panel); border: 2px solid var(--text-2); border-radius: 4px; }
.mark--bar.mark--assertion { border-radius: 4px; border-bottom-width: 4px; }
.mark--bar.mark--observation { border-radius: 999px; }
.mark--bar.mark--skew { outline: 2px dotted var(--text); outline-offset: 2px; }
.mark--bar.mark--retracted { opacity: .45; }
.mark--open-start::before, .mark--open-end::after { content: ''; position: absolute; top: 6px; width: 14px; border-top: 2px dashed var(--text-2); }
.mark--open-start::before { right: 100%; }
.mark--open-end::after { left: 100%; }
.sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.axis { position: relative; height: 22px; margin-left: calc(11rem + 12px); font-size: var(--t-xs); color: var(--text-3); }
.tick { position: absolute; transform: translateX(-50%); white-space: nowrap; }
.tick:first-child { transform: none; }
.tick:last-child { transform: translateX(-100%); }
.legend { display: inline-flex; align-items: center; gap: 6px; margin-right: 16px; font-size: var(--t-xs); color: var(--text-3); }
.key { display: inline-block; width: 12px; height: 12px; background: var(--text-2); }
.key--observation { border-radius: 50%; }
.key--assertion { border-radius: 4px; transform: rotate(45deg) scale(.8); }
.key--action { border-radius: 4px; }
.key--skew { background: transparent; border-radius: 50%; outline: 2px dotted var(--text); outline-offset: 1px; }
.key--open { width: 18px; height: 0; background: transparent; border-top: 2px dashed var(--text-2); }
</style>
