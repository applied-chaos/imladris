<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import Tabs from '@/components/ui/Tabs.vue';
import Markdown from './Markdown.vue';
import { useMarkdownPreview } from './preview';

const model = defineModel<string>({ required: true });
const props = withDefaults(
    defineProps<{ label: string; optional?: boolean; error?: string | undefined; hint?: string; rows?: number; maxlength?: number; required?: boolean; placeholder?: string }>(),
    { rows: 5 },
);

const uid = useId();
const textId = `${uid}-text`;
const noteId = `${uid}-note`;
const mode = ref('write');
const { state, load } = useMarkdownPreview();

const tabs = [
    { id: 'write', label: 'Write' },
    { id: 'preview', label: 'Preview' },
];

watch(mode, (next) => {
    if (next === 'preview') {
        void load(model.value);
    }
});

const describedBy = computed(() => `${noteId}${props.error ? ` ${uid}-error` : ''}`);
</script>

<template>
    <div class="field md-field">
        <label class="label" :for="textId">{{ label }} <span v-if="optional" class="opt">optional</span></label>
        <div class="md-tabs">
            <Tabs v-model="mode" :tabs="tabs" :label="`${label} editor`" />
            <span :id="noteId" class="md-hint">{{ hint ?? 'Markdown supported' }}</span>
        </div>
        <div v-show="mode === 'write'">
            <textarea
                :id="textId"
                v-model="model"
                class="textarea"
                :class="{ 'is-invalid': error !== undefined }"
                :rows="rows"
                :maxlength="maxlength"
                :required="required"
                :placeholder="placeholder"
                :aria-describedby="describedBy"
                :aria-invalid="error !== undefined"
            ></textarea>
        </div>
        <div v-if="mode === 'preview'" class="md-preview" aria-live="polite">
            <p v-if="state.status === 'loading'" class="small muted" role="status">Rendering preview</p>
            <p v-else-if="state.status === 'error'" class="error-text" role="alert">Preview failed: {{ state.message }} <button type="button" class="btn btn--sm" @click="load(model)">Retry</button></p>
            <p v-else-if="state.status === 'ready' && state.html === ''" class="small muted">Nothing to preview</p>
            <Markdown v-else-if="state.status === 'ready'" :html="state.html" />
        </div>
        <span v-if="error" :id="`${uid}-error`" class="error-text">{{ error }}</span>
    </div>
</template>
