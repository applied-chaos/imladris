<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';

/** State a new Finding, or edit one (send its `version`; an emptied Confidence clears it). */
const props = defineProps<{ open: boolean; incident: string; finding?: App.Data.FindingDetailData | undefined }>();
const emit = defineEmits<{ close: []; saved: [code: string] }>();

const form = reactive({ statement: '', narrative: '', confidence: '' });
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);

watch(
    () => props.open,
    (open) => {
        if (open) {
            form.statement = props.finding?.statement ?? '';
            form.narrative = props.finding?.narrative ?? '';
            form.confidence = props.finding?.confidence?.toString() ?? '';
            errors.value = {};
        }
    },
    { immediate: true },
);

async function save(): Promise<void> {
    busy.value = true;
    errors.value = {};
    const confidence = form.confidence.trim() === '' ? null : Number(form.confidence);
    const base = `/api/incidents/${props.incident}/findings`;
    try {
        const saved =
            props.finding === undefined
                ? await api.post<App.Data.FindingDetailData>(base, { statement: form.statement, narrative: form.narrative, confidence })
                : await api.patch<App.Data.FindingDetailData>(`${base}/${props.finding.code}`, {
                      version: props.finding.version,
                      statement: form.statement,
                      narrative: form.narrative,
                      confidence,
                  });
        toast(props.finding === undefined ? `${saved.code} was stated.` : `${saved.code} was saved.`);
        emit('saved', saved.code);
    } catch (error) {
        if (isStale<App.Data.FindingData>(error)) {
            toast('Someone else changed this Finding. Reload to see their version, then edit again.', 'bad');
        } else if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            toast(error instanceof Error ? error.message : 'The Finding was not saved.', 'bad');
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" :title="finding ? `Edit ${finding.code}` : 'New Finding'" @close="emit('close')">
        <form id="finding-form" class="dialog-body stack" @submit.prevent="save">
            <Field v-slot="{ id, describedBy, invalid }" label="Statement" hint="One sentence, at most 300 characters." :error="errors.statement?.[0]">
                <input :id="id" v-model="form.statement" class="input" maxlength="300" required :aria-describedby="describedBy" :aria-invalid="invalid" />
            </Field>
            <Field v-slot="{ id, describedBy, invalid }" label="Narrative" optional :error="errors.narrative?.[0]">
                <textarea :id="id" v-model="form.narrative" class="textarea" rows="5" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </Field>
            <Field v-slot="{ id, describedBy, invalid }" label="Confidence" optional hint="0 to 100. Leave empty for none." :error="errors.confidence?.[0]">
                <input :id="id" v-model="form.confidence" class="input" type="number" min="0" max="100" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </Field>
        </form>
        <div class="dialog-foot">
            <Btn @click="emit('close')">Cancel</Btn>
            <Btn variant="primary" type="submit" form="finding-form" :disabled="busy">{{ finding ? 'Save changes' : 'State Finding' }}</Btn>
        </div>
    </Dialog>
</template>
