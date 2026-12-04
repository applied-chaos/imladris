<script setup lang="ts">
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { ApiError, api } from '@/lib/api';
import { plural } from '@/lib/format';

const props = defineProps<{ open: boolean; base: string; code: string; incident: string }>();
const emit = defineEmits<{ close: []; done: [] }>();

const preview = ref<App.Data.RollbackPreviewData | null>(null);
const confirm = ref('');
const error = ref<string | null>(null);
const busy = ref(false);
const input = useTemplateRef<HTMLInputElement>('input');
const matches = computed(() => confirm.value === props.code);
const label = (kind: string): string => kind.charAt(0).toUpperCase() + kind.slice(1).replaceAll('_', ' ');

watch(
    () => props.open,
    async (open) => {
        if (!open) return;
        confirm.value = '';
        error.value = null;
        preview.value = null;
        try {
            preview.value = await api.get(`${props.base}/${props.code}/rollback-preview`);
        } catch (e) {
            error.value = e instanceof Error ? e.message : 'The preview did not load.';
        }
    },
);

async function submit(): Promise<void> {
    busy.value = true;
    error.value = null;
    try {
        await api.post(`${props.base}/${props.code}/rollback`, { confirm: confirm.value });
        emit('done');
    } catch (e) {
        error.value = e instanceof ApiError ? (e.firstError('confirm') ?? e.message) : 'Rollback failed.';
    } finally {
        busy.value = false;
        await nextTick();
        input.value?.focus();
    }
}
</script>

<template>
    <Dialog :open="open" :title="`Roll back ${code}`" @close="emit('close')">
        <form @submit.prevent="submit">
            <div class="dialog-body">
                <Alert v-if="error" tone="bad" role="alert"><p>{{ error }}</p></Alert>
                <template v-if="preview">
                    <p class="small">{{ plural(preview.total, 'created record') }} are tombstoned with their Citations at one time. Nothing is deleted: they stay viewable with their history. Evidence is untouched, and you can restore a single record later.</p>
                    <dl class="dl" style="grid-template-columns: 140px 1fr">
                        <template v-for="(count, kind) in preview.counts" :key="kind">
                            <dt>{{ label(String(kind)) }}</dt><dd>{{ count }} {{ kind === 'citations' ? 'withdrawn with them' : 'tombstoned' }}</dd>
                        </template>
                    </dl>
                    <template v-if="preview.dependents.length > 0">
                        <Alert tone="warn">
                            <p><b>{{ plural(preview.dependents.length, 'live claim') }} by other Authors cite what would go.</b> They lose that support.</p>
                        </Alert>
                        <DataTable caption="Dependent claims">
                            <template #head><tr><th scope="col">Claim</th><th scope="col">Author</th><th scope="col">Cites</th></tr></template>
                            <tr v-for="d in preview.dependents" :key="`${d.claim}-${d.cites}`">
                                <td><Code :code="d.claim" :incident="incident" /></td>
                                <td><Author :username="d.author" /></td>
                                <td><Code :code="d.cites" :incident="incident" /></td>
                            </tr>
                        </DataTable>
                    </template>
                </template>
                <p v-else-if="!error" class="small muted">Loading the preview</p>
                <Field :label="`Type ${code} to confirm`" hint="The button stays disabled until the code matches.">
                    <template #default="{ id, describedBy }">
                        <input :id="id" ref="input" v-model="confirm" class="input" type="text" :placeholder="code" autocomplete="off" :aria-describedby="describedBy">
                    </template>
                </Field>
            </div>
            <div class="dialog-foot">
                <Btn @click="emit('close')">Cancel</Btn>
                <Btn type="submit" variant="danger-outline" :disabled="!matches || preview === null || busy">Roll back {{ code }}</Btn>
            </div>
        </form>
    </Dialog>
</template>
