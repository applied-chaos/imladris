<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import { api } from '@/lib/api';
import { useDismiss } from '@/lib/dismiss';
import { errorMessage } from '@/lib/format';
import { groupHits, stepIndex } from './search';

/** Top-bar search over one Incident (`GET /api/incidents/{code}/search`); without an Incident there is nothing to search. */
const props = defineProps<{ incident: string | null }>();

const query = ref('');
const hits = ref<App.Data.SearchHitData[]>([]);
const open = ref(false);
const failure = ref<string | null>(null);
const active = ref(-1);
const root = ref<HTMLElement | null>(null);
const input = ref<HTMLInputElement | null>(null);
useDismiss(root, open, () => input.value);

const groups = computed(() => groupHits(hits.value));
let timer: ReturnType<typeof setTimeout> | null = null;
let ticket = 0;

async function run(text: string): Promise<void> {
    const mine = ++ticket;
    try {
        const found = await api.get<App.Data.SearchResultsData>(`/api/incidents/${props.incident}/search?q=${encodeURIComponent(text)}`);
        if (mine === ticket) {
            hits.value = found.hits;
            failure.value = null;
        }
    } catch (error) {
        if (mine === ticket) {
            hits.value = [];
            failure.value = errorMessage(error);
        }
    }
}

watch(query, (text) => {
    if (timer !== null) {
        clearTimeout(timer);
    }
    active.value = -1;
    if (props.incident === null || text.trim() === '') {
        ticket += 1;
        hits.value = [];
        open.value = false;
        return;
    }
    open.value = true;
    timer = setTimeout(() => void run(text.trim()), 200);
});

function go(hit: App.Data.SearchHitData | undefined): void {
    if (hit === undefined) {
        return;
    }
    open.value = false;
    query.value = '';
    router.visit(hit.path);
}

function onKey(event: KeyboardEvent): void {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        active.value = stepIndex(active.value, hits.value.length, event.key === 'ArrowDown' ? 1 : -1);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        go(hits.value[active.value === -1 ? 0 : active.value]);
    }
}

function indexOf(hit: App.Data.SearchHitData): number {
    return hits.value.indexOf(hit);
}
</script>

<template>
    <div ref="root" class="menu-wrap top-search-wrap">
        <label class="top-search">
            <Icon name="search" />
            <input
                ref="input"
                v-model="query"
                type="search"
                :placeholder="incident === null ? 'Search (choose an Incident first)' : 'Search codes, hashes, addresses'"
                :disabled="incident === null"
                aria-label="Search"
                role="combobox"
                aria-controls="top-search-results"
                aria-autocomplete="list"
                :aria-expanded="open"
                @keydown="onKey"
            />
            <kbd aria-hidden="true">/</kbd>
        </label>
        <div v-if="open" id="top-search-results" class="menu top-search-results" role="listbox" aria-label="Search results">
            <p v-if="failure" class="small text-bad pad-8">{{ failure }}</p>
            <p v-else-if="hits.length === 0" class="small muted pad-8">No matches.</p>
            <template v-for="group in groups" :key="group.kind">
                <div class="menu-group small muted">{{ group.label }}</div>
                <a
                    v-for="hit in group.hits"
                    :key="`${hit.kind}-${hit.code}`"
                    role="option"
                    :href="hit.path"
                    :class="{ 'is-active': indexOf(hit) === active }"
                    :aria-selected="indexOf(hit) === active"
                    @click.prevent="go(hit)"
                ><span class="mono">{{ hit.code }}</span> <span class="muted">{{ hit.title }}</span></a>
            </template>
        </div>
    </div>
</template>
