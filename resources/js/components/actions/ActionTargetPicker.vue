<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import Combobox, { type ComboOption } from '@/components/ui/Combobox.vue';
import Icon from '@/components/ui/Icon.vue';
import { api } from '@/lib/api';
import { type ActionRelation, addTarget, relationHint, relationLabel, type TargetDraft, targetKey, targetKinds } from './actions';

/**
 * Picks what an action mitigates or remediates: Observations of the Incident and Reference Data (Vulnerabilities,
 * Attack Patterns) by code or name search. Only the code goes to the server, so a typo cannot be submitted.
 */
const props = defineProps<{ incident: string; id: string; errors: Map<number, string>; describedBy?: string | undefined }>();
const targets = defineModel<TargetDraft[]>({ required: true });

const relation = ref<ActionRelation>('remediates');
const typed = ref('');
const observations = ref<App.Data.ObservationData[] | null>(null);
const reference = ref<App.Data.ReferenceItemData[]>([]);
let timer: ReturnType<typeof setTimeout> | undefined;
let latest = 0;

async function loadObservations(): Promise<void> {
    if (observations.value !== null) {
        return;
    }
    observations.value = [];
    try {
        observations.value = await api.get<App.Data.ObservationData[]>(`/api/incidents/${props.incident}/observations`);
    } catch {
        observations.value = null;
    }
}

async function searchReference(text: string): Promise<void> {
    const ticket = ++latest;
    const found: App.Data.ReferenceItemData[] = [];
    try {
        for (const kind of targetKinds[relation.value].reference) {
            const page = await api.get<App.Data.ReferenceListData>(`/api/reference-data?kind=${kind}&q=${encodeURIComponent(text)}&limit=5`);
            found.push(...page.items);
        }
    } catch {
    }
    if (ticket === latest) {
        reference.value = found;
    }
}

function search(text: string): void {
    void loadObservations();
    clearTimeout(timer);
    if (text.trim().length < 2) {
        reference.value = [];
        return;
    }
    timer = setTimeout(() => void searchReference(text.trim()), 200);
}

onBeforeUnmount(() => clearTimeout(timer));

interface Candidate {
    code: string;
    name: string;
}

const candidates = computed<Candidate[]>(() => {
    const needle = typed.value.trim().toLowerCase();
    const kinds = targetKinds[relation.value].observation;
    const own = (observations.value ?? [])
        .filter((o) => o.merged_into === null && kinds.includes(o.kind) && (needle === '' || `${o.code} ${o.name}`.toLowerCase().includes(needle)))
        .map((o) => ({ code: o.code, name: o.name }));
    const ref = reference.value.map((r) => ({ code: r.external_id ?? r.code, name: r.name }));
    return [...own.slice(0, 8), ...ref].filter((c) => !targets.value.some((t) => targetKey(t) === targetKey({ relation: relation.value, code: c.code })));
});

const options = computed<ComboOption[]>(() => candidates.value.map((c) => ({ value: c.code, label: c.name })));

function update(value: string): void {
    const exact = candidates.value.find((c) => c.code.toLowerCase() === value.trim().toLowerCase());
    if (exact !== undefined) {
        targets.value = addTarget(targets.value, { relation: relation.value, code: exact.code, name: exact.name });
        typed.value = '';
        return;
    }
    typed.value = value;
}

function remove(target: TargetDraft): void {
    targets.value = targets.value.filter((t) => targetKey(t) !== targetKey(target));
}
</script>

<template>
    <div class="picker">
        <ul v-if="targets.length > 0" class="picker-chips" aria-label="Targets">
            <li v-for="(t, index) in targets" :key="targetKey(t)">
                <span class="chip" :class="{ 'is-invalid': errors.has(index) }">
                    <span class="muted">{{ relationLabel[t.relation] }}</span><span class="code">{{ t.code }}</span><span v-if="t.name" class="muted">{{ t.name }}</span>
                    <button type="button" class="chip-x" :aria-label="`Remove ${t.code}`" @click="remove(t)"><Icon name="x" /></button>
                </span>
                <span v-if="errors.has(index)" class="error-text" role="alert">{{ errors.get(index) }}</span>
            </li>
        </ul>
        <div class="picker-add">
            <select v-model="relation" class="select" aria-label="Relation of the next target" @change="search(typed)">
                <option v-for="(label, value) in relationLabel" :key="value" :value="value">{{ label }}</option>
            </select>
            <Combobox
                :id="id"
                :model-value="typed"
                label="Targets"
                :options="options"
                :described-by="describedBy"
                placeholder="Search Hosts, User Accounts, Exposures, Vulnerabilities by code or name"
                @update:model-value="update"
                @search="search"
            />
        </div>
        <span class="hint">{{ relationHint[relation] }}</span>
    </div>
</template>

<style scoped>
.picker { display: flex; flex-direction: column; gap: 8px; }
.picker-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.picker-chips li { display: flex; flex-direction: column; gap: 2px; }
.picker-add { display: grid; grid-template-columns: 150px minmax(0, 1fr); gap: 8px; }
.chip { display: inline-flex; align-items: center; gap: 8px; min-height: 28px; padding: 0 4px 0 8px; border: 1px solid var(--line); border-radius: var(--r-sm); background: var(--panel-2); font-size: var(--t-sm); }
.chip.is-invalid { border-color: var(--bad, currentColor); }
.chip-x { display: inline-grid; place-items: center; width: 20px; height: 20px; border: 0; border-radius: 4px; background: transparent; color: var(--text-3); cursor: pointer; }
.chip-x:hover { background: var(--hover); color: var(--text); }
@media (max-width: 560px) { .picker-add { grid-template-columns: 1fr; } }
</style>
