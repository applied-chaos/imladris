<script setup lang="ts">
import Field from '@/components/ui/Field.vue';
import { type FieldSpec, kindFields } from './kinds';

export type Values = Record<string, string | string[]>;

const values = defineModel<Values>({ required: true });
const props = defineProps<{
    kind: App.Observations.Kind;
    choices: App.Data.ObservationChoiceData[];
    errors?: Record<string, string[]> | undefined;
    skip?: readonly string[];
}>();

const fields = (): FieldSpec[] => kindFields[props.kind].filter((field) => !(props.skip ?? []).includes(field.name));
const filled = (name: string): boolean => {
    const value = values.value[name];
    return Array.isArray(value) ? value.length > 0 : (value ?? '') !== '';
};
const groups = (): { more: boolean; open: boolean; specs: FieldSpec[] }[] => {
    const specs = fields();
    const more = specs.filter((spec) => spec.more);
    return [
        { more: false, open: true, specs: specs.filter((spec) => !spec.more) },
        ...(more.length > 0 ? [{ more: true, open: more.some((spec) => filled(spec.name) || error(spec.name) !== undefined), specs: more }] : []),
    ];
};
const error = (name: string): string | undefined => props.errors?.[name]?.[0];
const refs = (spec: FieldSpec): App.Data.ObservationChoiceData[] => props.choices.filter((choice) => spec.ref?.includes(choice.kind));
const text = (name: string): string => {
    const value = values.value[name];
    return Array.isArray(value) ? value.join(', ') : (value ?? '');
};
function set(name: string, value: string): void {
    values.value = { ...values.value, [name]: value };
}
function toggle(name: string, option: string): void {
    const current = values.value[name];
    const list = Array.isArray(current) ? current : [];
    values.value = { ...values.value, [name]: list.includes(option) ? list.filter((item) => item !== option) : [...list, option] };
}
const has = (name: string, option: string): boolean => {
    const value = values.value[name];
    return Array.isArray(value) && value.includes(option);
};
</script>

<template>
    <div class="stack stack--sm">
      <component :is="group.more ? 'details' : 'div'" v-for="group in groups()" :key="group.more ? `${kind}-more` : 'main'" :open="group.more ? group.open : undefined" :class="group.more ? 'more' : ''">
        <summary v-if="group.more" class="small muted more-summary">More fields</summary>
        <div class="form-grid" :class="{ 'mt-8': group.more }">
        <template v-for="spec in group.specs" :key="spec.name">
            <fieldset v-if="spec.type === 'tags'" class="field full plain">
                <legend class="label">{{ spec.label }} <span class="opt">optional</span></legend>
                <div class="row row--wrap">
                    <label v-for="option in spec.options" :key="option" class="row small gap-6">
                        <input type="checkbox" :checked="has(spec.name, option)" @change="toggle(spec.name, option)" />{{ option }}
                    </label>
                </div>
                <span v-if="error(spec.name)" class="error-text">{{ error(spec.name) }}</span>
            </fieldset>
            <div v-else :class="[{ full: spec.full }, 'contents']">
                <Field v-slot="{ id, describedBy, invalid }" :label="spec.label" :hint="spec.hint ?? ''" :error="error(spec.name)" :optional="!spec.required" :class="{ full: spec.full }">
                    <select v-if="spec.type === 'select'" :id="id" class="select" :class="{ 'is-invalid': invalid }" :value="text(spec.name)" :required="spec.required" :aria-describedby="describedBy" :aria-invalid="invalid" @change="set(spec.name, ($event.target as HTMLSelectElement).value)">
                        <option value="">{{ spec.required ? 'Choose' : 'None' }}</option>
                        <option v-for="option in spec.options" :key="option" :value="option">{{ option }}</option>
                    </select>
                    <select v-else-if="spec.type === 'ref'" :id="id" class="select" :class="{ 'is-invalid': invalid }" :value="text(spec.name)" :required="spec.required" :aria-describedby="describedBy" :aria-invalid="invalid" @change="set(spec.name, ($event.target as HTMLSelectElement).value)">
                        <option value="">{{ spec.required ? 'Choose' : 'None' }}</option>
                        <option v-for="choice in refs(spec)" :key="choice.code" :value="choice.code">{{ choice.code }} {{ choice.name }}</option>
                    </select>
                    <textarea v-else-if="spec.type === 'textarea'" :id="id" class="textarea" rows="3" :class="{ 'is-invalid': invalid }" :value="text(spec.name)" :aria-describedby="describedBy" :aria-invalid="invalid" @input="set(spec.name, ($event.target as HTMLTextAreaElement).value)"></textarea>
                    <input v-else :id="id" class="input" :class="{ 'is-invalid': invalid, mono: spec.type === 'instant', 'input--time': spec.type === 'instant', 'input--num': spec.type === 'number' }" :type="spec.type === 'number' ? 'number' : 'text'" :value="text(spec.name)" :required="spec.required" :aria-describedby="describedBy" :aria-invalid="invalid" @input="set(spec.name, ($event.target as HTMLInputElement).value)" />
                </Field>
            </div>
        </template>
        </div>
      </component>
    </div>
</template>

<style scoped>
.more-summary { cursor: pointer; }
</style>
