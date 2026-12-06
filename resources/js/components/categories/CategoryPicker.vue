<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import { toast } from '@/components/ui/toast';
import { api } from '@/lib/api';
import { categoryUrl, pickerOptions } from '@/lib/categories';
import { errorMessage } from '@/lib/format';

const props = defineProps<{
    subject: App.Categories.CategorySubject;
    kind: string | null;
    modelValue: string | null;
    error?: string | undefined;
}>();
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

const active = ref<App.Data.CategoryData[]>([]);
const options = computed(() => pickerOptions(active.value, props.modelValue));

watch(
    () => [props.subject, props.kind] as const,
    async ([subject, kind]) => {
        try {
            active.value = await api.get<App.Data.CategoryData[]>(categoryUrl(subject, kind));
        } catch (failure) {
            toast(errorMessage(failure), 'bad');
        }
    },
    { immediate: true },
);

const shown = computed(() => options.value.length > 0);

function pick(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    emit('update:modelValue', value === '' ? null : value);
}
</script>

<template>
    <Field v-if="shown" v-slot="{ id, describedBy, invalid }" label="Category" optional :error="error">
        <select :id="id" class="select" :value="modelValue ?? ''" :aria-describedby="describedBy" :aria-invalid="invalid" @change="pick">
            <option value="">None</option>
            <option v-for="option in options" :key="option.name" :value="option.name">{{ option.name }}{{ option.retired ? ' (retired)' : '' }}</option>
        </select>
    </Field>
</template>
