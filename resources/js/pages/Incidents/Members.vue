<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Combobox from '@/components/ui/Combobox.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, conflictCodes, isStale } from '@/lib/api';
import type { ConflictField, Values } from '@/lib/conflict';
import { errorMessage, expiresIn, formatDate, plural } from '@/lib/format';
import { addRoles, parseRole, type Role, roleLabel, roles } from '@/lib/roles';
import { useAuth, useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ members: App.Data.MembersPageData }>();

const incident = useIncident();
const auth = useAuth();
const me = computed(() => auth.value.username);
const code = computed(() => incident.value.code);
const base = computed(() => `/api/incidents/${code.value}`);

const leads = computed(() => props.members.members.filter((row) => row.member.role === 'lead').length);
const isLastLead = (row: App.Data.MemberRowData): boolean => row.member.role === 'lead' && leads.value === 1;

const roleField: ConflictField<'role'>[] = [{ key: 'role', label: 'Role', kind: 'scalar', format: (v) => roleLabel[parseRole(String(v)) ?? 'viewer'] }];
const roleConflict = ref<{ row: App.Data.MemberRowData; mine: Role; current: App.Data.MemberData } | null>(null);
const refused = ref<{ username: string; message: string; evidence: string | undefined } | null>(null);
const addForm = reactive({ username: '', role: 'analyst' as Role });
const addErrors = ref<Record<string, string[]>>({});
const tokenForm = reactive({ slug: '', days: 30 });
const tokenErrors = ref<Record<string, string[]>>({});
const issued = ref<App.Data.AgentTokenIssued | null>(null);

function reload(): void {
    router.reload({ only: ['members', 'incident'] });
}

const fail = errorMessage;

/** The header action opens the form: scroll to it and put the cursor in Person. */
function openAddForm(): void {
    const form = document.getElementById('add-member');
    form?.scrollIntoView({ block: 'center' });
    form?.querySelector<HTMLInputElement>('input')?.focus();
}

/** Remove and Revoke ask first; this holds what the open confirmation is for. */
type Confirming = { kind: 'remove'; row: App.Data.MemberRowData } | { kind: 'revoke'; token: App.Data.AgentTokenData };
const confirming = ref<Confirming | null>(null);
const acting = ref(false);

async function confirmed(): Promise<void> {
    const step = confirming.value;
    if (step === null) {
        return;
    }
    acting.value = true;
    try {
        await (step.kind === 'remove' ? remove(step.row) : revoke(step.token));
    } finally {
        acting.value = false;
        confirming.value = null;
    }
}

async function setRole(row: App.Data.MemberRowData, event: Event): Promise<void> {
    const select = event.currentTarget;
    const role = select instanceof HTMLSelectElement ? parseRole(select.value) : undefined;
    if (!(select instanceof HTMLSelectElement) || role === undefined) {
        return;
    }
    refused.value = null;
    try {
        await api.patch(`${base.value}/members/${row.member.username}`, { version: row.member.version, role });
        toast(`${row.member.username} is now ${roleLabel[role]}.`);
    } catch (error) {
        if (isStale<App.Data.MemberData>(error)) {
            roleConflict.value = { row, mine: role, current: error.body.current };
        } else {
            refused.value = { username: row.member.username, message: fail(error), evidence: undefined };
        }
        select.value = row.member.role;
    }
    reload();
}

/** Reapply saves your role on the current version in one more call; a third writer gets a fresh dialog. */
async function reapplyRole(values: Values<'role'>, version: number): Promise<void> {
    const pending = roleConflict.value;
    roleConflict.value = null;
    if (pending === null) {
        return;
    }
    const role = parseRole(String(values.role)) ?? pending.mine;
    try {
        await api.patch(`${base.value}/members/${pending.row.member.username}`, { version, role });
        toast(`${pending.row.member.username} is now ${roleLabel[role]}.`);
    } catch (error) {
        if (isStale<App.Data.MemberData>(error)) {
            roleConflict.value = { row: pending.row, mine: pending.mine, current: error.body.current };
        } else {
            refused.value = { username: pending.row.member.username, message: fail(error), evidence: undefined };
        }
    }
    reload();
}

async function remove(row: App.Data.MemberRowData): Promise<void> {
    refused.value = null;
    try {
        await api.delete(`${base.value}/members/${row.member.username}?version=${row.member.version}`);
        toast(`${row.member.username} was removed.`);
    } catch (error) {
        refused.value = { username: row.member.username, message: fail(error), evidence: conflictCodes(error).find((code) => code.startsWith('EV-')) };
    }
    reload();
}

const people = ref<App.Data.PrincipalChoiceData[]>([]);
const choices = computed(() => {
    const members = new Set(props.members.members.map((row) => row.member.username));
    return people.value.filter((person) => !members.has(person.username));
});
const options = computed(() => choices.value.map((p) => ({ value: p.username, label: p.display_name })));
let searchTimer: ReturnType<typeof setTimeout> | null = null;
let searchTicket = 0;

/** Debounced directory lookup; a 403 (not a Lead or Admin) leaves the list empty and add() reports the refusal. */
function searchPeople(typed: string): void {
    if (searchTimer !== null) {
        clearTimeout(searchTimer);
    }
    const text = typed.trim();
    const mine = ++searchTicket;
    searchTimer = setTimeout(async () => {
        try {
            const found = await api.get<App.Data.PrincipalDirectoryData>(`/api/principals?q=${encodeURIComponent(text)}&limit=10`);
            if (mine === searchTicket) {
                people.value = found.principals;
            }
        } catch {
            if (mine === searchTicket) {
                people.value = [];
            }
        }
    }, 200);
}

async function add(): Promise<void> {
    if (!people.value.some((person) => person.username === addForm.username)) {
        addErrors.value = { username: ['Choose a person from the list.'] };
        return;
    }
    addErrors.value = {};
    try {
        await api.post(`${base.value}/members`, { ...addForm });
        toast(`${addForm.username} was added.`);
        addForm.username = '';
        reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            addErrors.value = error.errors;
        } else {
            addErrors.value = { username: [fail(error)] };
        }
    }
}

async function mint(): Promise<void> {
    tokenErrors.value = {};
    const expires = new Date(Date.now() + tokenForm.days * 86_400_000).toISOString();
    try {
        issued.value = await api.post<App.Data.AgentTokenIssued>(`${base.value}/agent-tokens`, { agent: `agent:${tokenForm.slug}`, expires_at: expires });
        tokenForm.slug = '';
        reload();
    } catch (error) {
        tokenErrors.value = error instanceof ApiError && error.status === 422 ? error.errors : { agent: [fail(error)] };
    }
}

async function revoke(token: App.Data.AgentTokenData): Promise<void> {
    try {
        await api.delete(`${base.value}/agent-tokens/${token.id}?version=${token.version}`);
        toast(`The token for ${token.agent} was revoked.`);
    } catch (error) {
        toast(fail(error), 'bad');
    }
    reload();
}

function tokenSub(token: App.Data.AgentTokenData): string {
    if (token.status === 'revoked' && token.revoked_at) {
        return `Revoked ${formatDate(token.revoked_at)}`;
    }
    if (token.status === 'active') {
        return `Expires ${expiresIn(token.expires_at)}`;
    }
    const days = Math.round((new Date(token.expires_at).getTime() - new Date(token.issued_at).getTime()) / 86_400_000);
    return `Created ${formatDate(token.issued_at)}, ${plural(days, 'day')}`;
}
</script>

<template>
    <ConflictDialog
        v-if="roleConflict"
        open
        noun="Member"
        :code="roleConflict.row.member.username"
        :fields="roleField"
        :base="{ role: roleConflict.row.member.role }"
        :mine="{ role: roleConflict.mine }"
        :current="{ role: roleConflict.current.role }"
        :base-version="roleConflict.row.member.version"
        :current-version="roleConflict.current.version"
        @reapply="reapplyRole"
        @keep="roleConflict = null"
        @close="roleConflict = null"
    />
    <PageHeader :crumbs="[{ label: code, href: `/incidents/${code}` }, { label: 'Members' }]" title="Members and Agents">
        <template #meta>
            <StateBadge :table="states.incidentStatus" :state="incident.status" />
            <span>Only a Lead can change members. Admins see no Incident contents unless added.</span>
        </template>
        <template v-if="members.can_manage" #actions><Btn variant="primary" icon="plus" @click="openAddForm">Add member</Btn></template>
    </PageHeader>

    <Alert class="mb-16"><p>Only one Lead. The last Lead cannot be removed or demoted until another member is made Lead. Restricted Evidence is visible only to the members named on it; change the names from the Evidence item.</p></Alert>

    <DataTable :caption="`Members of ${code}`">
        <template #head>
            <tr>
                <th scope="col">Member</th><th scope="col">Role</th><th scope="col">Added by</th><th scope="col" class="nowrap">Added (UTC)</th>
                <th v-if="members.can_manage" scope="col" class="hide-narrow">Restricted Evidence</th><th v-if="members.can_manage" scope="col" class="num">Actions</th>
            </tr>
        </template>
        <template v-for="row in members.members" :key="row.member.username">
            <tr>
                <td><Author :username="row.member.username" /><span v-if="row.member.username === me" class="sub">you</span></td>
                <td>
                    <select v-if="members.can_manage" class="select select--inline select--role" :aria-label="`Role of ${row.member.username}`" :disabled="isLastLead(row)" :value="row.member.role" @change="setRole(row, $event)">
                        <option v-for="role in roles" :key="role" :value="role">{{ roleLabel[role] }}</option>
                    </select>
                    <Badge v-else :tone="row.member.role === 'lead' ? 'accent' : 'plain'">{{ roleLabel[row.member.role] }}</Badge>
                    <span v-if="isLastLead(row)" class="sub">Last Lead. Make another member Lead first.</span>
                </td>
                <td><span v-if="row.member.added_by === row.member.username" class="muted" title="Added when the Incident was opened">System</span><Author v-else :username="row.member.added_by" /></td>
                <td class="nowrap"><Time :at="row.member.added_at" /></td>
                <td v-if="members.can_manage" class="hide-narrow">
                    <Badge v-for="evidence in row.restricted" :key="evidence" tone="info" icon="lock">{{ evidence }} named</Badge>
                    <span v-if="row.restricted.length === 0" class="muted">none</span>
                </td>
                <td v-if="members.can_manage" class="num">
                    <Btn size="sm" variant="danger-outline" icon="trash" :disabled="isLastLead(row)" @click="confirming = { kind: 'remove', row }">Remove<span class="sr"> {{ row.member.username }}</span></Btn>
                </td>
            </tr>
            <tr v-if="refused?.username === row.member.username">
                <td :colspan="members.can_manage ? 6 : 4" class="no-pad">
                    <Alert tone="bad" role="alert" class="alert--flush">
                        <p><b>{{ row.member.username }} was not changed.</b> {{ refused.message }}</p>
                        <template v-if="refused.evidence" #action><Btn size="sm" :href="`/incidents/${code}/evidence/${refused.evidence}`">Open {{ refused.evidence }}</Btn></template>
                    </Alert>
                </td>
            </tr>
        </template>
    </DataTable>

    <Panel v-if="members.can_manage" id="add-member" title="Add member" class="mt-20">
        <form class="form-grid grid-form" @submit.prevent="add">
            <Field v-slot="{ id, describedBy, invalid }" label="Person" hint="Start typing a name or username and choose from the list. Admins have no Incident access until added here." :error="addErrors.username?.[0]">
                <Combobox :id="id" v-model="addForm.username" label="People" :options="options" :described-by="describedBy" :invalid="invalid" placeholder="Choose a person" @search="searchPeople" />
            </Field>
            <Field v-slot="{ id }" label="Role" :error="addErrors.role?.[0]">
                <select :id="id" v-model="addForm.role" class="select select--role"><option v-for="role in addRoles" :key="role" :value="role">{{ roleLabel[role] }}</option></select>
            </Field>
            <div class="field field--action"><span class="label" aria-hidden="true">&nbsp;</span><Btn type="submit">Add member</Btn></div>
        </form>
    </Panel>

    <template v-if="members.can_tokens">
        <div id="agent-tokens" class="section-title section-title--wrap">
            <h2>Agent tokens</h2>
            <span class="small muted">Agents act as Analysts in this Incident only. Their claims start Proposed and they cannot review.</span>
        </div>

        <Alert v-if="issued" tone="accent" role="status" class="mb-16">
            <p><b>Token created for {{ issued.agent }}.</b> You will not see this token again. Copy it now and store it in the Agent's configuration. Expires {{ formatDate(issued.expires_at) }}.</p>
            <div class="copy mt-8 w-full">
                <input class="input mono" type="text" readonly :value="issued.token" aria-label="Agent token" />
                <CopyButton :text="issued.token" />
            </div>
        </Alert>

        <DataTable :caption="`Agent tokens bound to ${code}`">
            <template #head>
                <tr>
                    <th scope="col">Agent</th><th scope="col" class="hide-narrow">Created by</th><th scope="col">Expires (UTC)</th><th scope="col">Last used</th>
                    <th scope="col" class="num hide-narrow">Uses</th><th scope="col">Status</th><th scope="col" class="num">Actions</th>
                </tr>
            </template>
            <tr v-for="token in members.tokens" :key="token.id">
                <td><Author :username="token.agent" /></td>
                <td class="hide-narrow"><Author :username="token.issued_by" /></td>
                <td class="nowrap"><Time :at="token.expires_at" /><span class="sub">{{ tokenSub(token) }}</span></td>
                <td class="nowrap"><Time v-if="token.last_used_at" :at="token.last_used_at" /><span v-else class="muted">never</span></td>
                <td class="num hide-narrow">{{ token.use_count }}</td>
                <td><StateBadge :table="states.tokenStatus" :state="token.status" /></td>
                <td class="num"><Btn v-if="token.status === 'active'" size="sm" variant="danger-outline" icon="trash" @click="confirming = { kind: 'revoke', token }">Revoke token<span class="sr"> for {{ token.agent }}</span></Btn></td>
            </tr>
        </DataTable>

        <Panel v-if="members.can_mint_tokens" title="Mint Agent token" class="mt-20">
            <form class="form-grid grid-form" @submit.prevent="mint">
                <Field v-slot="{ id, describedBy, invalid }" label="Agent slug" :hint="`Becomes agent:${tokenForm.slug || 'name'}, created on first token.`" :error="tokenErrors.agent?.[0]">
                    <input :id="id" v-model="tokenForm.slug" class="input mono" type="text" required pattern="[a-z0-9][a-z0-9\-]*" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Field v-slot="{ id }" label="Expires in (days)" hint="At most 90 days." :error="tokenErrors.expires_at?.[0]">
                    <input :id="id" v-model.number="tokenForm.days" class="input" type="number" min="1" max="90" />
                </Field>
                <div class="field field--action"><span class="label" aria-hidden="true">&nbsp;</span><Btn type="submit" icon="key">Create token</Btn></div>
            </form>
        </Panel>
    </template>

    <ConfirmDialog
        :open="confirming !== null"
        :title="confirming?.kind === 'remove' ? `Remove ${confirming.row.member.username}` : confirming?.kind === 'revoke' ? `Revoke token for ${confirming.token.agent}` : ''"
        :confirm="confirming?.kind === 'remove' ? 'Remove member' : 'Revoke token'"
        :busy="acting"
        @confirm="confirmed"
        @close="confirming = null"
    >
        <p v-if="confirming?.kind === 'remove'">{{ confirming.row.member.username }} loses access to {{ code }} at once. Restricted Evidence they are named on may block this; you will be told which.</p>
        <p v-else-if="confirming?.kind === 'revoke'">The Agent {{ confirming.token.agent }} can no longer use this token. This cannot be undone; mint a new token to restore access.</p>
    </ConfirmDialog>
</template>
