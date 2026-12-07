<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import SettingsHeader from '@/components/settings/SettingsHeader.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage, expiresIn, formatDate, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

defineProps<{ members: App.Data.MembersPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const base = computed(() => `/api/incidents/${code.value}`);
const tokenForm = reactive({ slug: '', days: 30 });
const tokenErrors = ref<Record<string, string[]>>({});
const issued = ref<App.Data.AgentTokenIssued | null>(null);
const confirming = ref<App.Data.AgentTokenData | null>(null);
const acting = ref(false);
const fail = errorMessage;

function reload(): void {
    router.reload({ only: ['members', 'incident'] });
}

async function confirmed(): Promise<void> {
    const token = confirming.value;
    if (token === null) {
        return;
    }
    acting.value = true;
    try {
        await revoke(token);
    } finally {
        acting.value = false;
        confirming.value = null;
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
    <SettingsHeader current="agents" />

    <SettingsSection id="agent-tokens" title="Agent tokens">
        <template #summary>An Agent acts as an Analyst in this Incident only. Its claims start Proposed, and it cannot review.</template>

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
                <td class="num"><Btn v-if="token.status === 'active'" size="sm" variant="danger-outline" icon="trash" @click="confirming = token">Revoke token<span class="sr"> for {{ token.agent }}</span></Btn></td>
            </tr>
            <tr v-if="members.tokens.length === 0"><td colspan="7" class="muted small">No Agent tokens yet.</td></tr>
        </DataTable>

        <form v-if="members.can_mint_tokens" class="inline-form" aria-label="Create Agent token" @submit.prevent="mint">
            <Field v-slot="{ id, describedBy, invalid }" class="grow" label="New token for Agent" :hint="`Shown as agent:${tokenForm.slug || 'enrichment'}. Lower-case letters, digits and hyphens.`" :error="tokenErrors.agent?.[0]">
                <input :id="id" v-model="tokenForm.slug" class="input mono" type="text" required pattern="[a-z0-9][a-z0-9\-]*" placeholder="Agent name, e.g. enrichment" :aria-describedby="describedBy" :aria-invalid="invalid" />
            </Field>
            <Field v-slot="{ id }" label="Expires in (days)" hint="At most 90." :error="tokenErrors.expires_at?.[0]">
                <input :id="id" v-model.number="tokenForm.days" class="input input--num" type="number" min="1" max="90" />
            </Field>
            <Btn variant="primary" type="submit" icon="key" class="inline-submit">Create token</Btn>
        </form>
    </SettingsSection>

    <p v-if="!members.can_tokens" class="small muted">Only an Analyst or Lead who is a person can see the Agent tokens.</p>

    <ConfirmDialog :open="confirming !== null" :title="confirming ? `Revoke token for ${confirming.agent}` : ''" confirm="Revoke token" :busy="acting" @confirm="confirmed" @close="confirming = null">
        <p v-if="confirming">The Agent {{ confirming.agent }} can no longer use this token. This cannot be undone; mint a new token to restore access.</p>
    </ConfirmDialog>
</template>

<style scoped>
.inline-form { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 12px 16px; margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--line); }
.inline-form .grow { flex: 1 1 280px; max-width: 480px; }
.inline-submit { margin-top: 27px; }
</style>
