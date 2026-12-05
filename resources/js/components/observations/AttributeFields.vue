<script setup lang="ts">
import { reactive } from 'vue';
import Combobox, { type ComboOption } from '@/components/ui/Combobox.vue';
import Field from '@/components/ui/Field.vue';
import { type FieldSpec, kindFields } from './kinds';
import RecordPicker from './RecordPicker.vue';

export type Values = Record<string, string | string[]>;

const values = defineModel<Values>({ required: true });
const props = defineProps<{
    kind: App.Observations.Kind;
    choices: App.Data.ObservationChoiceData[];
    errors?: Record<string, string[]> | undefined;
    skip?: readonly string[];
}>();

const fields = (): FieldSpec[] => kindFields[props.kind].filter((field) => !(props.skip ?? []).includes(field.name));
const groups = (): { advanced: boolean; fields: FieldSpec[] }[] => {
    const all = fields();
    const primary = all.filter((field) => !field.advanced);
    const more = all.filter((field) => field.advanced);
    return more.length === 0 ? [{ advanced: false, fields: primary }] : [{ advanced: false, fields: primary }, { advanced: true, fields: more }];
};
const needsOpen = (more: FieldSpec[]): boolean => more.some((field) => error(field.name) !== undefined || text(field.name) !== '');
// Same wording Laravel gives the rules in app/Observations/Kinds (required, 64-hex regex), so blur and submit read alike.
const blurred = reactive<Record<string, string>>({});
const error = (name: string): string | undefined => props.errors?.[name]?.[0] ?? blurred[name];
function check(spec: FieldSpec): void {
    const value = text(spec.name).trim();
    if (spec.required && value === '') {
        blurred[spec.name] = `The ${spec.label.toLowerCase()} field is required.`;
    } else if (spec.name === 'sha256' && spec.required && !/^[0-9a-fA-F]{64}$/.test(value)) {
        blurred[spec.name] = `The ${spec.name} field format is invalid.`;
    } else {
        delete blurred[spec.name];
    }
}
// Hashes, fingerprints and ids are copyable values (DESIGN.md: Copyable Is Mono).
const MONO_FIELDS = new Set(['sha256', 'sha1', 'md5', 'imphash', 'serial_number', 'user_id']);
const refs = (spec: FieldSpec): App.Data.ObservationChoiceData[] => props.choices.filter((choice) => spec.ref?.includes(choice.kind));
const refOptions = (spec: FieldSpec): ComboOption[] => {
    const needle = text(spec.name).trim().toLowerCase();
    return refs(spec)
        .filter((choice) => needle === '' || `${choice.code} ${choice.name}`.toLowerCase().includes(needle))
        .slice(0, 10)
        .map((choice) => ({ value: choice.code, label: choice.name }));
};
const text = (name: string): string => {
    const value = values.value[name];
    return Array.isArray(value) ? value.join(', ') : (value ?? '');
};
function set(name: string, value: string): void {
    delete blurred[name];
    values.value = { ...values.value, [name]: value };
}
const list = (name: string): string[] => {
    const value = values.value[name];
    return Array.isArray(value) ? value : [];
};
const available = (spec: FieldSpec): App.Data.ObservationChoiceData[] => refs(spec).filter((choice) => !list(spec.name).includes(choice.code));
function addRef(name: string, code: string): void {
    if (code !== '') {
        values.value = { ...values.value, [name]: [...list(name), code] };
    }
}
// The chip's clear button sends '' so it removes the entry.
function removeRef(name: string, code: string, next: string): void {
    values.value = { ...values.value, [name]: list(name).filter((item) => item !== code) };
    addRef(name, next);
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
    <div class="attribute-fields">
        <component :is="group.advanced ? 'details' : 'div'" v-for="group in groups()" :key="group.advanced ? 'more' : 'main'" :class="group.advanced ? 'more' : 'form-grid'" :open="group.advanced ? needsOpen(group.fields) || undefined : undefined">
        <summary v-if="group.advanced" class="more-toggle">More details <span class="muted small">{{ group.fields.length }} optional</span></summary>
        <div :class="group.advanced ? 'form-grid more-body' : 'contents'">
        <template v-for="spec in group.fields" :key="spec.name">
            <fieldset v-if="spec.type === 'tags'" class="field full plain">
                <legend class="label">{{ spec.label }} <span class="opt">optional</span></legend>
                <div class="row row--wrap">
                    <label v-for="option in spec.options" :key="option" class="row small gap-6">
                        <input type="checkbox" :checked="has(spec.name, option)" @change="toggle(spec.name, option)" />{{ option }}
                    </label>
                </div>
                <span v-if="error(spec.name)" class="error-text">{{ error(spec.name) }}</span>
            </fieldset>
            <fieldset v-else-if="spec.type === 'refs'" class="field full plain">
                <legend class="label">{{ spec.label }} <span class="opt">optional</span></legend>
                <ul v-if="list(spec.name).length > 0" class="ref-list">
                    <li v-for="(code, index) in list(spec.name)" :key="code">
                        <RecordPicker :id="`${spec.name}-${index}`" :model-value="code" :choices="refs(spec)" :label="spec.label" :optional="true" @update:model-value="removeRef(spec.name, code, $event)" />
                    </li>
                </ul>
                <RecordPicker :id="`${spec.name}-add`" :key="list(spec.name).length" model-value="" :choices="available(spec)" :label="`Add to ${spec.label}`" :optional="true" :invalid="error(spec.name) !== undefined" @update:model-value="addRef(spec.name, $event)" />
                <span v-if="error(spec.name)" class="error-text">{{ error(spec.name) }}</span>
            </fieldset>
            <div v-else :class="[{ full: spec.full }, 'contents']">
                <Field v-slot="{ id, describedBy, invalid }" :label="spec.label" :hint="spec.hint ?? ''" :error="error(spec.name)" :optional="!spec.required" :class="{ full: spec.full }">
                    <select v-if="spec.type === 'select'" :id="id" class="select" :class="{ 'is-invalid': invalid }" :value="text(spec.name)" :required="spec.required" :aria-describedby="describedBy" :aria-invalid="invalid" @change="set(spec.name, ($event.target as HTMLSelectElement).value)">
                        <option value="">{{ spec.required ? 'Choose' : 'None' }}</option>
                        <option v-for="option in spec.options" :key="option" :value="option">{{ option }}</option>
                    </select>
                    <Combobox v-else-if="spec.type === 'ref'" :id="id" :model-value="text(spec.name)" :options="refOptions(spec)" :label="spec.label" :described-by="describedBy" :invalid="invalid" placeholder="Search by code or name" @update:model-value="set(spec.name, $event)" />
                    <select v-else-if="spec.type === 'bool'" :id="id" class="select" :class="{ 'is-invalid': invalid }" :value="text(spec.name)" :aria-describedby="describedBy" :aria-invalid="invalid" @change="set(spec.name, ($event.target as HTMLSelectElement).value)">
                        <option value="">Unknown</option>
                        <option value="true">Yes</option>
                        <option value="false">No</option>
                    </select>
                    <textarea v-else-if="spec.type === 'textarea' || spec.type === 'lines'" :id="id" class="textarea" :rows="spec.type === 'lines' ? 2 : 3" :class="{ 'is-invalid': invalid }" :value="text(spec.name)" :aria-describedby="describedBy" :aria-invalid="invalid" @input="set(spec.name, ($event.target as HTMLTextAreaElement).value)" @blur="check(spec)"></textarea>
                    <input v-else :id="id" class="input" :class="{ 'is-invalid': invalid, mono: spec.type === 'instant' || MONO_FIELDS.has(spec.name), 'input--time': spec.type === 'instant', 'input--num': spec.type === 'number' }" :type="spec.type === 'number' ? 'number' : 'text'" :value="text(spec.name)" :required="spec.required" :aria-describedby="describedBy" :aria-invalid="invalid" @input="set(spec.name, ($event.target as HTMLInputElement).value)" @blur="check(spec)" />
                </Field>
            </div>
        </template>
        </div>
        </component>
    </div>
</template>

<style scoped>
.attribute-fields { display: flex; flex-direction: column; gap: 16px; }
.more { border-top: 1px solid var(--line); padding-top: 12px; }
.more-toggle { cursor: pointer; font-weight: 500; padding: 6px 0; }
.more-body { margin-top: 12px; }
.ref-list { list-style: none; margin: 0 0 8px; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.more-toggle .muted { margin-left: 8px; font-weight: 400; }
</style>
