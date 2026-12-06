<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { ApiError, api } from '@/lib/api';
import { humanise, plural } from '@/lib/format';
import { canConfirm, countsLine, type RollbackPreview } from './rollback';

const props = defineProps<{ open: boolean; base: string; code: string; incident: string; canDependents: boolean }>();
const emit = defineEmits<{ close: []; done: [] }>();

const preview = ref<RollbackPreview | null>(null);
const withDependents = ref(false);
const confirm = ref('');
const error = ref<string | null>(null);
const busy = ref(false);
const input = useTemplateRef<HTMLInputElement>('input');
const ready = computed(() => canConfirm(confirm.value, props.code, preview.value, busy.value));
const single = computed(() => (preview.value !== null && 'counts' in preview.value ? preview.value : null));
const dependent = computed(() => (preview.value !== null && 'blockers' in preview.value ? preview.value : null));

let request = 0;

async function load(): Promise<void> {
    const mine = ++request;
    error.value = null;
    preview.value = null;
    const query = withDependents.value ? '?with_dependents=1' : '';
    try {
        const loaded = await api.get<RollbackPreview>(`${props.base}/${props.code}/rollback-preview${query}`);
        if (mine === request) preview.value = loaded;
    } catch (e) {
        if (mine === request) error.value = e instanceof Error ? e.message : 'The preview did not load.';
    }
}

watch(
    () => props.open,
    async (open) => {
        if (!open) return;
        confirm.value = '';
        if (withDependents.value) withDependents.value = false;
        else await load();
    },
);
watch(withDependents, load);

async function submit(): Promise<void> {
    busy.value = true;
    error.value = null;
    try {
        await api.post(`${props.base}/${props.code}/rollback`, withDependents.value ? { confirm: confirm.value, with_dependents: true } : { confirm: confirm.value });
        emit('done');
    } catch (e) {
        error.value = e instanceof ApiError ? (e.firstError('confirm') ?? e.message) : 'Rollback failed.';
        if (withDependents.value) await load();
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
                <label v-if="canDependents" class="row small gap-6">
                    <input v-model="withDependents" type="checkbox" :disabled="busy" />Include dependent Imports
                </label>
                <template v-if="single">
                    <p class="small">{{ plural(single.total, 'created record') }} {{ single.total === 1 ? 'is' : 'are' }} tombstoned with their Citations at one time. Nothing is deleted: they stay viewable with their history. Evidence is untouched, and you can restore a single record later.</p>
                    <dl class="dl dl--narrow">
                        <template v-for="(count, kind) in single.counts" :key="kind">
                            <dt>{{ humanise(String(kind)) }}</dt><dd>{{ count }} {{ kind === 'citations' ? 'withdrawn with them' : 'tombstoned' }}</dd>
                        </template>
                    </dl>
                    <template v-if="single.dependents.length > 0">
                        <Alert tone="warn">
                            <p><b>{{ plural(single.dependents.length, 'live claim') }} by other Authors cite what would go.</b> They lose that support.</p>
                        </Alert>
                        <DataTable caption="Dependent claims">
                            <template #head><tr><th scope="col">Claim</th><th scope="col">Author</th><th scope="col">Cites</th></tr></template>
                            <tr v-for="d in single.dependents" :key="`${d.claim}-${d.cites}`">
                                <td><Code :code="d.claim" :incident="incident" /></td>
                                <td><Author :username="d.author" /></td>
                                <td><Code :code="d.cites" :incident="incident" /></td>
                            </tr>
                        </DataTable>
                    </template>
                </template>
                <template v-else-if="dependent">
                    <p class="small">{{ plural(dependent.imports.length, 'Import') }} {{ dependent.imports.length === 1 ? 'is' : 'are' }} rolled back together, newest first, tombstoning {{ plural(dependent.total, 'created record') }} at one time. Evidence is untouched, and each record can be restored from its own Import later.</p>
                    <DataTable caption="Imports to roll back, in order">
                        <template #head><tr><th scope="col">Import</th><th scope="col">Source</th><th scope="col">Author</th><th scope="col">Tombstoned</th></tr></template>
                        <tr v-for="i in dependent.imports" :key="i.code">
                            <td><Link class="mono" :href="`/incidents/${incident}/imports/${i.code}`">{{ i.code }}</Link></td>
                            <td>{{ i.source ?? '' }}</td>
                            <td><Author :username="i.author" /></td>
                            <td>{{ countsLine(i.counts) }}</td>
                        </tr>
                    </DataTable>
                    <template v-if="dependent.blockers.length > 0">
                        <Alert tone="bad">
                            <p><b>{{ plural(dependent.blockers.length, 'claim') }} made outside these Imports {{ dependent.blockers.length === 1 ? 'rests' : 'rest' }} on what would go.</b> Withdraw or re-point {{ dependent.blockers.length === 1 ? 'it' : 'them' }} first.</p>
                        </Alert>
                        <DataTable caption="Blocking claims">
                            <template #head><tr><th scope="col">Claim</th><th scope="col">Kind</th><th scope="col">Author</th><th scope="col">Rests on</th></tr></template>
                            <tr v-for="b in dependent.blockers" :key="`${b.claim}-${b.cites}`">
                                <td><Code :code="b.claim" :incident="incident" /></td>
                                <td>{{ humanise(b.kind) }}</td>
                                <td><Author :username="b.author" /></td>
                                <td><Code :code="b.cites" :incident="incident" /></td>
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
                <Btn type="submit" variant="danger-outline" :disabled="!ready">{{ dependent ? `Roll back ${plural(dependent.imports.length, 'Import')}` : `Roll back ${code}` }}</Btn>
            </div>
        </form>
    </Dialog>
</template>
