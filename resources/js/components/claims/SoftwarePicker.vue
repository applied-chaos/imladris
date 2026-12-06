<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import Combobox, { type ComboOption } from '@/components/ui/Combobox.vue';
import Icon from '@/components/ui/Icon.vue';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';

/** The model is the code. */
defineProps<{ id: string; describedBy?: string | undefined; invalid?: boolean | undefined }>();
const codes = defineModel<string[]>({ required: true });

const typed = ref('');
const found = ref<App.Data.ReferenceItemData[]>([]);
const names = ref(new Map<string, string>());
const failure = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;

async function lookup(text: string): Promise<void> {
    const ticket = ++latest;
    const query = text.trim() === '' ? '' : `&q=${encodeURIComponent(text.trim())}`;
    try {
        const [malware, tools] = await Promise.all(
            (['malware', 'tool'] as const).map((kind) => api.get<App.Data.ReferenceListData>(`/api/reference-data?kind=${kind}&limit=6${query}`)),
        );
        if (ticket === latest) {
            found.value = [...(malware?.items ?? []), ...(tools?.items ?? [])];
            failure.value = '';
        }
    } catch (error) {
        failure.value = errorMessage(error);
    }
}

const options = (): ComboOption[] =>
    found.value.filter((item) => !codes.value.includes(item.code)).map((item) => ({ value: item.code, label: `${item.name}${item.external_id ? ` (${item.external_id})` : ''}` }));

function update(value: string): void {
    const hit = found.value.find((item) => item.code === value);
    if (hit !== undefined && !codes.value.includes(hit.code)) {
        names.value.set(hit.code, hit.name);
        codes.value = [...codes.value, hit.code];
        typed.value = '';
        return;
    }
    typed.value = value;
}

function search(text: string): void {
    clearTimeout(timer);
    timer = setTimeout(() => void lookup(text), 200);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="picker">
        <ul v-if="codes.length > 0" class="picker-chips" aria-label="Malware and Tools">
            <li v-for="code in codes" :key="code" class="chip">
                <span class="code">{{ code }}</span><span v-if="names.get(code)" class="muted">{{ names.get(code) }}</span>
                <button type="button" class="chip-x" :aria-label="`Remove ${code}`" @click="codes = codes.filter((c) => c !== code)"><Icon name="x" /></button>
            </li>
        </ul>
        <Combobox :id="id" :model-value="typed" label="Malware and Tools" optional :options="options()" :described-by="describedBy" :invalid="invalid" placeholder="Search by code, name or alias" @update:model-value="update" @search="search" />
        <span v-if="failure" class="error-text" role="alert">{{ failure }}</span>
    </div>
</template>

<style scoped>
.picker { display: flex; flex-direction: column; gap: 8px; }
.picker-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.chip { display: inline-flex; align-items: center; gap: 8px; height: 28px; padding: 0 4px 0 8px; border: 1px solid var(--line); border-radius: var(--r-sm); background: var(--panel-2); font-size: var(--t-sm); }
.chip-x { display: inline-grid; place-items: center; width: 20px; height: 20px; border: 0; border-radius: 4px; background: transparent; color: var(--text-3); cursor: pointer; }
.chip-x:hover { background: var(--hover); color: var(--text); }
</style>
