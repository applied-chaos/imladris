<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watchEffect } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import { toast } from '@/components/ui/toast';
import { api } from '@/lib/api';
import { bulkFailure, categoryBody, codesTarget, emptySelection, resultMessage, type Selection, tagBody } from '@/lib/bulk';
import { categoryUrl } from '@/lib/categories';
import { TAG_COLOURS } from '@/lib/tags';
import { useBulkTags } from '@/lib/useBulkTags';

const props = defineProps<{ incident: string; selection: Selection; categorySubject: 'event' | null }>();
const emit = defineEmits<{ 'update:selection': [selection: Selection] }>();

const count = computed(() => props.selection.codes.size);
const { tag, colour, available, listId, known, validName } = useBulkTags(props.incident);
const categories = ref<App.Data.CategoryData[]>([]);
const category = ref('');
const busy = ref(false);
const base = computed(() => `/api/incidents/${props.incident}/bulk`);

watchEffect(async () => {
    categories.value = [];
    if (props.categorySubject === null) {
        return;
    }
    try {
        categories.value = (await api.get<App.Data.CategoryData[]>(categoryUrl(props.categorySubject, null))).filter((c) => !c.retired);
    } catch {
        categories.value = [];
    }
});

async function run(path: string, body: unknown): Promise<void> {
    busy.value = true;
    try {
        const result = await api.post<App.Data.BulkResultData>(`${base.value}/${path}`, body);
        toast(resultMessage(result));
        emit('update:selection', emptySelection);
        tag.value = '';
        category.value = '';
        router.reload();
    } catch (error) {
        toast(bulkFailure(error), 'bad');
    } finally {
        busy.value = false;
    }
}

function tagAction(action: 'add' | 'remove'): void {
    const name = validName();
    if (name !== null) {
        void run('tags', tagBody(codesTarget(props.selection), action, name, known.value ? null : colour.value));
    }
}

function setCategory(clear: boolean): void {
    void run('category', categoryBody(codesTarget(props.selection), clear ? null : category.value));
}
</script>

<template>
    <div v-if="count > 0" class="toolbar">
        <b class="small">{{ count }} selected</b>
        <input v-model="tag" class="input" type="text" :list="listId" placeholder="Tag name" aria-label="Tag name" />
        <datalist :id="listId"><option v-for="t in available" :key="t.name" :value="t.name" /></datalist>
        <select v-if="!known && tag.trim() !== ''" v-model="colour" class="select sel-140" aria-label="New Tag colour">
            <option :value="null">No colour</option><option v-for="c in TAG_COLOURS" :key="c" :value="c">{{ c }}</option>
        </select>
        <Btn size="sm" :disabled="busy" @click="tagAction('add')">Add tag</Btn>
        <Btn size="sm" :disabled="busy" @click="tagAction('remove')">Remove tag</Btn>
        <template v-if="categorySubject !== null">
            <select v-model="category" class="select sel-140" aria-label="Category" :disabled="categories.length === 0">
                <option value="">{{ categories.length === 0 ? 'No Categories' : 'Category' }}</option>
                <option v-for="c in categories" :key="c.id" :value="c.name">{{ c.name }}</option>
            </select>
            <Btn size="sm" :disabled="busy || category === ''" @click="setCategory(false)">Set category</Btn>
            <Btn size="sm" :disabled="busy" @click="setCategory(true)">Clear category</Btn>
        </template>
    </div>
</template>
