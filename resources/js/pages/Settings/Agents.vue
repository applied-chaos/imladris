<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Tabs from '@/components/ui/Tabs.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { settingsTabs } from '@/lib/nav';
import { trackLabels, trackOrder } from '@/lib/timeline';

defineOptions({ layout: GlobalLayout });

type Agent = App.Data.AgentData;
type Token = App.Data.AgentTokenData;

defineProps<{ agents: Agent[] }>();

const scopeOptions = [
    { value: 'agent:read', label: 'Read' },
    { value: 'agent:write', label: 'Read and write' },
];

const create = reactive({ username: '', display_name: '' });
const issue = reactive<{ name: string; scope: string }>({ name: '', scope: 'agent:write' });
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const busy = ref(false);
const selected = ref<Agent | null>(null);
const tokens = ref<Token[]>([]);
const secret = ref<{ agent: string; name: string; token: string } | null>(null);
const revoking = ref<Token | null>(null);

const scopeLabel = computed(() => (scope: string) => (scope === 'agent:write' ? 'Read and write' : 'Read'));

function reset(): void {
    errors.value = {};
    failure.value = '';
}

function fail(error: unknown, what: string): void {
    if (error instanceof ApiError && error.status === 422) {
        errors.value = error.errors;
    } else {
        failure.value = error instanceof ApiError ? error.message : `${what}: ${errorMessage(error)}`;
    }
}

async function loadTokens(agent: Agent): Promise<void> {
    const page = await api.get<App.Data.AgentTokenPage>(`/api/v1/agents/${agent.id}/tokens`);
    tokens.value = page.data;
}

async function open(agent: Agent): Promise<void> {
    reset();
    secret.value = null;
    selected.value = agent;
    try {
        await loadTokens(agent);
    } catch (error) {
        fail(error, 'Tokens could not be loaded');
    }
}

async function createAgent(): Promise<void> {
    reset();
    busy.value = true;
    try {
        await api.post<App.Data.AgentData>('/api/v1/agents', { username: create.username, display_name: create.display_name });
        toast(`Agent ${create.username} created. Issue it a token, then grant it a Role on an Incident.`);
        create.username = '';
        create.display_name = '';
        router.reload();
    } catch (error) {
        fail(error, 'The Agent was not created');
    } finally {
        busy.value = false;
    }
}

async function setTrack(agent: Agent, value: string): Promise<void> {
    reset();
    busy.value = true;
    try {
        await api.patch<App.Data.AgentData>(`/api/v1/agents/${agent.id}`, { default_track: value === '' ? null : value });
        toast(`${agent.username} default track: ${value === '' ? 'none' : trackLabels[value as App.Timeline.Track]}.`);
        router.reload();
    } catch (error) {
        fail(error, 'The default track was not changed');
    } finally {
        busy.value = false;
    }
}

async function issueToken(): Promise<void> {
    const agent = selected.value;
    if (agent === null) {
        return;
    }
    reset();
    busy.value = true;
    try {
        const issued = await api.post<App.Data.IssuedAgentToken>(`/api/v1/agents/${agent.id}/tokens`, { name: issue.name, scopes: [issue.scope] });
        secret.value = { agent: agent.username, name: issue.name, token: issued.token };
        issue.name = '';
        await loadTokens(agent);
        router.reload();
    } catch (error) {
        fail(error, 'The token was not issued');
    } finally {
        busy.value = false;
    }
}

async function revoke(): Promise<void> {
    const agent = selected.value;
    const token = revoking.value;
    if (agent === null || token === null) {
        return;
    }
    reset();
    busy.value = true;
    try {
        await api.delete(`/api/v1/agents/${agent.id}/tokens/${token.id}`);
        toast(`Token ${token.name} revoked.`);
        await loadTokens(agent);
        router.reload();
    } catch (error) {
        fail(error, 'The token was not revoked');
    } finally {
        revoking.value = null;
        busy.value = false;
    }
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'System settings', href: '/settings' }, { label: 'Agents' }]" title="Agents" />
    <div class="stack">
        <Tabs model-value="agents" :tabs="settingsTabs" label="System settings" />
        <Explainer id="agents">Agents are accounts for automation: they use tokens, never sign in, and see only Incidents where someone grants them a Role. The default track is where their new Observations sit on the timeline unless the Observation or its source says otherwise.</Explainer>
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>

        <DataTable v-if="agents.length > 0" caption="Agents">
            <template #head>
                <tr>
                    <th scope="col">Agent</th><th scope="col">Name</th><th scope="col" class="num">Active tokens</th><th scope="col" class="num">Open runs</th><th scope="col">Default track</th>
                    <th scope="col">Created (UTC)</th><th scope="col" class="num">Actions</th>
                </tr>
            </template>
            <tr v-for="agent in agents" :key="agent.id">
                <td class="mono">{{ agent.username }}</td>
                <td>{{ agent.display_name }}</td>
                <td class="num">{{ agent.active_tokens }}</td>
                <td class="num">{{ agent.open_runs }}</td>
                <td>
                    <select class="input" :aria-label="`Default track for ${agent.username}`" :value="agent.default_track ?? ''" :disabled="busy" @change="setTrack(agent, ($event.target as HTMLSelectElement).value)">
                        <option value="">Set by the Observation</option>
                        <option v-for="track in trackOrder" :key="track" :value="track">{{ trackLabels[track] }}</option>
                    </select>
                </td>
                <td class="nowrap"><Time :at="agent.created_at" /></td>
                <td class="num">
                    <div class="row justify-end">
                        <Btn size="sm" @click="open(agent)">Tokens<span class="sr"> for {{ agent.username }}</span></Btn>
                    </div>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Agents yet" icon="lock">
            <p>Create an Agent below, issue it a token, then grant it the Agent Role on an Incident.</p>
        </EmptyState>

        <Panel v-if="selected" :title="`Tokens for ${selected.username}`">
            <div class="stack">
                <Alert v-if="secret" tone="warn" role="status">
                    <p>Token {{ secret.name }} for {{ secret.agent }}. Copy it now; it will not be shown again.</p>
                    <div class="row row--wrap">
                        <code class="mono secret">{{ secret.token }}</code>
                        <CopyButton :text="secret.token" />
                    </div>
                </Alert>
                <DataTable v-if="tokens.length > 0" :caption="`Tokens for ${selected.username}`">
                    <template #head>
                        <tr>
                            <th scope="col">Name</th><th scope="col">Scope</th><th scope="col">Status</th><th scope="col">Expires (UTC)</th>
                            <th scope="col">Issued (UTC)</th><th scope="col" class="num">Actions</th>
                        </tr>
                    </template>
                    <tr v-for="token in tokens" :key="token.id">
                        <td>{{ token.name }}</td>
                        <td>{{ token.scopes.map(scopeLabel).join(', ') }}</td>
                        <td><Badge v-if="token.revoked" tone="plain">Revoked</Badge><span v-else>Active</span></td>
                        <td class="nowrap"><Time v-if="token.expires_at" :at="token.expires_at" /><span v-else class="muted">Never</span></td>
                        <td class="nowrap"><Time :at="token.created_at" /></td>
                        <td class="num">
                            <div v-if="!token.revoked" class="row justify-end">
                                <Btn size="sm" variant="danger-outline" icon="trash" :disabled="busy" @click="revoking = token">Revoke<span class="sr"> {{ token.name }}</span></Btn>
                            </div>
                        </td>
                    </tr>
                </DataTable>
                <p v-else class="muted">No tokens yet.</p>
                <form class="stack" @submit.prevent="issueToken">
                    <div class="row row--wrap row--top">
                        <Field v-slot="{ id, describedBy, invalid }" label="Token name" :error="errors.name?.[0]">
                            <input :id="id" v-model="issue.name" class="input" type="text" required maxlength="100" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                    </div>
                    <Segmented v-model="issue.scope" :options="scopeOptions" label="Token scope" />
                    <p v-if="errors.scopes?.[0]" class="error-text">{{ errors.scopes[0] }}</p>
                    <div class="row"><Btn type="submit" variant="primary" icon="plus" :disabled="busy">Issue token</Btn></div>
                </form>
            </div>
        </Panel>

        <Panel title="Create Agent">
            <form class="stack" @submit.prevent="createAgent">
                <div class="row row--wrap row--top agent-fields">
                    <Field v-slot="{ id, describedBy, invalid }" label="Username" hint="Lower case letters, digits, dots, dashes and underscores." :error="errors.username?.[0]">
                        <input :id="id" v-model="create.username" class="input" type="text" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>
                    <Field v-slot="{ id, describedBy, invalid }" label="Display name" :error="errors.display_name?.[0]">
                        <input :id="id" v-model="create.display_name" class="input" type="text" required maxlength="100" :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>
                </div>
                <div class="row"><Btn type="submit" variant="primary" icon="plus" :disabled="busy">Create Agent</Btn></div>
            </form>
        </Panel>
    </div>

    <ConfirmDialog :open="revoking !== null" :title="revoking ? `Revoke ${revoking.name}` : ''" confirm="Revoke token" :busy="busy" @confirm="revoke" @close="revoking = null">
        <p v-if="revoking">Anything using this token is refused from now on.</p>
    </ConfirmDialog>
</template>

<style scoped>
.agent-fields { gap: 16px; }
.agent-fields > :deep(.field) { flex: 1 1 240px; max-width: 40ch; }
.secret { word-break: break-all; }
</style>
