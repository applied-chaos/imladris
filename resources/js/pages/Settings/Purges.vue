<script setup lang="ts">
import { router, usePoll } from '@inertiajs/vue3';
import { reactive, ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Tabs from '@/components/ui/Tabs.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { settingsTabs } from '@/lib/nav';
import { subjectLabels } from '@/lib/purges';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ purges: App.Data.PurgeData[] }>();

// A Purge runs in a queued job, so the list follows it to Complete without a manual reload.
const poll = usePoll(2000, { only: ['purges'] }, { autoStart: false });
watch(
    () => props.purges.some((p) => !p.complete),
    (running) => (running ? poll.start() : poll.stop()),
    { immediate: true },
);

const form = reactive({ subject: '', reason: '', confirm: '' });
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const busy = ref(false);

async function purge(): Promise<void> {
    errors.value = {};
    failure.value = '';
    busy.value = true;
    try {
        const started = await api.post<App.Data.PurgeData>('/api/v1/purges', { ...form });
        toast(started.complete ? `${started.subject_reference} is purged.` : `Purge of ${started.subject_reference} started. It runs in the background.`);
        form.subject = '';
        form.reason = '';
        form.confirm = '';
        router.reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            failure.value = error instanceof ApiError ? error.message : `The Purge was not started: ${errorMessage(error)}`;
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'System settings', href: '/settings' }, { label: 'Purge' }]" title="Purge" />
    <div class="stack">
        <Tabs model-value="purges" :tabs="settingsTabs" label="System settings" />
        <Explainer id="purge">Purging removes an Incident's, Evidence Item's or Observation's content for good: Evidence bytes in every stored version, Observation content, and for an Incident everything it owns. A tombstone keeps the reference, digest, who, when and why. Assertions that rested on it show "support purged" and need reviewing again. Earlier audit content about it is cleared; the Purge itself is audited.</Explainer>
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>

        <DataTable v-if="purges.length > 0" caption="Purges">
            <template #head>
                <tr>
                    <th scope="col">Purge</th><th scope="col">Record</th><th scope="col">Kind</th><th scope="col">Incident</th><th scope="col">Status</th>
                    <th scope="col" class="num">Purged records</th><th scope="col">By</th><th scope="col">Requested (UTC)</th><th scope="col">Reason</th>
                </tr>
            </template>
            <tr v-for="purge in purges" :key="purge.id">
                <td class="mono">{{ purge.reference }}</td>
                <td class="mono">{{ purge.subject_reference }}</td>
                <td>{{ subjectLabels[purge.subject] }}</td>
                <td class="mono">{{ purge.incident_reference }}</td>
                <td>
                    <Badge v-if="purge.complete" tone="ok">Complete</Badge>
                    <Badge v-else tone="info">Running</Badge>
                    <p v-if="purge.last_error" class="error-text">{{ purge.last_error }}</p>
                </td>
                <td class="num">{{ purge.purged_records }}</td>
                <td>{{ purge.requested_by }}</td>
                <td class="nowrap"><Time :at="purge.requested_at" /></td>
                <td>{{ purge.reason }}</td>
            </tr>
        </DataTable>
        <EmptyState v-else title="Nothing has been purged" icon="lock">
            <p>Purges appear here, finished or not. To resume one that stopped, ask for the same record again with the same reason.</p>
        </EmptyState>

        <Panel title="Purge a record">
            <form class="stack" @submit.prevent="purge">
                <Field v-slot="{ id, describedBy, invalid }" label="Record" hint="Its reference: INC-3, EVD-90 or OBS-900." :error="errors.subject?.[0]">
                    <input :id="id" v-model="form.subject" class="input mono" type="text" required maxlength="40" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Field v-slot="{ id, describedBy, invalid }" label="Reason" hint="Kept on the tombstone and in the audit log." :error="errors.reason?.[0]">
                    <textarea :id="id" v-model="form.reason" class="input" rows="3" required maxlength="2000" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Field v-slot="{ id, describedBy, invalid }" label="Type the reference again to confirm" :error="errors.confirm?.[0]">
                    <input :id="id" v-model="form.confirm" class="input mono" type="text" required maxlength="40" autocomplete="off" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <div class="row"><Btn type="submit" variant="danger" icon="trash" :disabled="busy">Purge for good</Btn></div>
            </form>
        </Panel>
    </div>
</template>
