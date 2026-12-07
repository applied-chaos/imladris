<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import SettingsHeader from '@/components/settings/SettingsHeader.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Combobox from '@/components/ui/Combobox.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, conflictCodes, isStale } from '@/lib/api';
import type { ConflictField, Values } from '@/lib/conflict';
import { errorMessage } from '@/lib/format';
import { addRoles, parseRole, type Role, roleLabel, roles } from '@/lib/roles';
import { useAuth, useIncident } from '@/lib/shared';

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

function reload(): void {
    router.reload({ only: ['members', 'incident'] });
}

const fail = errorMessage;

/** Remove asks first; this holds the member it is for. */
type Confirming = { kind: 'remove'; row: App.Data.MemberRowData };
const confirming = ref<Confirming | null>(null);
const acting = ref(false);

async function confirmed(): Promise<void> {
    const step = confirming.value;
    if (step === null) {
        return;
    }
    acting.value = true;
    try {
        await remove(step.row);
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
    <SettingsHeader current="members" />

    <SettingsSection id="members" title="Members">
        <template #summary>Only a Lead can change members. There is always one Lead: make another member Lead before the last one leaves. Admins see nothing here until added.</template>
    <DataTable :caption="`Members of ${code}`">
        <template #head>
            <tr>
                <th scope="col">Member</th><th scope="col">Role</th><th scope="col">Added by</th><th scope="col" class="nowrap">Added (UTC)</th>
                <th v-if="members.can_manage" scope="col" class="hide-narrow">Restricted Evidence</th><th v-if="members.can_manage" scope="col" class="num">Actions</th>
            </tr>
        </template>
        <template v-for="row in members.members" :key="row.member.username">
            <tr>
                <td><Author :username="row.member.username" :avatar-url="row.member.avatar_url" /><span v-if="row.member.username === me" class="sub">you</span></td>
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

        <p class="small muted mt-8">Restricted Evidence is visible only to the members named on it; change the names on the Evidence item.</p>

        <form v-if="members.can_manage" class="inline-form" aria-label="Add member" @submit.prevent="add">
            <Field v-slot="{ id, describedBy, invalid }" class="grow" label="Add a person" hint="Type a name or username." :error="addErrors.username?.[0]">
                <Combobox :id="id" v-model="addForm.username" label="People" :options="options" :described-by="describedBy" :invalid="invalid" placeholder="Choose a person" @search="searchPeople" />
            </Field>
            <Field v-slot="{ id }" label="Role" :error="addErrors.role?.[0]">
                <select :id="id" v-model="addForm.role" class="select select--role"><option v-for="role in addRoles" :key="role" :value="role">{{ roleLabel[role] }}</option></select>
            </Field>
            <Btn variant="primary" type="submit" icon="plus" class="inline-submit">Add member</Btn>
        </form>
    </SettingsSection>

    <ConfirmDialog :open="confirming !== null" :title="confirming ? `Remove ${confirming.row.member.username}` : ''" confirm="Remove member" :busy="acting" @confirm="confirmed" @close="confirming = null">
        <p v-if="confirming">{{ confirming.row.member.username }} loses access to {{ code }} at once. Restricted Evidence they are named on may block this; you will be told which.</p>
    </ConfirmDialog>
</template>

<style scoped>
.inline-form { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 12px 16px; margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--line); }
.inline-form .grow { flex: 1 1 280px; max-width: 480px; }
.inline-submit { margin-top: 27px; }
</style>
