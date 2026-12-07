<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingsHeader from '@/components/settings/SettingsHeader.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import TagChips from '@/components/tags/TagChips.vue';
import TagEditDialog from '@/components/tags/TagEditDialog.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api, isStale } from '@/lib/api';
import { errorMessage, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

defineProps<{ page: App.Data.TagsPageData }>();

const incident = useIncident();
const url = computed(() => `/api/incidents/${incident.value.code}/tags`);
const editing = ref<App.Data.ManagedTagData | null>(null);
const removing = ref<App.Data.ManagedTagData | null>(null);
const busy = ref(false);
const failure = ref('');
const stale = ref<App.Data.ManagedTagData | null>(null);

function onSaved(): void {
    editing.value = null;
    stale.value = null;
    router.reload();
}

function onStale(current: App.Data.ManagedTagData): void {
    editing.value = null;
    removing.value = null;
    stale.value = current;
    router.reload();
}

async function remove(): Promise<void> {
    const tag = removing.value;
    if (tag === null) {
        return;
    }
    busy.value = true;
    failure.value = '';
    try {
        const result = await api.delete<App.Data.TagRemovedData>(`${url.value}/${encodeURIComponent(tag.name)}?version=${tag.version}`);
        toast(`Tag ${tag.name} deleted from ${plural(result.uses_removed, 'record')}.`);
        removing.value = null;
        router.reload();
    } catch (error) {
        if (isStale<App.Data.ManagedTagData>(error)) {
            onStale(error.body.current);
        } else {
            failure.value = errorMessage(error);
            removing.value = null;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <SettingsHeader current="tags" />
    <SettingsSection id="tags" title="Tags">
        <template #summary>Labels for finding and highlighting records. You add them on each record; here a Lead renames, recolours or deletes this Incident's Tags. A coloured Tag highlights its records on the Timeline.</template>
    <div class="stack">
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
        <Alert v-if="stale" tone="warn" role="alert">
            <p>Someone else changed {{ stale.name }} first. The list has been refreshed; try again if you still want the change.</p>
        </Alert>

        <DataTable v-if="page.tags.length > 0" caption="Tags available in this Incident">
            <template #head>
                <tr><th scope="col">Tag</th><th scope="col">Scope</th><th scope="col" class="num">Uses</th><th v-if="page.can_manage" scope="col"><span class="sr">Actions</span></th></tr>
            </template>
            <tr v-for="tag in page.tags" :key="`${tag.scope}:${tag.name}`">
                <td><TagChips :tags="[tag]" /></td>
                <td><Badge v-if="tag.scope === 'system'" tone="plain" icon="lock">System</Badge><span v-else class="muted">This Incident</span></td>
                <td class="num">{{ tag.uses }}</td>
                <td v-if="page.can_manage" class="num">
                    <div v-if="tag.scope === 'incident'" class="row justify-end">
                        <Btn size="sm" variant="ghost" icon="pencil" icon-only :aria-label="`Edit ${tag.name}`" title="Rename or recolour" @click="editing = tag" />
                        <Btn size="sm" variant="ghost" icon="trash" icon-only :aria-label="`Delete ${tag.name}`" title="Delete" @click="removing = tag" />
                    </div>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Tags yet" icon="tag" :level="3"><p>Tags are created when you add one to an Event or Observation.</p></EmptyState>
        <p class="small muted">System Tags are managed by an Admin.<template v-if="!page.can_manage"> Only a Lead can change this Incident's Tags, and not once it is closed.</template></p>
    </div>
    </SettingsSection>

    <TagEditDialog :tag="editing" :url="url" can-rename :with-exportable="false" @close="editing = null" @saved="onSaved" @stale="onStale" />
    <ConfirmDialog :open="removing !== null" :title="removing ? `Delete Tag ${removing.name}` : ''" confirm="Delete Tag" :busy="busy" @confirm="remove" @close="removing = null">
        <p v-if="removing">
            {{ removing.name }} is on {{ plural(removing.uses, 'record') }}. Deleting it removes it from {{ removing.uses === 1 ? 'that record' : 'all of them' }}; the records themselves are kept.
        </p>
    </ConfirmDialog>
</template>
