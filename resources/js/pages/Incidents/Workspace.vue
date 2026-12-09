<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ActionList from '@/components/actions/ActionList.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import VulnerabilityInstanceList from '@/components/vulnerabilities/VulnerabilityInstanceList.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { flattenTree, grantableRoles, roleLabels } from '@/lib/incidents';

defineOptions({ layout: GlobalLayout });

type Grant = App.Data.RoleGrantData;
type Role = App.Incidents.Role;

const props = defineProps<{ workspace: App.Data.IncidentWorkspaceData; actions: App.Data.ActionPage | null; vulnerabilities: App.Data.VulnerabilityInstancePage | null }>();

const crumbs = computed(() => (selected.value ? [{ label: 'Incidents', href: '/incidents' }, { label: selected.value.reference }] : []));
const rows = computed(() => flattenTree(props.workspace.incidents));
const selected = computed(() => props.workspace.selected);
const canCreateSub = computed(() => selected.value?.capabilities.includes('incident.create') ?? false);
const canReadEvidence = computed(() => selected.value?.capabilities.includes('evidence.read') ?? false);
const canReadInvestigations = computed(() => selected.value?.capabilities.includes('investigation.read') ?? false);
const canReadReports = computed(() => selected.value?.capabilities.includes('report.read') ?? false);
const canReadTimeline = computed(() => selected.value?.capabilities.includes('timeline.read') ?? false);
const canReadAssertions = computed(() => selected.value?.capabilities.includes('assertion.read') ?? false);
const canGrant = computed(() => selected.value?.capabilities.includes('role.grant') ?? false);
const roleOptions = computed(() => grantableRoles(props.workspace.can_create_top_level));

const top = reactive({ title: '', summary: '' });
const sub = reactive({ title: '', summary: '' });
const grantForm = reactive<{ principal: string; role: Role }>({ principal: '', role: 'investigator' });
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const busy = ref(false);
const revoking = ref<Grant | null>(null);

function reset(): void {
    errors.value = {};
    failure.value = '';
}

function fail(error: unknown, what: string): void {
    if (error instanceof ApiError && error.status === 422) {
        errors.value = error.errors;
    } else if (isStale<Grant>(error)) {
        failure.value = 'Someone else changed that grant first. The list has been refreshed.';
        router.reload();
    } else {
        failure.value = error instanceof ApiError ? error.message : `${what}: ${errorMessage(error)}`;
    }
}

async function run(what: string, action: () => Promise<void>): Promise<void> {
    reset();
    busy.value = true;
    try {
        await action();
    } catch (error) {
        fail(error, what);
    } finally {
        busy.value = false;
    }
}

function createTop(): Promise<void> {
    return run('The Incident was not created', async () => {
        const created = await api.post<App.Data.IncidentData>('/api/v1/incidents', { title: top.title, summary: top.summary });
        toast(`${created.reference} created.`);
        top.title = top.summary = '';
        router.visit(`/incidents/${created.reference}`);
    });
}

function createSub(): Promise<void> {
    const parent = selected.value;
    if (parent === null) {
        return Promise.resolve();
    }
    return run('The sub-incident was not created', async () => {
        const created = await api.post<App.Data.IncidentData>(`/api/v1/incidents/${parent.reference}/sub-incidents`, { title: sub.title, summary: sub.summary });
        toast(`${created.reference} created under ${parent.reference}.`);
        sub.title = sub.summary = '';
        router.visit(`/incidents/${created.reference}`);
    });
}

function grant(): Promise<void> {
    const on = selected.value;
    if (on === null) {
        return Promise.resolve();
    }
    return run('The Role was not granted', async () => {
        await api.post(`/api/v1/incidents/${on.reference}/grants`, { principal: grantForm.principal, role: grantForm.role });
        toast(`${grantForm.principal} is now ${roleLabels[grantForm.role]} on ${on.reference}.`);
        grantForm.principal = '';
        router.reload();
    });
}

function revoke(): Promise<void> {
    const held = revoking.value;
    if (held === null) {
        return Promise.resolve();
    }
    return run('The Role was not revoked', async () => {
        try {
            await api.delete(`/api/v1/incidents/${held.incident_id}/grants/${held.id}?version=${held.version}`);
            toast(`${held.username} is no longer ${roleLabels[held.role]} on ${held.incident_reference}.`);
            router.reload();
        } finally {
            revoking.value = null;
        }
    });
}
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="selected ? `${selected.reference} ${selected.title}` : 'Incidents'" />
    <div class="stack">
        <Explainer id="incidents">A Role on an Incident applies to every sub-incident under it. You see the Incidents you hold a Role on, and Administrators see all of them.</Explainer>
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>

        <div class="incident-grid">
            <Panel title="Incidents" :count="workspace.incidents.length" bare>
                <ul v-if="rows.length > 0" class="incident-tree">
                    <li v-for="row in rows" :key="row.incident.id" :style="{ paddingLeft: `${row.depth * 20 + 16}px` }">
                        <Link :href="`/incidents/${row.incident.reference}`" :aria-current="selected?.id === row.incident.id ? 'page' : undefined" :class="{ current: selected?.id === row.incident.id }">
                            <span class="mono">{{ row.incident.reference }}</span> {{ row.incident.title }}
                        </Link>
                    </li>
                </ul>
                <EmptyState v-else title="No Incidents yet" icon="lock">
                    <p v-if="workspace.can_create_top_level">Create the first Incident below, then grant Roles on it.</p>
                    <p v-else>You do not hold a Role on any Incident. An Administrator or an Investigator can grant you one.</p>
                </EmptyState>
                <template v-if="workspace.can_create_top_level" #foot>
                    <form class="stack stack--sm" @submit.prevent="createTop">
                        <Field v-slot="{ id, describedBy, invalid }" label="New top-level Incident" :error="errors.title?.[0]">
                            <input :id="id" v-model="top.title" class="input" required maxlength="200" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <Field v-slot="{ id, describedBy, invalid }" label="Summary" :error="errors.summary?.[0]" optional>
                            <textarea :id="id" v-model="top.summary" class="input" rows="2" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <div><Btn type="submit" variant="primary" icon="plus" :disabled="busy">Create Incident</Btn></div>
                    </form>
                </template>
            </Panel>

            <div v-if="selected" class="stack">
                <Panel title="Incident">
                    <p v-if="selected.summary">{{ selected.summary }}</p>
                    <p v-else class="muted">No summary.</p>
                    <div class="row row--wrap">
                        <span class="muted">Your Roles:</span>
                        <Badge v-for="role in selected.roles" :key="role" tone="accent">{{ roleLabels[role] }}</Badge>
                        <Badge v-if="selected.roles.length === 0" tone="plain">None (Administrator)</Badge>
                        <span class="muted">Created</span><Time :at="selected.created_at" />
                        <template v-if="selected.parent_reference">
                            <span class="muted">Under</span><Link :href="`/incidents/${selected.parent_reference}`" class="mono">{{ selected.parent_reference }}</Link>
                        </template>
                        <Link v-if="canReadEvidence" :href="`/incidents/${selected.reference}/evidence`">Evidence</Link>
                        <Link v-if="canReadTimeline" :href="`/incidents/${selected.reference}/timeline`">Timeline</Link>
                        <Link v-if="canReadAssertions" :href="`/incidents/${selected.reference}/assertions`">Assertions</Link>
                        <Link v-if="canReadAssertions" :href="`/incidents/${selected.reference}/review`">Review queue</Link>
                        <Link v-if="canReadInvestigations" :href="`/incidents/${selected.reference}/investigations`">Investigations</Link>
                        <Link v-if="canReadReports" :href="`/incidents/${selected.reference}/reports`">Reports</Link>
                    </div>
                </Panel>

                <ActionList v-if="actions" :page="actions" />
                <VulnerabilityInstanceList v-if="vulnerabilities" :page="vulnerabilities" />

                <Panel title="Role Grants" :count="workspace.grants.length" bare>
                    <DataTable v-if="workspace.grants.length > 0" caption="Role Grants in force on this Incident">
                        <template #head>
                            <tr>
                                <th scope="col">Person</th><th scope="col">Role</th><th scope="col">Held on</th><th scope="col">Granted by</th>
                                <th scope="col">Granted (UTC)</th><th v-if="canGrant" scope="col" class="num">Actions</th>
                            </tr>
                        </template>
                        <tr v-for="held in workspace.grants" :key="held.id">
                            <td>{{ held.display_name }} <span class="muted mono">{{ held.username }}</span></td>
                            <td>{{ roleLabels[held.role] }}</td>
                            <td><Badge v-if="held.inherited" tone="plain">Inherited from {{ held.incident_reference }}</Badge><span v-else>This Incident</span></td>
                            <td>{{ held.granted_by ?? '-' }}</td>
                            <td class="nowrap"><Time :at="held.granted_at" /></td>
                            <td v-if="canGrant" class="num">
                                <Btn v-if="!held.inherited && (held.role !== 'reviewer' || workspace.can_create_top_level)" size="sm" variant="danger-outline" icon="trash" :disabled="busy" @click="revoking = held">
                                    Revoke<span class="sr"> {{ roleLabels[held.role] }} from {{ held.username }}</span>
                                </Btn>
                            </td>
                        </tr>
                    </DataTable>
                    <EmptyState v-else title="No one holds a Role here">
                        <p>Grant a Role below; Administrators and Investigators can.</p>
                    </EmptyState>
                    <template v-if="canGrant" #foot>
                        <form class="row row--wrap row--top incident-fields" @submit.prevent="grant">
                            <Field v-slot="{ id, describedBy, invalid }" label="Username" hint="They must have signed in once." :error="errors.principal?.[0]">
                                <input :id="id" v-model="grantForm.principal" class="input" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                            </Field>
                            <Field v-slot="{ id, describedBy, invalid }" label="Role" :error="errors.role?.[0]">
                                <select :id="id" v-model="grantForm.role" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                                    <option v-for="role in roleOptions" :key="role" :value="role">{{ roleLabels[role] }}</option>
                                </select>
                            </Field>
                            <div class="incident-submit"><Btn type="submit" variant="primary" icon="plus" :disabled="busy">Grant Role</Btn></div>
                        </form>
                    </template>
                </Panel>

                <Panel v-if="canCreateSub" title="New sub-incident">
                    <form class="stack stack--sm" @submit.prevent="createSub">
                        <Field v-slot="{ id, describedBy, invalid }" :label="`Title (under ${selected.reference})`" :error="errors.title?.[0]">
                            <input :id="id" v-model="sub.title" class="input" required maxlength="200" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <Field v-slot="{ id, describedBy, invalid }" label="Summary" :error="errors.summary?.[0]" optional>
                            <textarea :id="id" v-model="sub.summary" class="input" rows="2" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <div><Btn type="submit" variant="primary" icon="plus" :disabled="busy">Create sub-incident</Btn></div>
                    </form>
                </Panel>
            </div>
            <EmptyState v-else title="Select an Incident" icon="lock">
                <p>Pick one from the tree to see who holds Roles on it.</p>
            </EmptyState>
        </div>
    </div>

    <ConfirmDialog :open="revoking !== null" :title="revoking ? `Revoke ${roleLabels[revoking.role]}` : ''" confirm="Revoke Role" :busy="busy" @confirm="revoke" @close="revoking = null">
        <p v-if="revoking">{{ revoking.username }} loses the {{ roleLabels[revoking.role] }} Role on {{ revoking.incident_reference }} and its sub-incidents. The grant stays in the audit log.</p>
    </ConfirmDialog>
</template>

<style scoped>
.incident-grid { display: grid; grid-template-columns: minmax(240px, 1fr) minmax(0, 2fr); gap: 16px; align-items: start; }
.incident-tree { list-style: none; margin: 0; padding: 8px 0; }
.incident-tree li { padding-top: 4px; padding-bottom: 4px; padding-right: 16px; }
.incident-tree a.current { font-weight: 600; }
.incident-fields { gap: 16px; }
.incident-fields > :deep(.field) { flex: 1 1 200px; max-width: 32ch; }
.incident-submit { align-self: flex-end; }
@media (max-width: 800px) { .incident-grid { grid-template-columns: 1fr; } }
</style>
