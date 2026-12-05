<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import Combobox, { type ComboOption } from '@/components/ui/Combobox.vue';
import Icon from '@/components/ui/Icon.vue';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';

/** The model is the code. */
const props = defineProps<{
    id: string;
    kind: App.ReferenceData.RefKind;
    label: string;
    describedBy?: string | undefined;
    invalid?: boolean | undefined;
}>();
const code = defineModel<string>({ required: true });

const typed = ref('');
const found = ref<App.Data.ReferenceItemData[]>([]);
const chosen = ref<App.Data.ReferenceItemData | null>(null);
const failure = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;

const options = (): ComboOption[] => found.value.map((item) => ({ value: item.code, label: `${item.name}${item.external_id ? ` (${item.external_id})` : ''}` }));

async function lookup(text: string): Promise<void> {
    const ticket = ++latest;
    try {
        const params = new URLSearchParams({ kind: props.kind, limit: '10' });
        if (text.trim() !== '') {
            params.set('q', text.trim());
        }
        const result = await api.get<App.Data.ReferenceListData>(`/api/reference-data?${params.toString()}`);
        if (ticket === latest) {
            found.value = result.items;
            failure.value = '';
        }
    } catch (error) {
        failure.value = errorMessage(error);
    }
}

function update(value: string): void {
    const hit = found.value.find((item) => item.code === value);
    if (hit !== undefined) {
        chosen.value = hit;
        code.value = hit.code;
        typed.value = '';
        return;
    }
    typed.value = value;
}

function search(text: string): void {
    clearTimeout(timer);
    timer = setTimeout(() => void lookup(text), 200);
}

watch(() => props.kind, () => {
    code.value = '';
    chosen.value = null;
    typed.value = '';
    found.value = [];
});
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div v-if="code !== ''" class="chip">
        <span class="code">{{ code }}</span><span v-if="chosen" class="muted chip-name">{{ chosen.name }}</span>
        <button :id="id" type="button" class="chip-x" :aria-label="`Clear ${label}`" @click="code = ''; chosen = null"><Icon name="x" /></button>
    </div>
    <template v-else>
        <Combobox :id="id" :model-value="typed" :label="label" :options="options()" :described-by="describedBy" :invalid="invalid" placeholder="Search by code, name or alias" @update:model-value="update" @search="search" />
        <span v-if="failure" class="error-text" role="alert">{{ failure }}</span>
    </template>
</template>

<style scoped>
.chip { display: flex; align-items: center; gap: 8px; min-height: 36px; padding: 0 4px 0 10px; border: 1px solid var(--line); border-radius: var(--r-sm); background: var(--panel-2); font-size: var(--t-sm); }
.chip-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.chip-x { margin-left: auto; display: inline-grid; place-items: center; width: 28px; height: 28px; border: 0; border-radius: 4px; background: transparent; color: var(--text-3); cursor: pointer; }
.chip-x:hover { background: var(--hover); color: var(--text); }
</style>
