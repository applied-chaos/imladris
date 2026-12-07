<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { TAG_COLOURS, TAG_NAME_MAX, tagClass, tagNameError } from '@/lib/tags';
import TagChips from './TagChips.vue';

const props = defineProps<{ incident: string; url: string; tags: readonly App.Data.TagData[]; canWrite: boolean }>();
const emit = defineEmits<{ changed: [tags: App.Data.TagData[]] }>();

const current = ref<App.Data.TagData[]>([...props.tags]);
watch(
    () => props.tags,
    (next) => {
        current.value = [...next];
    },
);

const text = ref('');
const colour = ref<App.Tags.TagColour | null>(null);
const available = ref<App.Data.TagData[] | null>(null);
const error = ref('');
const busy = ref(false);
const adding = ref(false);
const input = ref<HTMLInputElement | null>(null);
const listId = `tag-options-${Math.random().toString(36).slice(2, 8)}`;

const name = computed(() => text.value.trim());
const known = computed(() => available.value?.find((tag) => tag.name === name.value) ?? null);
const suggestions = computed(() => (available.value ?? []).filter((tag) => !current.value.some((own) => own.name === tag.name)));
const creating = computed(() => name.value !== '' && known.value === null && tagNameError(name.value) === null);

async function loadAvailable(): Promise<void> {
    if (available.value !== null) {
        return;
    }
    try {
        available.value = await api.get<App.Data.TagData[]>(`/api/incidents/${props.incident}/tags`);
    } catch (failure) {
        toast(errorMessage(failure), 'bad');
    }
}

async function write(run: () => Promise<App.Data.TagData[]>): Promise<boolean> {
    busy.value = true;
    try {
        current.value = await run();
        emit('changed', current.value);
        available.value = null;
        return true;
    } catch (failure) {
        error.value = failure instanceof ApiError && failure.status === 422 ? (Object.values(failure.errors)[0]?.[0] ?? failure.message) : errorMessage(failure);
        return false;
    } finally {
        busy.value = false;
    }
}

async function startAdding(): Promise<void> {
    adding.value = true;
    await nextTick();
    input.value?.focus();
}

function stopAdding(): void {
    adding.value = false;
    text.value = '';
    colour.value = null;
    error.value = '';
}

async function add(): Promise<void> {
    error.value = tagNameError(name.value) ?? '';
    if (error.value !== '' || current.value.some((tag) => tag.name === name.value)) {
        return;
    }
    const body = known.value === null && colour.value !== null ? { name: name.value, color: colour.value } : { name: name.value };
    if (await write(() => api.post<App.Data.TagData[]>(props.url, body))) {
        stopAdding();
    }
}

async function remove(tag: App.Data.TagData): Promise<void> {
    error.value = '';
    await write(() => api.delete<App.Data.TagData[]>(`${props.url}/${encodeURIComponent(tag.name)}`, (raw) => raw as App.Data.TagData[]));
}
</script>

<template>
    <div class="tag-editor">
        <TagChips v-if="!canWrite" :tags="current" />
        <span v-else class="tag-chips">
            <span v-for="tag in current" :key="tag.name" class="tag-chip" :class="tagClass(tag.color)">
                {{ tag.name }}
                <button type="button" class="tag-remove" :disabled="busy" :aria-label="`Remove Tag ${tag.name}`" @click="remove(tag)">&times;</button>
            </span>
            <button v-if="!adding" type="button" class="tag-chip tag-chip--add" aria-label="Add a Tag" @click="startAdding">+ Tag</button>
        </span>
        <form v-if="canWrite && adding" class="tag-add" @submit.prevent="add" @keydown.esc.stop.prevent="stopAdding">
            <input
                ref="input"
                v-model="text"
                class="input tag-input"
                type="text"
                :list="listId"
                :maxlength="TAG_NAME_MAX"
                autocomplete="off"
                aria-label="Add a Tag"
                placeholder="Add Tag"
                :aria-invalid="error !== ''"
                @focus="loadAvailable"
            />
            <datalist :id="listId">
                <option v-for="tag in suggestions" :key="tag.name" :value="tag.name" />
            </datalist>
            <fieldset v-if="creating" class="plain tag-colours" aria-label="Colour of the new Tag">
                <button type="button" class="tag-swatch tag-swatch--none" :aria-pressed="colour === null" aria-label="No colour" @click="colour = null"></button>
                <button v-for="c in TAG_COLOURS" :key="c" type="button" class="tag-swatch" :class="`tag-${c}`" :aria-pressed="colour === c" :aria-label="c" @click="colour = c"></button>
            </fieldset>
            <Btn size="sm" type="submit" :disabled="busy || name === ''">{{ creating ? 'Create and add' : 'Add' }}</Btn>
            <Btn size="sm" variant="ghost" type="button" @click="stopAdding">Cancel</Btn>
        </form>
        <p v-if="error" class="hint text-bad" role="alert">{{ error }}</p>
    </div>
</template>
