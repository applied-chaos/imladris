<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Tabs from '@/components/ui/Tabs.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import * as states from '@/lib/states';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ can_edit: boolean; can_propose: boolean }>();

type Kind = App.ReferenceData.RefKind;
const LIMIT = 50;
const names: Record<Kind, { tab: string; one: string; search: string }> = {
    threat_actor: { tab: 'Threat Actors', one: 'Threat Actor', search: 'Search code, name or alias' },
    intrusion_set: { tab: 'Intrusion Sets', one: 'Intrusion Set', search: 'Search code, name or alias' },
    attack_pattern: { tab: 'Attack Patterns', one: 'Attack Pattern', search: 'Search code, name or ATT&CK id' },
    vulnerability: { tab: 'Vulnerabilities', one: 'Vulnerability', search: 'Search code or CVE id' },
};
const kinds = Object.keys(names) as Kind[];

const kind = ref<string>('attack_pattern');
const query = ref('');
const offset = ref(0);
const data = ref<App.Data.ReferenceListData | null>(null);
const proposals = ref<App.Data.ProposalData[]>([]);
const failure = ref('');
const loading = ref(false);
const current = computed(() => kind.value as Kind);

const tabs = computed(() =>
    kinds.map((k) => ({ id: k, label: `${names[k].tab}${data.value ? ` ${data.value.counts[k]}` : ''}` })),
);

async function load(): Promise<void> {
    loading.value = true;
    failure.value = '';
    try {
        const params = new URLSearchParams({ kind: kind.value, limit: String(LIMIT), offset: String(offset.value) });
        if (query.value.trim() !== '') {
            params.set('q', query.value.trim());
        }
        data.value = await api.get<App.Data.ReferenceListData>(`/api/reference-data?${params.toString()}`);
    } catch (error) {
        failure.value = error instanceof Error ? error.message : 'Reference Data did not load.';
    } finally {
        loading.value = false;
    }
}

async function loadProposals(): Promise<void> {
    proposals.value = await api.get<App.Data.ProposalData[]>('/api/reference-data/proposals?state=proposed');
}

watch(kind, () => {
    offset.value = 0;
    query.value = '';
    void load();
});
onMounted(() => {
    void load();
    void loadProposals();
});

function search(): void {
    offset.value = 0;
    void load();
}

function page(next: number): void {
    offset.value = next;
    void load();
}

const sync = computed(() => data.value?.last_sync ?? null);
const syncCounts = computed(() => Object.entries(sync.value?.counts ?? {}).map(([name, count]) => `${count} ${name.replace(/_/g, ' ')}`).join(', '));

/* Add or propose */
const adding = ref(false);
const form = reactive({ name: '', external_id: '', description: '' });
const errors = ref<Record<string, string[]>>({});
const problem = ref('');

function openAdd(): void {
    Object.assign(form, { name: '', external_id: '', description: '' });
    errors.value = {};
    problem.value = '';
    adding.value = true;
}

async function save(): Promise<void> {
    errors.value = {};
    problem.value = '';
    const fields = { name: form.name, external_id: form.external_id === '' ? null : form.external_id, description: form.description };
    try {
        if (props.can_edit) {
            await api.post('/api/reference-data', { kind: kind.value, ...fields });
            toast(`${names[current.value].one} added.`);
        } else {
            await api.post('/api/reference-data/proposals', { action: 'create', create: { kind: kind.value, ...fields } });
            toast('Proposal sent for review.');
            await loadProposals();
        }
        adding.value = false;
        await load();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = Object.fromEntries(Object.entries(error.errors).map(([key, messages]) => [key.replace(/^create\./, ''), messages]));
        } else {
            problem.value = error instanceof Error ? error.message : 'The change was not applied.';
        }
    }
}

/* Import */
const importing = ref(false);
const run = ref<App.Data.ReferenceImportData | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

async function upload(event: Event): Promise<void> {
    const file = (event.target as HTMLInputElement).files?.[0];
    if (file === undefined) {
        return;
    }
    importing.value = true;
    try {
        const body = new FormData();
        body.append('file', file);
        let job = await api.post<App.Data.ReferenceImportData>('/api/reference-data/imports', body);
        run.value = job;
        for (let tries = 0; tries < 120 && (job.status === 'queued' || job.status === 'running'); tries++) {
            await new Promise((resolve) => setTimeout(resolve, 1000));
            job = await api.get<App.Data.ReferenceImportData>(`/api/reference-data/imports/${job.id}`);
            run.value = job;
        }
        toast(job.status === 'succeeded' ? 'Import finished.' : 'Import did not finish.', job.status === 'succeeded' ? 'ok' : 'bad');
        await load();
    } catch (error) {
        toast(error instanceof Error ? error.message : 'The upload failed.', 'bad');
    } finally {
        importing.value = false;
        if (fileInput.value) {
            fileInput.value.value = '';
        }
    }
}

/* Proposals */
const rejecting = ref<App.Data.ProposalData | null>(null);
const reason = ref('');
const reasonError = ref('');

async function accept(proposal: App.Data.ProposalData): Promise<void> {
    try {
        await api.post(`/api/reference-data/proposals/${proposal.id}/accept`);
        toast('Proposal accepted.');
        await Promise.all([loadProposals(), load()]);
    } catch (error) {
        toast(error instanceof Error ? error.message : 'The proposal was not accepted.', 'bad');
        await loadProposals();
    }
}

async function reject(): Promise<void> {
    if (rejecting.value === null) {
        return;
    }
    reasonError.value = '';
    try {
        await api.post(`/api/reference-data/proposals/${rejecting.value.id}/reject`, { reason: reason.value });
        toast('Proposal rejected.');
        rejecting.value = null;
        reason.value = '';
        await loadProposals();
    } catch (error) {
        reasonError.value = error instanceof ApiError && error.status === 422 ? (error.errors.reason?.[0] ?? error.message) : error instanceof Error ? error.message : 'The proposal was not rejected.';
    }
}

const summary = (proposal: App.Data.ProposalData): string =>
    proposal.action === 'create' ? `Add ${names[proposal.kind].one} ${proposal.name}` : `Edit to ${names[proposal.kind].one} ${proposal.name}`;
const detail = (proposal: App.Data.ProposalData): string =>
    Object.entries(proposal.change)
        .filter(([key]) => key !== 'kind')
        .map(([key, value]) => `${key.replace(/_/g, ' ')}: ${typeof value === 'string' ? value : JSON.stringify(value)}`)
        .join('; ');
const text = (item: App.Data.ReferenceItemData, key: string): string => {
    const value = item.attributes[key];
    return typeof value === 'string' ? value : Array.isArray(value) ? value.join(', ') : '';
};
</script>

<template>
    <PageHeader title="Reference Data">
        <template #meta>
            <span>Shared across all Incidents</span><span class="sep"></span>
            <span>Attack Patterns and Vulnerabilities come from offline STIX bundles</span>
        </template>
        <template #actions>
            <Btn v-if="can_edit || can_propose" icon="plus" @click="openAdd">{{ can_edit ? 'Add' : 'Propose' }} {{ names[current].one }}</Btn>
            <template v-if="can_edit">
                <Btn variant="primary" icon="upload" :disabled="importing" @click="fileInput?.click()">Import STIX bundle</Btn>
                <input ref="fileInput" class="sr" type="file" accept=".json,application/json" aria-label="STIX bundle file" tabindex="-1" @change="upload" />
            </template>
        </template>
    </PageHeader>

    <section v-if="run || sync" class="panel" style="margin-bottom: 16px" aria-label="Last sync">
        <div class="panel-body row row--wrap" style="gap: 12px 20px">
            <b class="small">{{ run && (run.status === 'queued' || run.status === 'running') ? 'Importing' : 'Last sync' }}</b>
            <template v-if="run">
                <StateBadge :table="states.job" :state="run.status" />
                <span class="small">{{ run.source }}</span>
                <span v-if="run.error" class="small" style="color: var(--bad-text)">{{ run.error }}</span>
            </template>
            <template v-else-if="sync">
                <StateBadge :table="states.job" state="succeeded" />
                <span class="small">{{ sync.source }}<template v-if="syncCounts">, {{ syncCounts }}</template></span>
                <span class="small muted">Matched by stix_id, then natural key; a rerun changes nothing.</span>
                <span class="small muted" style="margin-left: auto"><Time :at="sync.at" suffix /></span>
            </template>
        </div>
    </section>

    <Alert style="margin-bottom: 20px" icon="info">
        <p>
            Everyone signed in can read.
            <template v-if="can_edit">You are a Lead or Admin, so your edits apply at once and you accept or reject proposals.</template>
            <template v-else-if="can_propose">Analysts of any Incident propose changes; a Lead or Admin accepts or rejects them.</template>
            <template v-else>Analysts propose changes; Leads and Admins change items directly. Your role here is read-only.</template>
            Agents only read.
        </p>
    </Alert>

    <Tabs v-model="kind" :tabs="tabs" label="Reference Data kinds" />

    <form class="toolbar" @submit.prevent="search">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="query" class="input" type="search" :placeholder="names[current].search" aria-label="Search Reference Data" />
        </label>
    </form>
    <Alert v-if="failure" tone="bad" role="alert" style="margin-bottom: 12px"><p>{{ failure }}</p><template #action><Btn size="sm" @click="load">Retry</Btn></template></Alert>

    <DataTable :caption="names[current].tab">
        <template #head>
            <tr>
                <th scope="col">Code</th><th scope="col">Name</th>
                <th v-if="current === 'attack_pattern' || current === 'vulnerability'" scope="col">{{ current === 'attack_pattern' ? 'ATT&CK id' : 'CVE id' }}</th>
                <th v-if="current === 'threat_actor' || current === 'intrusion_set'" scope="col">Aliases</th>
                <th v-if="current === 'intrusion_set' || current === 'threat_actor'" scope="col" class="num">Attack Patterns</th>
                <th scope="col"><span class="sr">Version</span>stix_id</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-if="data && data.items.length === 0"><td colspan="6" class="muted">{{ query ? 'Nothing matches this search.' : `No ${names[current].tab} yet.` }}</td></tr>
        <tr v-for="item in data?.items ?? []" :key="item.code">
            <td><span class="code">{{ item.code }}</span></td>
            <td class="wrap"><b>{{ item.name }}</b><span v-if="item.description" class="sub">{{ item.description.slice(0, 120) }}{{ item.description.length > 120 ? '…' : '' }}</span></td>
            <td v-if="current === 'attack_pattern' || current === 'vulnerability'"><span class="code">{{ item.external_id }}</span></td>
            <td v-if="current === 'threat_actor' || current === 'intrusion_set'" class="wrap">{{ text(item, 'aliases') }}</td>
            <td v-if="current === 'intrusion_set' || current === 'threat_actor'" class="num">{{ item.attack_patterns }}</td>
            <td><span class="hash">{{ text(item, 'stix_id') }}</span></td>
            <td class="num"><Time :at="item.updated_at" /></td>
        </tr>
        <template #foot>
            Showing {{ data?.items.length ?? 0 }} of {{ data?.total ?? 0 }}.
        </template>
    </DataTable>
    <div v-if="data" style="margin-top: 12px"><Pagination :offset="offset" :limit="LIMIT" :total="data.total" @page="page" /></div>

    <section v-if="proposals.length > 0 || can_edit" aria-labelledby="h-prop">
        <div class="section-title"><h2 id="h-prop">Pending proposals</h2><span class="count count--accent" :aria-label="`${proposals.length} pending`">{{ proposals.length }}</span></div>
        <DataTable caption="Pending Reference Data proposals">
            <template #head>
                <tr><th scope="col">Proposal</th><th scope="col">Item</th><th scope="col">Proposed by</th><th scope="col">Change</th><th scope="col" class="num">Proposed (UTC)</th><th scope="col"><span class="sr">Decision</span></th></tr>
            </template>
            <tr v-if="proposals.length === 0"><td colspan="6" class="muted">No pending proposals.</td></tr>
            <tr v-for="proposal in proposals" :key="proposal.id">
                <td><StateBadge :table="states.reviewState" :state="proposal.state" /><span class="sub" style="margin-top: 4px">{{ summary(proposal) }}</span></td>
                <td><span v-if="proposal.reference" class="code">{{ proposal.reference }}</span><span v-else class="muted">New</span></td>
                <td><Author :username="proposal.proposed_by" /></td>
                <td class="wrap">{{ detail(proposal) }}</td>
                <td class="num"><Time :at="proposal.proposed_at" /></td>
                <td class="num">
                    <span v-if="can_edit" class="row" style="justify-content: flex-end">
                        <Btn size="sm" icon="check" @click="accept(proposal)">Accept</Btn>
                        <Btn size="sm" variant="danger-outline" icon="x" @click="rejecting = proposal; reason = ''; reasonError = ''">Reject</Btn>
                    </span>
                </td>
            </tr>
        </DataTable>
        <p class="hint" style="margin-top: 8px">Accepting applies the change and records you as the reviewer. Rejecting needs a reason, which the proposer sees.</p>
    </section>

    <Dialog :open="adding" :title="`${can_edit ? 'Add' : 'Propose'} ${names[current].one}`" @close="adding = false">
        <form @submit.prevent="save">
            <div class="dialog-body">
                <Alert v-if="problem" tone="bad" role="alert"><p>{{ problem }}</p></Alert>
                <Field v-slot="{ id, describedBy, invalid }" label="Name" :error="errors.name?.[0]">
                    <input :id="id" v-model="form.name" class="input" required :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" />
                </Field>
                <Field v-slot="{ id }" :label="current === 'vulnerability' ? 'CVE id' : current === 'attack_pattern' ? 'ATT&CK id' : 'External id'" optional :error="errors.external_id?.[0]">
                    <input :id="id" v-model="form.external_id" class="input mono" />
                </Field>
                <Field v-slot="{ id }" label="Description" optional :error="errors.description?.[0]">
                    <textarea :id="id" v-model="form.description" class="textarea" rows="3"></textarea>
                </Field>
                <p v-if="!can_edit" class="hint">A Lead or Admin reviews this before it appears in the list.</p>
            </div>
            <div class="dialog-foot"><Btn @click="adding = false">Cancel</Btn><Btn variant="primary" type="submit">{{ can_edit ? 'Add' : 'Send proposal' }}</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="rejecting !== null" title="Reject proposal" @close="rejecting = null">
        <form @submit.prevent="reject">
            <div class="dialog-body">
                <Field v-slot="{ id, describedBy, invalid }" label="Reason" hint="The proposer sees this." :error="reasonError || undefined">
                    <textarea :id="id" v-model="reason" class="textarea" rows="3" required :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy"></textarea>
                </Field>
            </div>
            <div class="dialog-foot"><Btn @click="rejecting = null">Cancel</Btn><Btn variant="danger" type="submit">Reject</Btn></div>
        </form>
    </Dialog>
</template>
