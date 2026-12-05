<script setup lang="ts">
import { computed, ref } from 'vue';
import Combobox, { type ComboOption } from '@/components/ui/Combobox.vue';
import Icon from '@/components/ui/Icon.vue';

/** Picks one Observation by code or name from already-loaded choices; the model is the code, so a typo cannot reach the server. */
const props = defineProps<{
    id: string;
    choices: readonly App.Data.ObservationChoiceData[];
    label: string;
    optional?: boolean | undefined;
    describedBy?: string | undefined;
    invalid?: boolean | undefined;
}>();
const code = defineModel<string>({ required: true });

const typed = ref('');
const chosen = computed(() => props.choices.find((c) => c.code === code.value));

const options = computed<ComboOption[]>(() => {
    const needle = typed.value.trim().toLowerCase();
    return props.choices
        .filter((c) => needle === '' || `${c.code} ${c.name}`.toLowerCase().includes(needle))
        .slice(0, 10)
        .map((c) => ({ value: c.code, label: c.name }));
});

function update(value: string): void {
    if (props.choices.some((c) => c.code === value)) {
        code.value = value;
        typed.value = '';
        return;
    }
    typed.value = value;
}
</script>

<template>
    <div v-if="code !== ''" class="chip">
        <span class="code">{{ code }}</span><span v-if="chosen" class="muted chip-name">{{ chosen.name }}</span>
        <button :id="id" type="button" class="chip-x" :aria-label="`Clear ${label}`" @click="code = ''"><Icon name="x" /></button>
    </div>
    <Combobox
        v-else
        :id="id"
        :model-value="typed"
        :label="label"
        :options="options"
        :described-by="describedBy"
        :invalid="invalid"
        :optional="optional"
        placeholder="Search by code or name"
        @update:model-value="update"
    />
</template>

<style scoped>
.chip { display: flex; align-items: center; gap: 8px; min-height: 36px; padding: 0 4px 0 10px; border: 1px solid var(--line); border-radius: var(--r-sm); background: var(--panel-2); font-size: var(--t-sm); }
.chip-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.chip-x { margin-left: auto; display: inline-grid; place-items: center; width: 28px; height: 28px; border: 0; border-radius: 4px; background: transparent; color: var(--text-3); cursor: pointer; }
.chip-x:hover { background: var(--hover); color: var(--text); }
</style>
