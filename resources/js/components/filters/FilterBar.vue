<script setup lang="ts">
import { computed, nextTick, ref, useId, watch } from 'vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import Icon from '@/components/ui/Icon.vue';
import Segmented, { type SegOption } from '@/components/ui/Segmented.vue';
import { useDismiss } from '@/lib/dismiss';
import { type FilterTerm, hasOpenQuote, parseFilter, serialiseFilter, serialiseTerm, termValue, withTerm } from '@/lib/filter';
import { useFilterFields } from './fields';
import { accept, type FilterField, humanise, type Suggestion, suggest, type Token, tokenAt } from './suggest';

/**
 * The one filter bar of every list but the Timeline: a grammar input with field and value autocomplete, an optional
 * segmented control, applied terms as removable chips, "More" (pick a value of an enumerable field) and "?" (the
 * fields the list's registry knows). It never navigates: it emits `apply` with the whole new grammar string.
 */
const props = defineProps<{
    filter: string;
    list: App.Filters.FilterList;
    incident: string;
    label: string;
    placeholder?: string;
    error?: string | null;
    segments?: SegOption[];
    segmentLabel?: string;
    /** The grammar field the segments set (`support`, `status`); without it the segments are `v-model:segment`. */
    segmentField?: string;
    segment?: string;
    /** Field names offered under More, in order; default every field with values. */
    more?: string[];
    /** Values the page already knows (Agents in the queue), added to the registry's. */
    values?: Record<string, readonly string[]>;
}>();
const emit = defineEmits<{ apply: [filter: string]; 'update:segment': [value: string] }>();

const { fields, load } = useFilterFields(
    () => props.incident,
    () => props.list,
    () => props.values,
);

const parsed = computed(() => parseFilter(props.filter));
const textOf = (filter: string): string => serialiseFilter({ text: parseFilter(filter).text, terms: [] });
const draft = ref(textOf(props.filter));
watch(
    () => props.filter,
    (next) => {
        draft.value = textOf(next);
    },
);

const isSegmentTerm = (t: FilterTerm): boolean => props.segmentField !== undefined && t.field === props.segmentField && !t.negated;
const chips = computed(() => parsed.value.terms.map((term, index) => ({ term, index })).filter(({ term }) => !isSegmentTerm(term)));

function apply(filter: string): void {
    const next = filter.trim();
    draft.value = textOf(next);
    close();
    emit('apply', next);
}

function submit(): void {
    const typed = parseFilter(hasOpenQuote(draft.value) ? `${draft.value}"` : draft.value);
    apply(serialiseFilter({ terms: [...parsed.value.terms, ...typed.terms], text: typed.text }));
}

function remove(index: number): void {
    apply(serialiseFilter({ terms: parsed.value.terms.filter((_, i) => i !== index), text: parsed.value.text }));
}

function clearAll(): void {
    apply(serialiseFilter({ terms: parsed.value.terms.filter(isSegmentTerm), text: [] }));
}

const firstSegment = computed(() => props.segments?.[0]?.value ?? '');
const segmentValue = computed({
    get: () => (props.segmentField === undefined ? (props.segment ?? firstSegment.value) : (termValue(props.filter, props.segmentField) ?? firstSegment.value)),
    set: (value: string) => {
        if (props.segmentField === undefined) {
            emit('update:segment', value);
        } else {
            apply(withTerm(props.filter, props.segmentField, value === firstSegment.value ? null : value));
        }
    },
});

// Autocomplete
const input = ref<HTMLInputElement | null>(null);
const listId = useId();
const optionId = (i: number): string => `${listId}-${i}`;
const open = ref(false);
const active = ref(-1);
const token = ref<Token>({ start: 0, end: 0, text: '' });
const options = computed<Suggestion[]>(() => suggest(fields.value, token.value.text));
const expanded = computed(() => open.value && options.value.length > 0);

function readToken(): void {
    const el = input.value;
    token.value = tokenAt(draft.value, el?.selectionStart ?? draft.value.length);
}

function typed(): void {
    readToken();
    open.value = token.value.text !== '';
    active.value = -1;
}

function close(): void {
    open.value = false;
    active.value = -1;
}

function move(step: 1 | -1): void {
    readToken();
    if (!open.value) {
        open.value = true;
        active.value = step === 1 ? 0 : options.value.length - 1;
        return;
    }
    const count = options.value.length;
    if (count > 0) {
        active.value = (active.value + step + count) % count;
    }
}

async function choose(option: Suggestion): Promise<void> {
    const next = accept(draft.value, token.value, option);
    draft.value = next.text;
    await nextTick();
    input.value?.setSelectionRange(next.caret, next.caret);
    readToken();
    active.value = -1;
    open.value = !option.complete;
}

function enter(event: KeyboardEvent): void {
    const option = options.value[active.value];
    if (expanded.value && option !== undefined) {
        event.preventDefault();
        void choose(option);
    }
}

function tab(event: KeyboardEvent): void {
    const option = options.value[active.value] ?? (expanded.value ? options.value[0] : undefined);
    if (expanded.value && option !== undefined) {
        event.preventDefault();
        void choose(option);
    }
}

function dismiss(event: KeyboardEvent): void {
    if (expanded.value) {
        event.stopPropagation();
        close();
    }
}

// More and help popovers
const moreRoot = ref<HTMLElement | null>(null);
const moreButton = ref<HTMLButtonElement | null>(null);
const moreOpen = ref(false);
useDismiss(moreRoot, moreOpen, () => moreButton.value);
const helpRoot = ref<HTMLElement | null>(null);
const helpButton = ref<HTMLButtonElement | null>(null);
const helpOpen = ref(false);
useDismiss(helpRoot, helpOpen, () => helpButton.value);

const moreFields = computed<FilterField[]>(() => {
    const withValues = fields.value.filter((f) => f.values.length > 0 && f.name !== props.segmentField);
    if (props.more === undefined) {
        return withValues;
    }
    return props.more.flatMap((name) => withValues.filter((f) => f.name === name));
});

async function toggleMore(): Promise<void> {
    helpOpen.value = false;
    moreOpen.value = !moreOpen.value;
    if (moreOpen.value) {
        await load();
    }
}

async function toggleHelp(): Promise<void> {
    moreOpen.value = false;
    helpOpen.value = !helpOpen.value;
    if (helpOpen.value) {
        await load();
    }
}

const isOn = (field: string, value: string): boolean => parsed.value.terms.some((t) => t.field === field && !t.negated && t.value.toLowerCase() === value.toLowerCase());

function pick(field: string, value: string): void {
    moreOpen.value = false;
    apply(withTerm(props.filter, field, isOn(field, value) ? null : value));
}

async function insertField(name: string): Promise<void> {
    helpOpen.value = false;
    const sep = draft.value === '' || draft.value.endsWith(' ') ? '' : ' ';
    draft.value = `${draft.value}${sep}${name}:`;
    await nextTick();
    focus();
    typed();
}

function focus(): void {
    const el = input.value;
    el?.focus();
    el?.setSelectionRange(draft.value.length, draft.value.length);
}

defineExpose({ focus });
</script>

<template>
    <div class="filter-bar mb-12">
        <form class="toolbar fb-toolbar" :aria-label="label" @submit.prevent="submit">
            <div class="input-icon search fb-search">
                <Icon name="search" />
                <input
                    ref="input"
                    v-model="draft"
                    class="input"
                    type="search"
                    role="combobox"
                    autocomplete="off"
                    spellcheck="false"
                    aria-autocomplete="list"
                    :aria-label="label"
                    :aria-expanded="expanded"
                    :aria-controls="listId"
                    :aria-activedescendant="expanded && active >= 0 ? optionId(active) : undefined"
                    :placeholder="placeholder ?? 'Search, or field:value'"
                    @input="typed"
                    @focus="load"
                    @blur="close"
                    @keydown.down.prevent="move(1)"
                    @keydown.up.prevent="move(-1)"
                    @keydown.enter="enter"
                    @keydown.tab="tab"
                    @keydown.esc="dismiss"
                />
                <div v-show="expanded" :id="listId" class="menu fb-list" role="listbox" :aria-label="`${label}: suggestions`">
                    <div v-for="(option, i) in options" :id="optionId(i)" :key="option.insert" role="option" tabindex="-1" :aria-selected="i === active" class="fb-option" :class="{ 'is-active': i === active }" @mousedown.prevent="choose(option)">
                        <span class="mono">{{ option.label }}</span><span v-if="option.detail" class="muted small fb-detail">{{ option.detail }}</span>
                    </div>
                </div>
            </div>
            <Segmented v-if="segments" v-model="segmentValue" :options="segments" :label="segmentLabel ?? 'Filter'" />
            <div ref="moreRoot" class="menu-wrap">
                <button ref="moreButton" type="button" class="filter-chip" aria-haspopup="dialog" :aria-expanded="moreOpen" @click="toggleMore">More <Icon name="chevron-down" size="sm" /></button>
                <div v-if="moreOpen" class="menu fb-pop" role="dialog" aria-label="More filters">
                    <p v-if="moreFields.length === 0" class="small muted fb-pad">No more fields to pick from. Type field:value instead.</p>
                    <fieldset v-for="field in moreFields" :key="field.name" class="fb-group">
                        <legend class="small muted">{{ humanise(field.name) }}</legend>
                        <div class="fb-values">
                            <button v-for="value in field.values" :key="value" type="button" class="fb-value" :aria-pressed="isOn(field.name, value)" :title="`${field.name}:${value}`" @click="pick(field.name, value)">{{ value }}</button>
                        </div>
                    </fieldset>
                </div>
            </div>
            <div ref="helpRoot" class="menu-wrap">
                <button ref="helpButton" type="button" class="btn btn--ghost btn--icon" aria-haspopup="dialog" :aria-expanded="helpOpen" aria-label="Filter fields" title="Filter fields" @click="toggleHelp">?</button>
                <div v-if="helpOpen" class="menu menu--end fb-pop fb-help" role="dialog" aria-label="Filter fields">
                    <p class="small fb-pad">
                        Words search the text. <span class="mono">field:value</span> narrows, <span class="mono">-field:value</span> excludes, quotes keep spaces. Fields marked with ≥ take <span class="mono">&gt;=</span>, <span class="mono">&lt;</span> and <span class="mono">a..b</span>.
                    </p>
                    <dl class="fb-fields">
                        <template v-for="field in fields" :key="field.name">
                            <dt><button type="button" class="link-btn mono" :aria-label="`Add ${field.name}:`" @click="insertField(field.name)">{{ field.name }}:</button><span v-if="field.compares" class="muted" title="Takes comparisons"> ≥</span></dt>
                            <dd class="small muted">{{ field.values.length > 0 ? field.values.slice(0, 10).join(', ') + (field.values.length > 10 ? ', …' : '') : field.hint }}</dd>
                        </template>
                    </dl>
                </div>
            </div>
            <slot />
        </form>
        <fieldset v-if="chips.length > 0" class="row row--wrap gap-6 fb-chips">
            <legend class="sr">Applied filters</legend>
            <FilterChip v-for="chip in chips" :key="`${chip.index}:${serialiseTerm(chip.term)}`" class="mono" :label="serialiseTerm(chip.term)" @remove="remove(chip.index)" />
            <button type="button" class="link-btn small" @click="clearAll">Clear filters</button>
        </fieldset>
        <p v-if="error" class="small text-bad fb-error" role="alert">{{ error }}</p>
    </div>
</template>

<style scoped>
.fb-toolbar { margin-bottom: 0; }
.fb-search { position: relative; }
.fb-list { top: calc(100% + 4px); left: 0; right: 0; margin: 0; max-height: 280px; overflow: auto; }
.fb-option { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding: 7px 10px; border-radius: 4px; cursor: pointer; font-size: var(--t-sm); }
.fb-option.is-active, .fb-option:hover { background: var(--accent-soft); }
.fb-detail { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.fb-pop { top: calc(100% + 4px); width: 360px; max-height: 420px; overflow: auto; padding: 8px; }
.fb-help { width: 420px; }
.fb-pad { margin: 0 0 8px; padding: 0 4px; max-width: 70ch; }
.fb-group { border: 0; margin: 0; min-width: 0; display: flex; flex-direction: column; gap: 4px; padding: 6px 4px; }
.fb-values { display: flex; flex-wrap: wrap; gap: 4px; }
.menu .fb-value { display: inline-flex; width: auto; padding: 3px 8px; border: 1px solid var(--line); border-radius: var(--r-sm); font: 400 var(--t-xs)/1.4 var(--mono, monospace); color: var(--text-2); }
.menu .fb-value[aria-pressed='true'] { border-color: var(--accent-line); background: var(--accent-soft); color: var(--accent-text); }
.fb-fields { display: grid; grid-template-columns: max-content 1fr; gap: 4px 12px; margin: 0; padding: 0 4px; }
.fb-fields dt { white-space: nowrap; }
.fb-fields dd { margin: 0; overflow-wrap: anywhere; }
.menu .fb-fields .link-btn { display: inline; width: auto; padding: 0; }
.fb-chips { border: 0; padding: 0; margin: 8px 0 0; min-width: 0; }
.fb-group legend { padding: 0; margin-bottom: 4px; }
.fb-error { margin: 8px 0 0; }
</style>
