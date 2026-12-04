<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import StanceChoice from '@/components/claims/StanceChoice.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';

/** Cite Evidence (EV-), a Relationship (RL-), Verdict (VD-), Reference Link (LK-), Event (EVT-) or another Finding (FD-) from a Finding. */
const props = defineProps<{ open: boolean; incident: string; finding: string }>();
const emit = defineEmits<{ close: []; saved: [] }>();

const form = reactive<{ target: string; stance: 'supports' | 'refutes'; locator: string; excerpt: string }>({ target: '', stance: 'supports', locator: '', excerpt: '' });
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);

watch(
    () => props.open,
    (open) => {
        if (open) {
            Object.assign(form, { target: '', stance: 'supports', locator: '', excerpt: '' });
            errors.value = {};
        }
    },
);

async function save(): Promise<void> {
    busy.value = true;
    errors.value = {};
    try {
        await api.post(`/api/incidents/${props.incident}/findings/${props.finding}/citations`, {
            target: form.target.trim().toUpperCase(),
            stance: form.stance,
            locator: form.locator,
            excerpt: form.excerpt,
        });
        toast(`${props.finding} now cites ${form.target.trim().toUpperCase()}.`);
        emit('saved');
    } catch (error) {
        if (error instanceof ApiError && (error.status === 422 || error.status === 409)) {
            errors.value = error.status === 422 ? error.errors : { target: [error.message] };
        } else {
            toast(errorMessage(error), 'bad');
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Dialog :open="open" title="Add Citation" @close="emit('close')">
        <form id="citation-form" class="dialog-body stack" @submit.prevent="save">
            <Field v-slot="{ id, describedBy, invalid }" label="Target" hint="A code: EV-014, RL-033, VD-002, LK-001, EVT-113 or FD-004." :error="errors.target?.[0]">
                <input :id="id" v-model="form.target" class="input input--code mono" required placeholder="EV-014" :aria-describedby="describedBy" :aria-invalid="invalid" />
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
            <Btn variant="primary" type="submit" form="citation-form" :disabled="busy">Add Citation</Btn>
        </div>
    </Dialog>
</template>
