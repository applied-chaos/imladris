<script setup lang="ts">
import { useId } from 'vue';
import Choice from '@/components/ui/Choice.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import Term from '@/components/ui/Term.vue';
import { loosens, type MarkingKind, optionsFor, type Pap, type Tlp } from './markings';

const model = defineModel<Tlp | Pap>({ required: true });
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
    <fieldset class="marking-picker plain stack stack--sm">
        <legend class="label"><Term :term="kind" /></legend>
        <Choice v-for="option in optionsFor(kind)" :key="option.value" v-model="model" :name="name" :value="option.value" :disabled="locked(option.value)">
            <template #title><MarkingBadge :kind="kind" :value="option.value" /></template>
            <template v-if="locked(option.value)"><Icon name="lock" size="sm" /> Only a Lead can loosen a marking</template>
            <template v-else>{{ note(option.value, option.hint) }}</template>
        </Choice>
    </fieldset>
</template>

<style scoped>
.plain legend {
    padding: 0;
    margin-bottom: 8px;
}
</style>
