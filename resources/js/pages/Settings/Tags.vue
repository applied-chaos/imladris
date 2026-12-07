<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import TagChips from '@/components/tags/TagChips.vue';
import TagEditDialog from '@/components/tags/TagEditDialog.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { TAG_COLOURS, TAG_NAME_MAX, tagNameError } from '@/lib/tags';

defineOptions({ layout: GlobalLayout });

defineProps<{ page: App.Data.SystemTagsPageData }>();

const KEY_TAG = 'key';
const form = ref<{ name: string; color: App.Tags.TagColour | null; exportable: boolean }>({ name: '', color: null, exportable: false });
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const stale = ref<App.Data.ManagedTagData | null>(null);
const adding = ref(false);
const editing = ref<App.Data.ManagedTagData | null>(null);

async function add(): Promise<void> {
    errors.value = {};
    failure.value = '';
    const name = form.value.name.trim().toLowerCase();
    const problem = tagNameError(name);
    if (problem !== null) {
        errors.value = { name: [problem] };
        return;
    }
    adding.value = true;
    try {
        await api.post<App.Data.ManagedTagData>('/api/settings/tags', { name, color: form.value.color, exportable: form.value.exportable });
        toast(`Tag ${name} created.`);
        form.value = { name: '', color: null, exportable: false };
        router.reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            failure.value = errorMessage(error);
        }
    } finally {
        adding.value = false;
    }
}

function onSaved(): void {
    editing.value = null;
    stale.value = null;
    router.reload();
}

function onStale(current: App.Data.ManagedTagData): void {
    editing.value = null;
    stale.value = current;
    router.reload();
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'System settings', href: '/settings' }, { label: 'Tags' }]" title="Tags" />
    <div class="stack">
        <Alert>
            <p class="prose">System Tags are available in every Incident. Only exportable Tags leave the system in exports. A name cannot also be an Incident-local Tag or a Verdict value.</p>
        </Alert>
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
        <Alert v-if="stale" tone="warn" role="alert">
            <p>Someone else changed {{ stale.name }} first. The list has been refreshed; try again if you still want the change.</p>
        </Alert>

        <DataTable caption="System-wide Tags">
            <template #head>
                <tr><th scope="col">Tag</th><th scope="col">Colour</th><th scope="col">Exportable</th><th scope="col" class="num">Uses</th><th scope="col" class="num">Actions</th></tr>
            </template>
            <tr v-for="tag in page.tags" :key="tag.name">
                <td><TagChips :tags="[tag]" /></td>
                <td>{{ tag.color ?? 'None' }}</td>
                <td><Badge v-if="tag.exportable" tone="accent">Exportable</Badge><span v-else class="muted">No</span></td>
                <td class="num">{{ tag.uses }}</td>
                <td class="num"><Btn size="sm" icon="pencil" @click="editing = tag">Edit<span class="sr"> {{ tag.name }}</span></Btn></td>
            </tr>
        </DataTable>

        <Panel title="Add system Tag">
            <form class="stack" @submit.prevent="add">
                <div class="row row--wrap row--top tag-fields">
                    <Field v-slot="{ id, describedBy, invalid }" label="Name" :error="errors.name?.[0]">
                        <input :id="id" v-model="form.name" class="input" :maxlength="TAG_NAME_MAX" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>
                    <Field v-slot="{ id, describedBy, invalid }" label="Colour" :error="errors.color?.[0]" optional>
                        <select :id="id" v-model="form.color" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                            <option :value="null">No colour</option>
                            <option v-for="colour in TAG_COLOURS" :key="colour" :value="colour">{{ colour }}</option>
                        </select>
                    </Field>
                </div>
                <div class="row">
                    <label class="row small gap-6"><input v-model="form.exportable" type="checkbox" /> Exportable</label>
                    <Btn type="submit" variant="primary" icon="plus" :disabled="adding">Add Tag</Btn>
                </div>
            </form>
        </Panel>
    </div>

    <TagEditDialog :tag="editing" url="/api/settings/tags" :can-rename="editing?.name !== KEY_TAG" with-exportable @close="editing = null" @saved="onSaved" @stale="onStale" />
</template>

<style scoped>
.tag-fields { gap: 16px; }
.tag-fields > :deep(.field) { flex: 1 1 240px; max-width: 40ch; }
</style>
