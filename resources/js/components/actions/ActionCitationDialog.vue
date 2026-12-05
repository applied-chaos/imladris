<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import StanceChoice from '@/components/claims/StanceChoice.vue';
import { loadCitableEvidence } from '@/components/observations/citations';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';

const props = defineProps<{ open: boolean; incident: string; action: string; section?: 'actions' | 'indicators' }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const form = reactive<{ evidence: string; stance: 'supports' | 'refutes'; locator: string; excerpt: string }>({ evidence: '', stance: 'supports', locator: '', excerpt: '' });
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);

watch(
    () => props.open,
    async (open) => {
        if (!open) {
            return;
        }
        errors.value = {};
        Object.assign(form, { stance: 'supports', locator: '', excerpt: '' });
        try {
            evidence.value = await loadCitableEvidence(props.incident);
        } catch (error) {
            errors.value = { evidence: [`The Evidence list did not load: ${errorMessage(error)}`] };
        }
        form.evidence = evidence.value[0]?.code ?? '';
    },
);

async function save(): Promise<void> {
    busy.value = true;
    errors.value = {};
    try {
        await api.post(`/api/incidents/${props.incident}/${props.section ?? 'actions'}/${props.action}/citations`, { evidence: form.evidence, stance: form.stance, locator: form.locator, excerpt: form.excerpt });
        toast(`${props.action} now cites ${form.evidence}.`);
        emit('saved');
    } catch (error) {
        if (error instanceof ApiError && (error.status === 422 || error.status === 409)) {
            errors.value = error.status === 422 ? error.errors : { evidence: [error.message] };
        } else {
            toast(errorMessage(error), 'bad');
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" title="Cite Evidence" @close="emit('close')">
        <form id="action-citation-form" class="dialog-body stack" @submit.prevent="save">
            <Field v-slot="{ id, describedBy, invalid }" label="Evidence" hint="Only registered Evidence in this Incident can be cited." :error="errors.evidence?.[0]">
                <select :id="id" v-model="form.evidence" class="select" required :aria-describedby="describedBy" :aria-invalid="invalid">
                    <option v-for="item in evidence" :key="item.code" :value="item.code">{{ item.code }} {{ item.title }}</option>
                </select>
            </Field>
            <StanceChoice v-model="form.stance" />
            <Field v-slot="{ id, describedBy, invalid }" label="Locator" optional hint="Record id, line range or offset." :error="errors.locator?.[0]">
                <input :id="id" v-model="form.locator" class="input" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </Field>
            <Field v-slot="{ id, describedBy, invalid }" label="Excerpt" optional :error="errors.excerpt?.[0]">
                <textarea :id="id" v-model="form.excerpt" class="textarea" rows="3" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </Field>
        </form>
        <div class="dialog-foot">
            <Btn @click="emit('close')">Cancel</Btn>
            <Btn variant="primary" type="submit" form="action-citation-form" :disabled="busy || form.evidence === ''">Cite Evidence</Btn>
        </div>
    </Dialog>
</template>
