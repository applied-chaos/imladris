<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import NvdMirrorPanel from '@/components/reference/NvdMirrorPanel.vue';
import { cvssRangeError, filterParams, filtersActive, noFilters, type VulnerabilityFilters } from '@/components/reference/nvd';
import MarkdownField from '@/components/text/MarkdownField.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MoreFields from '@/components/ui/MoreFields.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Pagination from '@/components/ui/Pagination.vue';
import Segmented from '@/components/ui/Segmented.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import UploadProgress from '@/components/ui/UploadProgress.vue';
import { jobStage, type UploadStage } from '@/components/ui/uploadStage';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { usePolling } from '@/lib/polling';
import * as states from '@/lib/states';
import { plainExcerpt } from '@/lib/text';
import { isAbort, upload as sendFile, useUnloadGuard } from '@/lib/upload';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ can_edit: boolean; can_propose: boolean }>();

type Kind = App.ReferenceData.RefKind;
const LIMIT = 50;
interface KindView {
    tab: string;
    one: string;
    search: string;
    idLabel: string | null;
    actor: boolean;
    software: boolean;
}
const names: Record<Kind, KindView> = {
    threat_actor: { tab: 'Threat Actors', one: 'Threat Actor', search: 'Search code, name or alias', idLabel: null, actor: true, software: false },
    intrusion_set: { tab: 'Intrusion Sets', one: 'Intrusion Set', search: 'Search code, name or alias', idLabel: null, actor: true, software: false },
    attack_pattern: { tab: 'Attack Patterns', one: 'Attack Pattern', search: 'Search code, name or ATT&CK id', idLabel: 'ATT&CK id', actor: false, software: false },
    vulnerability: { tab: 'Vulnerabilities', one: 'Vulnerability', search: 'Search code or CVE id', idLabel: 'CVE id', actor: false, software: false },
    malware: { tab: 'Malware', one: 'Malware', search: 'Search code, name, alias or ATT&CK id', idLabel: 'ATT&CK id', actor: false, software: true },
    tool: { tab: 'Tools', one: 'Tool', search: 'Search code, name, alias or ATT&CK id', idLabel: 'ATT&CK id', actor: false, software: true },
};
const kinds = Object.keys(names) as Kind[];
const isKind = (value: string): value is Kind => value in names;

const kind = ref<string>('threat_actor');
const query = ref('');
const offset = ref(0);
const data = ref<App.Data.ReferenceListData | null>(null);
const proposals = ref<App.Data.ProposalData[]>([]);
const failure = ref('');
const loading = ref(false);
const current = computed<Kind>(() => (isKind(kind.value) ? kind.value : 'threat_actor'));
const view = computed(() => names[current.value]);

const tabs = computed(() =>
    kinds.map((k) => ({ value: k, label: names[k].tab, ...(data.value ? { count: data.value.counts[k] } : {}) })),
);

async function load(): Promise<void> {
    loading.value = true;
    failure.value = '';
    try {
        const params = new URLSearchParams({ kind: kind.value, limit: String(LIMIT), offset: String(offset.value) });
        if (query.value.trim() !== '') {
            params.set('q', query.value.trim());
        }
        if (kind.value === 'vulnerability') {
            for (const [key, value] of Object.entries(filterParams(filters))) {
                params.set(key, value);
            }
        }
        data.value = await api.get<App.Data.ReferenceListData>(`/api/reference-data?${params.toString()}`);
    } catch (error) {
        failure.value = errorMessage(error);
    } finally {
        loading.value = false;
    }
}

const filters = reactive<VulnerabilityFilters>({ ...noFilters });
const filterError = computed(() => cvssRangeError(filters));

function clearFilters(): void {
    Object.assign(filters, noFilters);
    search();
}

const proposalsFailure = ref('');

async function loadProposals(): Promise<void> {
    proposalsFailure.value = '';
    try {
        proposals.value = await api.get<App.Data.ProposalData[]>('/api/reference-data/proposals?state=proposed');
    } catch (error) {
        proposalsFailure.value = errorMessage(error);
    }
}

watch(kind, () => {
    offset.value = 0;
    query.value = '';
    void load();
});
onMounted(async () => {
    void loadProposals();
    await load();
    // Open on the first kind that has rows rather than an empty Threat Actors tab.
    const loaded = data.value;
    if (loaded !== null && loaded.total === 0) {
        const first = kinds.find((k) => loaded.counts[k] > 0);
        if (first !== undefined) {
            kind.value = first;
        }
    }
});

function search(): void {
    if (filterError.value !== null) {
        return;
    }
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
const form = reactive({ name: '', external_id: '', description: '', aliases: '', platforms: '', types: '', is_family: true });
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const saving = ref(false);

function openAdd(): void {
    Object.assign(form, { name: '', external_id: '', description: '', aliases: '', platforms: '', types: '', is_family: true });
    errors.value = {};
    problem.value = '';
    adding.value = true;
}

const lines = (value: string): string[] => value.split(/[\n,]/).map((part) => part.trim()).filter((part) => part !== '');

/** Software facts go under `attributes`; other kinds send none, so their payload is unchanged. */
function softwareAttributes(): { attributes?: Record<string, unknown> } {
    if (!view.value.software) {
        return {};
    }
    const types = lines(form.types);
    return {
        attributes: {
            aliases: lines(form.aliases),
            platforms: lines(form.platforms),
            ...(current.value === 'malware' ? { is_family: form.is_family, malware_types: types } : { tool_types: types }),
        },
    };
}

const moreErrors = computed(() => Object.keys(errors.value).some((key) => key.startsWith('attributes.')));
const attributeError = (name: string): string | undefined => {
    const hit = Object.entries(errors.value).find(([key]) => key === `attributes.${name}` || key.startsWith(`attributes.${name}.`));
    return hit?.[1][0];
};

async function save(): Promise<void> {
    if (saving.value) {
        return;
    }
    saving.value = true;
    errors.value = {};
    problem.value = '';
    const fields = { name: form.name, external_id: form.external_id === '' ? null : form.external_id, description: form.description, ...softwareAttributes() };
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
            problem.value = errorMessage(error);
        }
    } finally {
        saving.value = false;
    }
}

/* Import */
const importing = ref(false);
const run = ref<App.Data.ReferenceImportData | null>(null);
const fileInput = ref<HTMLInputElement | null>(null);

interface Transfer {
    name: string;
    size: number;
    loaded: number;
    stage: UploadStage;
    message: string;
}
const transfer = ref<Transfer | null>(null);
let controller: AbortController | null = null;
useUnloadGuard(computed(() => transfer.value?.stage === 'uploading'));

function follow(job: App.Data.ReferenceImportData): void {
    if (transfer.value === null) {
        return;
    }
    transfer.value.stage = jobStage(job.status);
    const counts = Object.entries(job.counts ?? {}).map(([name, count]) => `${count} ${name.replace(/_/g, ' ')}`).join(', ');
    transfer.value.message = job.status === 'failed' ? (job.error ?? 'The import failed.') : job.status === 'succeeded' ? counts : '';
}

const inFlight = (job: App.Data.ReferenceImportData): boolean => job.status === 'queued' || job.status === 'running';

async function settleImport(job: App.Data.ReferenceImportData): Promise<void> {
    toast(job.status === 'succeeded' ? 'Import finished.' : 'Import did not finish.', job.status === 'succeeded' ? 'ok' : 'bad');
    importing.value = false;
    await load();
}

const importPoll = usePolling(
    async () => {
        if (run.value === null) {
            return true;
        }
        run.value = await api.get<App.Data.ReferenceImportData>(`/api/reference-data/imports/${run.value.id}`);
        follow(run.value);
        if (inFlight(run.value)) {
            return false;
        }
        await settleImport(run.value);
        return true;
    },
    { intervalMs: 1000, maxTries: 600 },
);

watch(importPoll.failed, (message) => {
    if (message !== null) {
        importing.value = false;
        if (transfer.value !== null) {
            transfer.value.stage = 'failed';
            transfer.value.message = message;
        }
        toast(message, 'bad');
    }
});

async function upload(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (file === undefined) {
        return;
    }
    importing.value = true;
    run.value = null;
    controller = new AbortController();
    const view: Transfer = reactive({ name: file.name, size: file.size, loaded: 0, stage: 'uploading', message: '' });
    transfer.value = view;
    try {
        const body = new FormData();
        body.append('file', file);
        const job = await sendFile<App.Data.ReferenceImportData>('POST', '/api/reference-data/imports', body, {
            signal: controller.signal,
            onProgress: ({ loaded, total }) => {
                view.loaded = Math.min(file.size, Math.floor((loaded / total) * file.size));
                if (loaded >= total) {
                    view.stage = 'processing';
                }
            },
        });
        view.loaded = file.size;
        run.value = job;
        follow(job);
        if (inFlight(job)) {
            importPoll.start();
        } else {
            await settleImport(job);
        }
    } catch (error) {
        importing.value = false;
        view.stage = 'failed';
        view.message = isAbort(error) ? 'Cancelled. Nothing was imported.' : errorMessage(error);
    } finally {
        input.value = '';
    }
}

/* Proposals */
const rejecting = ref<App.Data.ProposalData | null>(null);
const reason = ref('');
const reasonError = ref('');

const deciding = ref('');

async function accept(proposal: App.Data.ProposalData): Promise<void> {
    if (deciding.value !== '') {
        return;
    }
    deciding.value = proposal.id;
    try {
        await api.post(`/api/reference-data/proposals/${proposal.id}/accept`);
        toast('Proposal accepted.');
        await Promise.all([loadProposals(), load()]);
    } catch (error) {
        toast(errorMessage(error), 'bad');
        await loadProposals();
    } finally {
        deciding.value = '';
    }
}

async function reject(): Promise<void> {
    if (rejecting.value === null || deciding.value !== '') {
        return;
    }
    deciding.value = rejecting.value.id;
    reasonError.value = '';
    try {
        await api.post(`/api/reference-data/proposals/${rejecting.value.id}/reject`, { reason: reason.value });
        toast('Proposal rejected.');
        rejecting.value = null;
        reason.value = '';
        await loadProposals();
    } catch (error) {
        reasonError.value = error instanceof ApiError && error.status === 422 ? (error.errors.reason?.[0] ?? error.message) : errorMessage(error);
    } finally {
        deciding.value = '';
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
            <span>Attack Patterns, software and Vulnerabilities come from offline STIX bundles</span>
        </template>
        <template #actions>
            <Btn v-if="can_edit || can_propose" icon="plus" @click="openAdd">{{ can_edit ? 'Add' : 'Propose' }} {{ names[current].one }}</Btn>
            <template v-if="can_edit">
                <Btn variant="primary" icon="upload" :disabled="importing" @click="fileInput?.click()">Import STIX bundle</Btn>
                <input ref="fileInput" class="sr" type="file" accept=".json,application/json" aria-label="STIX bundle file" tabindex="-1" @change="upload" />
            </template>
        </template>
    </PageHeader>

    <div v-if="transfer" class="mb-16">
        <UploadProgress :name="transfer.name" :size="transfer.size" :loaded="transfer.loaded" :stage="transfer.stage" :message="transfer.message" :cancellable="transfer.stage === 'uploading'" @cancel="controller?.abort()" />
    </div>

    <Alert icon="info" class="mb-20">
        <p>
            Everyone signed in can read.
            <template v-if="can_edit">You are a Lead or Admin, so your edits apply at once and you accept or reject proposals.</template>
            <template v-else-if="can_propose">Analysts of any Incident propose changes; a Lead or Admin accepts or rejects them.</template>
            <template v-else>Analysts propose changes; Leads and Admins change items directly. Your role here is read-only.</template>
            Agents only read.
        </p>
    </Alert>

    <div class="toolbar"><Segmented v-model="kind" :options="tabs" label="Reference Data kinds" /></div>

    <form class="toolbar" @submit.prevent="search">
        <label class="input-icon search">
            <Icon name="search" />
            <input v-model="query" class="input" type="search" :placeholder="names[current].search" aria-label="Search Reference Data" />
        </label>
        <template v-if="current === 'vulnerability'">
            <input v-model="filters.cvssMin" class="input" type="text" inputmode="decimal" size="4" placeholder="CVSS min" aria-label="Lowest CVSS score" @change="search" />
            <input v-model="filters.cvssMax" class="input" type="text" inputmode="decimal" size="4" placeholder="CVSS max" aria-label="Highest CVSS score" @change="search" />
            <select v-model="filters.kev" class="select" aria-label="CISA KEV membership" @change="search">
                <option value="any">KEV: any</option>
                <option value="yes">In KEV</option>
                <option value="no">Not in KEV</option>
            </select>
            <input v-model="filters.vulnStatus" class="input" type="text" list="vuln-statuses" placeholder="NVD status" aria-label="NVD vulnerability status" @change="search" />
            <datalist id="vuln-statuses">
                <option v-for="name in ['Analyzed', 'Modified', 'Awaiting Analysis', 'Undergoing Analysis', 'Received', 'Deferred']" :key="name" :value="name" />
            </datalist>
            <Btn v-if="filtersActive(filters)" size="sm" @click="clearFilters">Clear filters</Btn>
        </template>
    </form>
    <Alert v-if="filterError" tone="warn" role="alert" class="mb-12"><p>{{ filterError }}</p></Alert>
    <Alert v-if="failure" tone="bad" role="alert" class="mb-12"><p>{{ failure }}</p><template #action><Btn size="sm" @click="load">Retry</Btn></template></Alert>

    <EmptyState v-if="data && data.items.length === 0" icon="reference" :title="query ? 'Nothing matches this search' : `No ${names[current].tab} yet`">{{ query ? 'Try another name, alias or id.' : can_edit ? 'Add one, or import a STIX bundle.' : 'Nothing has been added to this kind.' }}</EmptyState>
    <DataTable v-else :caption="names[current].tab">
        <template #head>
            <tr>
                <th scope="col">Code</th><th scope="col">Name</th>
                <th v-if="view.idLabel" scope="col">{{ view.idLabel }}</th>
                <th v-if="view.actor || view.software" scope="col">Aliases</th>
                <th v-if="view.software" scope="col">Platforms</th>
                <th v-if="view.software" scope="col">{{ current === 'malware' ? 'Malware types' : 'Tool types' }}</th>
                <th v-if="view.actor" scope="col" class="num">Attack Patterns</th>
                <th scope="col">stix_id</th><th scope="col" class="num">Updated (UTC)</th>
            </tr>
        </template>
        <tr v-for="item in data?.items ?? []" :key="item.code">
            <td><span class="code">{{ item.code }}</span></td>
            <td class="wrap"><b>{{ item.name }}</b><span v-if="item.description" class="sub">{{ plainExcerpt(item.description) }}</span></td>
            <td v-if="view.idLabel"><span class="code">{{ item.external_id }}</span></td>
            <td v-if="view.actor || view.software" class="wrap">{{ text(item, 'aliases') }}</td>
            <td v-if="view.software" class="wrap">{{ text(item, 'platforms') }}</td>
            <td v-if="view.software" class="wrap">{{ text(item, current === 'malware' ? 'malware_types' : 'tool_types') }}<span v-if="current === 'malware'" class="sub">{{ item.attributes.is_family === false ? 'Single sample' : 'Family' }}</span></td>
            <td v-if="view.actor" class="num">{{ item.attack_patterns }}</td>
            <td><span class="hash">{{ text(item, 'stix_id') }}</span></td>
            <td class="num"><Time :at="item.updated_at" /></td>
        </tr>
    </DataTable>
    <div v-if="data && data.total > 0" class="mt-12"><Pagination :offset="offset" :limit="LIMIT" :total="data.total" @page="page" /></div>

    <NvdMirrorPanel :can-refresh="can_edit" @refreshed="load">
        <template #lead>
            <span v-if="run" class="row gap-6 small">
                <b>{{ run.status === 'queued' || run.status === 'running' ? 'Importing' : 'Last import' }}</b>
                <StateBadge :table="states.job" :state="run.status" />
                <span v-if="run.error" class="text-bad">{{ run.error }}</span>
            </span>
            <span v-else-if="sync" class="row gap-6 small">
                <b>Last sync</b>
                <StateBadge :table="states.job" state="succeeded" />
                <span class="muted"><Time :at="sync.at" suffix /></span>
            </span>
        </template>
        <template #details>
            <p v-if="run" class="small">Import source: <span class="code">{{ run.source }}</span></p>
            <p v-if="sync" class="small">
                Last sync from <span class="code">{{ sync.source }}</span><template v-if="syncCounts">: {{ syncCounts }}</template>.
                <span class="muted">Matched by stix_id, then natural key; a rerun changes nothing.</span>
            </p>
        </template>
    </NvdMirrorPanel>

    <section v-if="proposals.length > 0 || can_edit" aria-labelledby="h-prop">
        <Alert v-if="proposalsFailure" tone="warn" role="alert" class="mb-12"><p>Proposals did not load: {{ proposalsFailure }}</p><template #action><Btn size="sm" @click="loadProposals">Retry</Btn></template></Alert>
        <div class="section-title"><h2 id="h-prop">Pending proposals</h2><span class="count count--accent" :aria-label="`${proposals.length} pending`">{{ proposals.length }}</span></div>
        <DataTable caption="Pending Reference Data proposals">
            <template #head>
                <tr><th scope="col">Proposal</th><th scope="col">Item</th><th scope="col">Proposed by</th><th scope="col">Change</th><th scope="col" class="num">Proposed (UTC)</th><th scope="col"><span class="sr">Decision</span></th></tr>
            </template>
            <tr v-if="proposals.length === 0"><td colspan="6" class="muted">No pending proposals.</td></tr>
            <tr v-for="proposal in proposals" :key="proposal.id">
                <td><StateBadge :table="states.reviewState" :state="proposal.state" /><span class="sub mt-4">{{ summary(proposal) }}</span></td>
                <td><span v-if="proposal.reference" class="code">{{ proposal.reference }}</span><span v-else class="muted">New</span></td>
                <td><Author :username="proposal.proposed_by" /></td>
                <td class="wrap">{{ detail(proposal) }}</td>
                <td class="num"><Time :at="proposal.proposed_at" /></td>
                <td class="num">
                    <span v-if="can_edit" class="row justify-end">
                        <Btn size="sm" icon="check" :disabled="deciding !== ''" @click="accept(proposal)">Accept</Btn>
                        <Btn size="sm" variant="danger-outline" icon="x" @click="rejecting = proposal; reason = ''; reasonError = ''">Reject</Btn>
                    </span>
                </td>
            </tr>
        </DataTable>
        <p class="hint mt-8">Accepting applies the change and records you as the reviewer. Rejecting needs a reason, which the proposer sees.</p>
    </section>

    <Dialog :open="adding" :title="`${can_edit ? 'Add' : 'Propose'} ${names[current].one}`" @close="adding = false">
        <form @submit.prevent="save">
            <div class="dialog-body">
                <Alert v-if="problem" tone="bad" role="alert"><p>{{ problem }}</p></Alert>
                <Field v-slot="{ id, describedBy, invalid }" label="Name" :error="errors.name?.[0]">
                    <input :id="id" v-model="form.name" class="input" required :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" />
                </Field>
                <Field v-slot="{ id }" :label="view.idLabel ?? 'External id'" optional :error="errors.external_id?.[0]">
                    <input :id="id" v-model="form.external_id" class="input mono" />
                </Field>
                <MarkdownField v-model="form.description" label="Description" optional :error="errors.description?.[0]" :rows="3" />
                <MoreFields v-if="view.software" :count="current === 'malware' ? 4 : 3" :open="moreErrors">
                    <Field v-slot="{ id }" label="Aliases" hint="One per line or comma separated." optional :error="attributeError('aliases')">
                        <textarea :id="id" v-model="form.aliases" class="textarea" rows="2"></textarea>
                    </Field>
                    <Field v-slot="{ id }" label="Platforms" hint="For example Windows, Linux." optional :error="attributeError('platforms')">
                        <textarea :id="id" v-model="form.platforms" class="textarea" rows="2"></textarea>
                    </Field>
                    <Field v-slot="{ id }" :label="current === 'malware' ? 'Malware types' : 'Tool types'" hint="For example backdoor, ransomware." optional :error="attributeError(current === 'malware' ? 'malware_types' : 'tool_types')">
                        <textarea :id="id" v-model="form.types" class="textarea" rows="2"></textarea>
                    </Field>
                    <label v-if="current === 'malware'" class="row small gap-6 full"><input v-model="form.is_family" type="checkbox" />A family, not a single sample</label>
                </MoreFields>
                <p v-if="!can_edit" class="hint">A Lead or Admin reviews this before it appears in the list.</p>
            </div>
            <div class="dialog-foot"><Btn @click="adding = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="saving">{{ can_edit ? 'Add' : 'Send proposal' }}</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="rejecting !== null" title="Reject proposal" @close="rejecting = null">
        <form @submit.prevent="reject">
            <div class="dialog-body">
                <Field v-slot="{ id, describedBy, invalid }" label="Reason" hint="The proposer sees this." :error="reasonError || undefined">
                    <textarea :id="id" v-model="reason" class="textarea" rows="3" required :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy"></textarea>
                </Field>
            </div>
            <div class="dialog-foot"><Btn @click="rejecting = null">Cancel</Btn><Btn variant="danger" type="submit" :disabled="deciding !== ''">Reject</Btn></div>
        </form>
    </Dialog>
</template>
