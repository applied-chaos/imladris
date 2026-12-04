<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';
import type { ConflictField, Values } from '@/lib/conflict';

/** State a new Finding, or edit one (send its `version`; an emptied Confidence clears it). */
const props = defineProps<{ open: boolean; incident: string; finding?: App.Data.FindingDetailData | undefined }>();
const emit = defineEmits<{ close: []; saved: [code: string] }>();

const form = reactive({ statement: '', narrative: '', confidence: '' });
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);
type Key = 'statement' | 'narrative' | 'confidence';
const fields: ConflictField<Key>[] = [
    { key: 'statement', label: 'Statement' },
    { key: 'confidence', label: 'Confidence', kind: 'scalar' },
    { key: 'narrative', label: 'Narrative', kind: 'long' },
];
const values = (row: { statement: string; narrative: string; confidence: number | null }): Values<Key> => ({ statement: row.statement, narrative: row.narrative, confidence: row.confidence });
const version = ref(0);
const base = ref<Values<Key>>({ statement: '', narrative: '', confidence: null });
const conflict = ref<App.Data.FindingDetailData | null>(null);
const mine = (): Values<Key> => ({ statement: form.statement, narrative: form.narrative, confidence: form.confidence.trim() === '' ? null : Number(form.confidence) });

function settle(next: Values<Key>, to: App.Data.FindingDetailData): void {
    form.statement = String(next.statement);
    form.narrative = String(next.narrative);
    form.confidence = next.confidence === null ? '' : String(next.confidence);
    version.value = to.version;
    base.value = values(to);
    conflict.value = null;
}

watch(
    () => props.open,
    (open) => {
        if (open) {
            form.statement = props.finding?.statement ?? '';
            form.narrative = props.finding?.narrative ?? '';
            form.confidence = props.finding?.confidence?.toString() ?? '';
            errors.value = {};
            conflict.value = null;
            version.value = props.finding?.version ?? 0;
            base.value = values({ statement: form.statement, narrative: form.narrative, confidence: props.finding?.confidence ?? null });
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
                      version: version.value,
                      statement: form.statement,
                      narrative: form.narrative,
                      confidence,
                  });
        toast(props.finding === undefined ? `${saved.code} was stated.` : `${saved.code} was saved.`);
        emit('saved', saved.code);
    } catch (error) {
        if (isStale<App.Data.FindingData>(error) && props.finding !== undefined) {
            // The 409 body is the summary without the narrative, so fetch the full current Finding to compare it.
            conflict.value = await api.get<App.Data.FindingDetailData>(`${base}/${props.finding?.code}`);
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
    <ConflictDialog
        v-if="conflict && finding"
        open
        noun="Finding"
        :code="finding.code"
        :fields="fields"
        :base="base"
        :mine="mine()"
        :current="values(conflict)"
        :base-version="version"
        :current-version="conflict.version"
        @reapply="(next) => settle(next, conflict as App.Data.FindingDetailData)"
        @keep="settle(values(conflict as App.Data.FindingDetailData), conflict as App.Data.FindingDetailData)"
        @close="conflict = null"
    />
    <Dialog :open="open && conflict === null" :title="finding ? `Edit ${finding.code}` : 'New Finding'" @close="emit('close')">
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
