<script setup lang="ts">
import { ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { TAG_COLOURS, TAG_NAME_MAX, type TagForm, tagChanges } from '@/lib/tags';
import TagChips from './TagChips.vue';

const props = defineProps<{
    tag: App.Data.ManagedTagData | null;
    /** Collection URL; the Tag is PATCHed at `${url}/${name}`. */
    url: string;
    canRename: boolean;
    withExportable: boolean;
}>();
const emit = defineEmits<{ close: []; saved: []; stale: [current: App.Data.ManagedTagData] }>();

const form = ref<TagForm>({ name: '', color: null, exportable: false });
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const busy = ref(false);

watch(
    () => props.tag,
    (tag) => {
        form.value = { name: tag?.name ?? '', color: tag?.color ?? null, exportable: tag?.exportable ?? false };
        errors.value = {};
        failure.value = '';
    },
    { immediate: true },
);

async function save(): Promise<void> {
    const tag = props.tag;
    if (tag === null) {
        return;
    }
    const changes = tagChanges(tag, form.value, props.withExportable);
    if (Object.keys(changes).length === 0) {
        emit('close');
        return;
    }
    busy.value = true;
    errors.value = {};
    failure.value = '';
    try {
        await api.patch<App.Data.ManagedTagData>(`${props.url}/${encodeURIComponent(tag.name)}`, { version: tag.version, ...changes });
        toast(`Tag ${form.value.name} saved.`);
        emit('saved');
    } catch (error) {
        if (isStale<App.Data.ManagedTagData>(error)) {
            emit('stale', error.body.current);
        } else if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            failure.value = errorMessage(error);
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <Dialog :open="tag !== null" :title="tag ? `Edit Tag ${tag.name}` : ''" @close="emit('close')">
        <form v-if="tag" class="stack" @submit.prevent="save">
            <div class="dialog-body stack">
                <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
                <Field v-slot="{ id, describedBy, invalid }" label="Name" :hint="canRename ? '' : 'This Tag cannot be renamed.'" :error="errors.name?.[0]">
                    <input :id="id" v-model="form.name" class="input" :maxlength="TAG_NAME_MAX" :disabled="!canRename" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Field v-slot="{ id, describedBy, invalid }" label="Colour" :error="errors.color?.[0]">
                    <select :id="id" v-model="form.color" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                        <option :value="null">No colour</option>
                        <option v-for="colour in TAG_COLOURS" :key="colour" :value="colour">{{ colour }}</option>
                    </select>
                </Field>
                <label v-if="withExportable" class="row small gap-6"><input v-model="form.exportable" type="checkbox" /> Exportable</label>
                <p v-if="errors.exportable?.[0]" class="error-text">{{ errors.exportable[0] }}</p>
                <TagChips :tags="[{ name: form.name || tag.name, color: form.color, scope: tag.scope }]" />
            </div>
            <div class="dialog-foot">
                <Btn @click="emit('close')">Cancel</Btn>
                <Btn type="submit" variant="primary" :disabled="busy">Save</Btn>
            </div>
        </form>
    </Dialog>
</template>
