<script setup lang="ts">
import { nextTick, ref, useTemplateRef, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { ApiError, api } from '@/lib/api';
import { bundleType } from './bundle';

const props = defineProps<{ open: boolean; base: string }>();
const emit = defineEmits<{ close: []; pushed: [code: string] }>();

const file = ref<File | null>(null);
const problems = ref<string[]>([]);
const busy = ref(false);
const input = useTemplateRef<HTMLInputElement>('input');

watch(
    () => props.open,
    (open) => {
        if (open) {
            file.value = null;
            problems.value = [];
        }
    },
);

function pick(event: Event): void {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
}

async function submit(): Promise<void> {
    if (file.value === null) return;
    busy.value = true;
    problems.value = [];
    try {
        const body = new Blob([await file.value.arrayBuffer()], { type: bundleType(file.value.name) });
        const result = await api.post<App.Data.ImportResultData>(`${props.base}`, body);
        emit('pushed', result.batch.code);
    } catch (e) {
        if (e instanceof ApiError) {
            problems.value = e.errors.bundle ?? [e.message];
        } else {
            problems.value = ['The bundle was not sent.'];
        }
    } finally {
        busy.value = false;
        await nextTick();
        input.value?.focus();
    }
}
</script>

<template>
    <Dialog :open="open" title="Push bundle" @close="emit('close')">
        <form @submit.prevent="submit">
            <div class="dialog-body">
                <p class="small">Send an Import Bundle (JSON, or NDJSON with the header on the first line). It is applied all or nothing; the same bytes again return the earlier Import. Evidence is never in a bundle: upload it first and cite it by code and hash.</p>
                <Alert v-if="problems.length > 0" tone="bad" role="alert">
                    <p><b>Nothing was stored.</b></p>
                    <ul><li v-for="p in problems" :key="p">{{ p }}</li></ul>
                </Alert>
                <Field label="Bundle file" hint=".json or .ndjson, up to 50 MiB">
                    <template #default="{ id, describedBy }">
                        <input :id="id" ref="input" class="input" type="file" accept=".json,.ndjson,application/json" :aria-describedby="describedBy" @change="pick">
                    </template>
                </Field>
            </div>
            <div class="dialog-foot">
                <Btn @click="emit('close')">Cancel</Btn>
                <Btn type="submit" variant="primary" icon="upload" :disabled="file === null || busy">Push bundle</Btn>
            </div>
        </form>
    </Dialog>
</template>
