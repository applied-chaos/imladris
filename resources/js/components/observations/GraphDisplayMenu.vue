<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import { useDismiss } from '@/lib/dismiss';
import { kindIcon, kindLabel } from './kinds';

/** What the Graph draws: which kinds are shown, which Relationship types are fetched (none ticked is every type), and Verdicts on nodes. */
const props = defineProps<{ kinds: App.Observations.Kind[]; availableTypes: string[] }>();
const hiddenKinds = defineModel<Set<string>>('hiddenKinds', { required: true });
const types = defineModel<Set<string>>('types', { required: true });
const showVerdicts = defineModel<boolean>('showVerdicts', { required: true });

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
useDismiss(root, open, () => trigger.value);

const narrowed = computed(() => hiddenKinds.value.size + types.value.size + (showVerdicts.value ? 0 : 1));

async function toggle(): Promise<void> {
    open.value = !open.value;
    if (open.value) {
        await nextTick();
        panel.value?.querySelector<HTMLInputElement>('input')?.focus();
    }
}

function flip(set: Set<string>, value: string): Set<string> {
    const next = new Set(set);
    next.has(value) ? next.delete(value) : next.add(value);
    return next;
}
</script>

<template>
    <div ref="root" class="menu-wrap">
        <button ref="trigger" type="button" class="btn btn--sm" aria-haspopup="true" :aria-expanded="open" @click="toggle">Display{{ narrowed > 0 ? ` (${narrowed})` : '' }}</button>
        <div v-if="open" ref="panel" class="menu display">
            <fieldset>
                <legend>Kinds</legend>
                <label v-for="kind in props.kinds" :key="kind" class="opt">
                    <input type="checkbox" name="kind" :value="kind" :checked="!hiddenKinds.has(kind)" @change="hiddenKinds = flip(hiddenKinds, kind)" />
                    <Icon :name="kindIcon[kind]" size="sm" />{{ kindLabel[kind] }}
                </label>
            </fieldset>
            <fieldset v-if="props.availableTypes.length > 0">
                <legend>Relationship types</legend>
                <p class="hint">None ticked shows every type.</p>
                <label v-for="type in props.availableTypes" :key="type" class="opt">
                    <input type="checkbox" name="type" :value="type" :checked="types.has(type)" @change="types = flip(types, type)" />
                    <code>{{ type }}</code>
                </label>
            </fieldset>
            <fieldset>
                <legend class="sr">Nodes</legend>
                <label class="opt"><input v-model="showVerdicts" type="checkbox" name="verdicts" /> Show Verdicts</label>
            </fieldset>
        </div>
    </div>
</template>

<style scoped>
.display { min-width: 240px; max-height: 420px; overflow-y: auto; padding: 8px 12px; }
.display fieldset { border: 0; margin: 0; padding: 4px 0 8px; display: flex; flex-direction: column; gap: 2px; }
.display fieldset + fieldset { border-top: 1px solid var(--line); padding-top: 8px; }
.display legend { font-size: var(--t-xs); font-weight: 600; color: var(--text-2); padding: 0 0 4px; }
.display .hint { margin: 0 0 4px; font-size: var(--t-xs); color: var(--text-3); }
.display .opt { display: flex; align-items: center; gap: 8px; padding: 4px 0; font-size: var(--t-sm); color: var(--text); cursor: pointer; }
</style>
