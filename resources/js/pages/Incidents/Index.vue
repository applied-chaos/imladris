<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { type Pap, papOptions, type Tlp, tlpOptions } from '@/components/markings/markings';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { capitalise, errorMessage } from '@/lib/format';
import * as states from '@/lib/states';
import { statesOf } from '@/lib/states';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ incidents: App.Data.IncidentRowData[]; defaults: App.Data.SettingsData }>();

const STATUSES = statesOf(states.incidentStatus);
const query = ref('');
const status = ref('all');
const options = computed(() => [
    { value: 'all', label: 'All', count: props.incidents.length },
    ...STATUSES.map((value) => ({ value, label: capitalise(value), count: props.incidents.filter((row) => row.incident.status === value).length })),
]);
const shown = computed(() => {
    const needle = query.value.trim().toLowerCase();
    return props.incidents.filter(
        ({ incident }) =>
            (status.value === 'all' || incident.status === status.value) &&
            (needle === '' || incident.code.toLowerCase().includes(needle) || incident.title.toLowerCase().includes(needle)),
    );
});

const dialog = ref(false);
const form = reactive<{ title: string; summary: string; default_tlp: Tlp; default_pap: Pap }>({
    title: '',
    summary: '',
    default_tlp: props.defaults.default_tlp,
    default_pap: props.defaults.default_pap,
});
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const saving = ref(false);

function open(): void {
    Object.assign(form, { title: '', summary: '', default_tlp: props.defaults.default_tlp, default_pap: props.defaults.default_pap });
    errors.value = {};
    failure.value = '';
    dialog.value = true;
}

async function create(): Promise<void> {
    saving.value = true;
    errors.value = {};
    failure.value = '';
    try {
        const created = await api.post<App.Data.IncidentData>('/api/incidents', { ...form });
        router.visit(incidentPath(created.code));
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            failure.value = `The Incident was not created: ${errorMessage(error)}`;
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <PageHeader title="Incidents">
        <template #meta><span>Incidents you are a member of. Admins see no Incident unless added.</span></template>
        <template #actions><Btn variant="primary" icon="plus" @click="open">New Incident</Btn></template>
    </PageHeader>

    <div class="toolbar">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="query" class="input" type="search" placeholder="Search code or title" aria-label="Search Incidents" />
        </label>
        <Segmented v-model="status" label="Incident Status" :options="options" />
    </div>

    <DataTable caption="Incidents you are a member of, newest code first">
        <template #head>
            <tr>
                <th scope="col">Code</th><th scope="col">Title</th><th scope="col">Incident Status</th><th scope="col" class="hide-narrow">Default markings</th><th scope="col">Lead</th>
                <th scope="col" class="num hide-narrow">Members</th><th scope="col" class="num" title="Proposed claims awaiting a decision">To review</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-for="row in shown" :key="row.incident.code">
            <td><Link class="code nowrap" :href="incidentPath(row.incident.code)">{{ row.incident.code }}</Link></td>
            <td class="wrap">
                <Link :href="incidentPath(row.incident.code)">{{ row.incident.title }}</Link>
                <span v-if="row.incident.retention" class="sub">Read-only. Retention Period {{ row.incident.retention.years }} years</span>
            </td>
            <td><StateBadge :table="states.incidentStatus" :state="row.incident.status" /></td>
            <td class="hide-narrow"><MarkingGroup :tlp="row.incident.default_tlp" :pap="row.incident.default_pap" /></td>
            <td><Author v-if="row.lead" :username="row.lead" /></td>
            <td class="num hide-narrow">{{ row.incident.counts.members }}</td>
            <td class="num">
                <span v-if="row.to_review === 0" class="muted">0</span>
                <Btn v-else size="sm" :href="incidentPath(row.incident.code, 'review')">{{ row.to_review }}</Btn>
            </td>
            <td class="num"><Time :at="row.incident.last_activity_at" /></td>
        </tr>
        <template #foot>{{ shown.length }} of {{ incidents.length }} Incidents shown.</template>
    </DataTable>

    <Dialog :open="dialog" title="New Incident" @close="dialog = false">
        <form @submit.prevent="create">
            <div class="dialog-body">
                <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
                <Field v-slot="{ id, describedBy, invalid }" label="Title" :error="errors.title?.[0]">
                    <input :id="id" v-model="form.title" class="input" :class="{ 'is-invalid': invalid }" type="text" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Field v-slot="{ id }" label="Summary" optional :error="errors.summary?.[0]">
                    <textarea :id="id" v-model="form.summary" class="textarea" rows="3" placeholder="What was reported, and by whom"></textarea>
                </Field>
                <div class="form-grid">
                    <Field v-slot="{ id }" label="Default TLP" :error="errors.default_tlp?.[0]">
                        <select :id="id" v-model="form.default_tlp" class="select"><option v-for="tlp in tlpOptions" :key="tlp.value" :value="tlp.value">TLP:{{ tlp.value }}</option></select>
                    </Field>
                    <Field v-slot="{ id }" label="Default PAP" :error="errors.default_pap?.[0]">
                        <select :id="id" v-model="form.default_pap" class="select"><option v-for="pap in papOptions" :key="pap.value" :value="pap.value">PAP:{{ pap.value }}</option></select>
                    </Field>
                    <p class="hint full">Preset from the system setting ({{ defaults.default_tlp }}/{{ defaults.default_pap }}). Records inherit these markings unless they carry their own; only a Lead can loosen a record later.</p>
                </div>
                <Alert><p>You become the Lead of this Incident. Add Analysts and Viewers from Members afterwards.</p></Alert>
            </div>
            <div class="dialog-foot">
                <Btn @click="dialog = false">Cancel</Btn>
                <Btn variant="primary" type="submit" :disabled="saving">Create Incident</Btn>
            </div>
        </form>
    </Dialog>
</template>
