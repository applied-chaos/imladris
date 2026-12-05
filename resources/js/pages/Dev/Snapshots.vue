<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';

defineOptions({ layout: GlobalLayout });

type Snapshot = App.Data.DevSnapshotData;

defineProps<{ snapshots: App.Data.DevSnapshotsData }>();

const label = ref('');
const pinned = ref(false);
const busy = ref(false);
const restoring = ref<Snapshot | null>(null);
const deleting = ref<Snapshot | null>(null);

const done = (): void => {
    busy.value = false;
    restoring.value = null;
    deleting.value = null;
};

function take(): void {
    busy.value = true;
    router.post('/dev/snapshots', { label: label.value, pinned: pinned.value }, {
        onSuccess: () => {
            label.value = '';
            pinned.value = false;
        },
        onFinish: done,
    });
}

function restore(): void {
    if (restoring.value === null) {
        return;
    }
    busy.value = true;
    router.post(`/dev/snapshots/${restoring.value.id}/restore`, {}, { onFinish: done });
}

function pin(snapshot: Snapshot): void {
    busy.value = true;
    router.post(`/dev/snapshots/${snapshot.id}/pin`, { pinned: !snapshot.pinned }, { onFinish: done });
}

function remove(): void {
    if (deleting.value === null) {
        return;
    }
    busy.value = true;
    router.delete(`/dev/snapshots/${deleting.value.id}`, { onFinish: done });
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Dev' }, { label: 'Snapshots' }]" title="Database snapshots" />
    <div class="stack">
        <Alert>
            <p>Local development only. A snapshot is taken before every Import; the newest 10 unpinned ones are kept. Restoring replaces every table, including the append-only audit log, and clears queued jobs and the cache. Stored Evidence objects and sessions are untouched.</p>
        </Alert>
        <Alert v-if="snapshots.notice" tone="ok" role="status"><p>{{ snapshots.notice }}</p></Alert>
        <Alert v-if="snapshots.failure" tone="bad" role="alert"><p>{{ snapshots.failure }}</p></Alert>

        <DataTable v-if="snapshots.snapshots.length > 0" caption="Database snapshots">
            <template #head>
                <tr>
                    <th scope="col">Id</th><th scope="col">Label</th><th scope="col">Taken (UTC)</th><th scope="col" class="num">Tables</th>
                    <th scope="col" class="num">Rows</th><th scope="col" class="num">Actions</th>
                </tr>
            </template>
            <tr v-for="snapshot in snapshots.snapshots" :key="snapshot.id">
                <td class="mono">{{ snapshot.id }}</td>
                <td>{{ snapshot.label }} <Badge v-if="snapshot.pinned" tone="accent" icon="lock">Pinned</Badge></td>
                <td class="nowrap"><Time :at="snapshot.created_at" /></td>
                <td class="num">{{ snapshot.tables }}</td>
                <td class="num">{{ snapshot.rows }}</td>
                <td class="num">
                    <div class="row justify-end">
                        <Btn size="sm" :disabled="busy" @click="restoring = snapshot">Restore<span class="sr"> snapshot {{ snapshot.id }}</span></Btn>
                        <Btn size="sm" :disabled="busy" @click="pin(snapshot)">{{ snapshot.pinned ? 'Unpin' : 'Pin' }}<span class="sr"> snapshot {{ snapshot.id }}</span></Btn>
                        <Btn size="sm" variant="danger-outline" icon="trash" :disabled="busy" @click="deleting = snapshot">Delete<span class="sr"> snapshot {{ snapshot.id }}</span></Btn>
                    </div>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No snapshots yet" icon="lock">
            <p>Take one below, or import a bundle: one is taken first.</p>
        </EmptyState>

        <Panel title="Take a snapshot">
            <form class="stack" @submit.prevent="take">
                <Field v-slot="{ id, describedBy }" label="Label" optional>
                    <input :id="id" v-model="label" class="input" type="text" maxlength="200" :aria-describedby="describedBy" />
                </Field>
                <div class="row">
                    <label class="row small gap-6"><input v-model="pinned" type="checkbox" /> Pin</label>
                    <Btn type="submit" variant="primary" icon="plus" :disabled="busy">Take snapshot</Btn>
                </div>
            </form>
        </Panel>
    </div>

    <ConfirmDialog :open="restoring !== null" :title="restoring ? `Restore snapshot ${restoring.id}` : ''" confirm="Restore" :busy="busy" @confirm="restore" @close="restoring = null">
        <p v-if="restoring">Everything changed since "{{ restoring.label }}" is lost: the database goes back to that state.</p>
    </ConfirmDialog>
    <ConfirmDialog :open="deleting !== null" :title="deleting ? `Delete snapshot ${deleting.id}` : ''" confirm="Delete snapshot" :busy="busy" @confirm="remove" @close="deleting = null">
        <p v-if="deleting">The snapshot "{{ deleting.label }}" is removed for good.</p>
    </ConfirmDialog>
</template>
