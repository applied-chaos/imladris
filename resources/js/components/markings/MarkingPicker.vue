<script setup lang="ts">
import { useId } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import { loosens, type MarkingKind, optionsFor } from './markings';

const model = defineModel<string>({ required: true });
const props = defineProps<{
    kind: MarkingKind;
    /** The marking now; options looser than it are locked unless `mayLoosen`. */
    current?: string | undefined;
    mayLoosen?: boolean;
    /** Marks the option that matches this as the Incident default (new records and Incidents). */
    defaultValue?: string | undefined;
}>();
const name = useId();

function locked(value: string): boolean {
    return props.current !== undefined && props.mayLoosen !== true && loosens(props.kind, props.current, value);
}

function note(value: string, hint: string): string {
    if (props.current === value) {
        return `Current. ${hint}`;
    }
    if (props.defaultValue === value) {
        return `Incident default. ${hint}`;
    }
    return hint;
}
</script>

<template>
    <fieldset class="marking-picker stack stack--sm">
        <legend class="label">{{ kind }}</legend>
        <label v-for="option in optionsFor(kind)" :key="option.value" class="choice" :class="{ 'is-checked': model === option.value, 'is-disabled': locked(option.value) }">
            <input v-model="model" type="radio" :name="name" :value="option.value" :disabled="locked(option.value)" />
            <div>
                <b><MarkingBadge :kind="kind" :value="option.value" /></b>
                <span v-if="locked(option.value)"><Icon name="lock" size="sm" /> Only a Lead can loosen a marking</span>
                <span v-else>{{ note(option.value, option.hint) }}</span>
            </div>
        </label>
    </fieldset>
</template>

<style scoped>
.marking-picker {
    border: 0;
    padding: 0;
    margin: 0;
}
.marking-picker legend {
    padding: 0;
    margin-bottom: 8px;
}
</style>
