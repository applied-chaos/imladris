<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import UploadProgress from '@/components/ui/UploadProgress.vue';
import { jobStage, type UploadStage } from '@/components/ui/uploadStage';
import { ApiError, api } from '@/lib/api';
import { usePolling } from '@/lib/polling';
import { isAbort, upload, useUnloadGuard } from '@/lib/upload';
import { bundleType } from './bundle';

const props = defineProps<{ open: boolean; base: string }>();
const emit = defineEmits<{ close: []; pushed: [code: string] }>();

const file = ref<File | null>(null);
const problems = ref<string[]>([]);
const busy = ref(false);
const stage = ref<UploadStage | null>(null);
const sent = ref(0);
const input = useTemplateRef<HTMLInputElement>('input');
let controller: AbortController | null = null;
let code = '';

useUnloadGuard(computed(() => stage.value === 'uploading'));

const poll = usePolling(
    async () => {
        const batch = await api.get<App.Data.ImportData>(`${props.base}/${code}`);
        return settle(batch);
    },
    { intervalMs: 1000, maxTries: 600 },
);

watch(poll.failed, (message) => {
    if (message !== null) {
        stage.value = 'failed';
        problems.value = [message];
        busy.value = false;
    }
});

/** True once the Import has reached a final status. */
function settle(batch: App.Data.ImportData): boolean {
    stage.value = jobStage(batch.status);
    if (batch.status === 'queued' || batch.status === 'running') {
        return false;
    }
    busy.value = false;
    if (batch.status === 'failed') {
        problems.value = batch.problems.length > 0 ? batch.problems : ['The Import failed.'];
    } else {
        emit('pushed', batch.code);
    }
    return true;
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            file.value = null;
            problems.value = [];
            stage.value = null;
        } else {
            controller?.abort();
            poll.stop();
            busy.value = false;
        }
    },
);

function pick(event: Event): void {
    file.value = (event.target as HTMLInputElement).files?.[0] ?? null;
    stage.value = file.value === null ? null : 'ready';
    problems.value = [];
}

async function submit(): Promise<void> {
    const chosen = file.value;
    if (chosen === null) return;
    busy.value = true;
    problems.value = [];
    stage.value = 'uploading';
    sent.value = 0;
    controller = new AbortController();
    try {
        // Sliced, not read into memory: a bundle can be 50 MiB.
        const body = chosen.slice(0, chosen.size, bundleType(chosen.name));
        const result = await upload<App.Data.ImportResultData>('POST', props.base, body, {
            signal: controller.signal,
            onProgress: ({ loaded, total }) => {
                sent.value = Math.min(chosen.size, Math.floor((loaded / total) * chosen.size));
                if (loaded >= total) stage.value = 'processing';
            },
        });
        sent.value = chosen.size;
        code = result.batch.code;
        if (!settle(result.batch)) {
            poll.start();
            return;
        }
    } catch (e) {
        stage.value = 'failed';
        busy.value = false;
        if (isAbort(e)) {
            problems.value = ['Cancelled. Nothing was stored.'];
        } else if (e instanceof ApiError) {
            problems.value = e.errors.bundle ?? [e.message];
        } else {
            problems.value = ['The bundle was not sent.'];
        }
    }
    await nextTick();
    input.value?.focus();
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
                <UploadProgress v-if="file && stage" :name="file.name" :size="file.size" :loaded="sent" :stage="stage" :cancellable="stage === 'uploading'" @cancel="controller?.abort()" />
            </div>
            <div class="dialog-foot">
                <Btn @click="emit('close')">Cancel</Btn>
                <Btn type="submit" variant="primary" icon="upload" :disabled="file === null || busy">Push bundle</Btn>
            </div>
        </form>
    </Dialog>
</template>
