<script setup lang="ts">
import { computed, ref } from 'vue';
import Combobox, { type ComboOption } from '@/components/ui/Combobox.vue';
import { api } from '@/lib/api';

/** Picks Observations of one Incident as removable chips; the codes go to the model, so a typo cannot reach the server. `aliases` adds searchable text per code. */
const props = defineProps<{ incident: string; id: string; describedBy?: string | undefined; invalid?: boolean | undefined; kinds?: readonly App.Observations.Kind[] | undefined; max?: number | undefined; aliases?: ReadonlyMap<string, string> | undefined }>();
const codes = defineModel<string[]>({ required: true });

const all = ref<App.Data.ObservationData[] | null>(null);
const typed = ref('');
const names = computed(() => new Map((all.value ?? []).map((o) => [o.code, o.name])));

async function load(): Promise<void> {
    if (all.value !== null) {
        return;
    }
    all.value = [];
    try {
        all.value = await api.get<App.Data.ObservationData[]>(`/api/incidents/${props.incident}/observations`);
    } catch {
        all.value = null;
    }
}

const options = computed<ComboOption[]>(() => {
    const needle = typed.value.trim().toLowerCase();
    return (all.value ?? [])
        .filter((o) => (props.kinds === undefined || props.kinds.includes(o.kind)) && !codes.value.includes(o.code) && (needle === '' || `${o.code} ${o.name} ${props.aliases?.get(o.code) ?? ''}`.toLowerCase().includes(needle)))
        .slice(0, 10)
        .map((o) => ({ value: o.code, label: o.name }));
});

function update(value: string): void {
    const exact = (all.value ?? []).find((o) => o.code === value && (props.kinds === undefined || props.kinds.includes(o.kind)));
    if (exact !== undefined && !codes.value.includes(exact.code)) {
        codes.value = props.max === 1 ? [exact.code] : [...codes.value, exact.code];
        typed.value = '';
        return;
    }
    typed.value = value;
}

function remove(code: string): void {
    codes.value = codes.value.filter((c) => c !== code);
}
</script>

<template>
    <div class="picker">
        <ul v-if="codes.length > 0" class="picker-chips" aria-label="Linked Observations">
            <li v-for="code in codes" :key="code" class="chip">
                <span class="code">{{ code }}</span><span v-if="names.get(code)" class="muted">{{ names.get(code) }}</span>
                <button type="button" class="chip-x" :aria-label="`Remove ${code}`" @click="remove(code)"><Icon name="x" /></button>
            </li>
        </ul>
        <Combobox
            :id="id"
            :model-value="typed"
            label="Observations"
            optional
            :options="options"
            :described-by="describedBy"
            :invalid="invalid"
            placeholder="Search Observations by code or name"
            @update:model-value="update"
            @search="load"
        />
    </div>
</template>

<style scoped>
.picker { display: flex; flex-direction: column; gap: 8px; }
.picker-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.chip { display: inline-flex; align-items: center; gap: 8px; height: 28px; padding: 0 4px 0 8px; border: 1px solid var(--line); border-radius: var(--r-sm); background: var(--panel-2); font-size: var(--t-sm); }
.chip-x { display: inline-grid; place-items: center; width: 20px; height: 20px; border: 0; border-radius: 4px; background: transparent; color: var(--text-3); cursor: pointer; }
.chip-x:hover { background: var(--hover); color: var(--text); }
</style>
