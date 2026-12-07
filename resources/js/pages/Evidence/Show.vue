<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import CustodyFeed from '@/components/evidence/CustodyFeed.vue';
import { custodyIcons, type EvidenceView, hiddenNumbers, isFull, typeLabel } from '@/components/evidence/evidence';
import NamedMembersEditor from '@/components/evidence/NamedMembersEditor.vue';
import MarkingsDialog from '@/components/markings/MarkingsDialog.vue';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Markdown from '@/components/text/Markdown.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import UploadProgress from '@/components/ui/UploadProgress.vue';
import type { UploadStage } from '@/components/ui/uploadStage';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { capitalise, errorMessage, formatBytes, formatUtc, plural } from '@/lib/format';
import { useAuth, useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { isAbort, upload, useUnloadGuard } from '@/lib/upload';

defineOptions({ layout: [IncidentLayout, { split: true }] });

const props = defineProps<{ page: App.Data.EvidenceDetailPageData }>();

const incident = useIncident();
const auth = useAuth();
const code = incident.value.code;
const role = incident.value.your_role;
const me = auth.value.username;
// A stable list: NamedMembersEditor resets its draft when this prop changes, so a fresh array per render would wipe edits.
const initiallyNamed = [me];
const changingMarkings = ref(false);

function markingsRecord(e: App.Data.EvidenceData): App.Data.MarkingsData {
    return { code: e.code, tlp: e.tlp, pap: e.pap, version: e.version, tlp_inherited: e.tlp_inherited, pap_inherited: e.pap_inherited };
}

function markingsSaved(): void {
    changingMarkings.value = false;
    router.reload({ only: ['page'] });
}
const item = computed<EvidenceView>(() => props.page.evidence);
const full = computed(() => (isFull(item.value) ? item.value : null));
const evidenceCode = computed(() => item.value.code);
const base = computed(() => `/api/incidents/${code}/evidence/${evidenceCode.value}`);
const registered = computed(() => full.value?.status === 'registered');
const named = computed(() => item.value.named_members);
const isRestricted = computed(() => !isFull(item.value) || item.value.restricted);
const hidden = computed(() => hiddenNumbers(props.page.custody));

const verification = ref<App.Data.VerificationData | null>(null);
type Busy = 'verify' | 'named' | 'lift' | 'redact' | 'custody';
const busy = ref<Busy | null>(null);
const failure = ref('');
const nameError = ref<string | undefined>(undefined);

function reload(): void {
    router.reload({ only: ['page', 'incident'] });
}

const message = errorMessage;

async function verify(): Promise<void> {
    busy.value = 'verify';
    failure.value = '';
    try {
        verification.value = await api.post<App.Data.VerificationData>(`${base.value}/verify`);
        reload();
    } catch (error) {
        failure.value = message(error);
    } finally {
        busy.value = null;
    }
}

const preview = reactive({ open: false, loading: false, start: 1, count: 40, data: null as App.Data.PreviewData | null, error: '' });

async function loadPreview(start: number): Promise<void> {
    preview.loading = true;
    preview.error = '';
    try {
        preview.data = await api.get<App.Data.PreviewData>(`${base.value}/preview?start=${start}&count=${preview.count}`);
        preview.start = start;
        preview.open = true;
        reload();
    } catch (error) {
        preview.error = message(error);
        preview.open = true;
    } finally {
        preview.loading = false;
    }
}

const lastLine = computed(() => (preview.data === null ? 0 : preview.start + preview.data.lines.length - 1));

const restrictDialog = ref(false);
const liftDialog = ref(false);

async function saveNamed(names: string[]): Promise<void> {
    busy.value = 'named';
    nameError.value = undefined;
    try {
        await api.put(`${base.value}/restriction`, { named_members: names });
        toast(isRestricted.value ? 'Named members saved.' : `${evidenceCode.value} is restricted.`);
        restrictDialog.value = false;
        reload();
    } catch (error) {
        nameError.value = error instanceof ApiError ? (error.firstError('named_members') ?? error.message) : message(error);
    } finally {
        busy.value = null;
    }
}

async function lift(): Promise<void> {
    busy.value = 'lift';
    try {
        await api.delete(`${base.value}/restriction`);
        toast(`The restriction on ${evidenceCode.value} was lifted.`);
        liftDialog.value = false;
        reload();
    } catch (error) {
        failure.value = message(error);
        liftDialog.value = false;
    } finally {
        busy.value = null;
    }
}

const redact = reactive({ open: false, file: null as File | null, title: '', error: '', errors: {} as Record<string, string[]>, stage: null as UploadStage | null, sent: 0 });
let redacting: AbortController | null = null;
useUnloadGuard(computed(() => redact.stage === 'uploading' || redact.stage === 'processing'));

function closeRedact(): void {
    redacting?.abort();
    redact.open = false;
}

function pickFile(event: Event): void {
    const input = event.target;
    redact.file = input instanceof HTMLInputElement ? (input.files?.[0] ?? null) : null;
    redact.stage = redact.file === null ? null : 'ready';
    redact.error = '';
}

function openRedact(): void {
    Object.assign(redact, { open: true, file: null, title: full.value === null ? '' : `${full.value.title}, redacted`, error: '', errors: {}, stage: null, sent: 0 });
}

async function createRedaction(): Promise<void> {
    const original = full.value;
    if (original === null || redact.file === null) {
        return;
    }
    busy.value = 'redact';
    redact.error = '';
    redact.errors = {};
    const body = new FormData();
    body.append('title', redact.title.trim());
    body.append('type', original.type);
    body.append('source_system', original.source_system);
    body.append('collection_method', original.collection_method);
    body.append('collected_at', original.collected_at);
    body.append('collected_by', original.collected_by);
    body.append('file', redact.file);
    const size = redact.file.size;
    redact.stage = 'uploading';
    redact.sent = 0;
    redacting = new AbortController();
    try {
        const created = await upload<App.Data.EvidenceData>('POST', `${base.value}/redactions`, body, {
            signal: redacting.signal,
            onProgress: ({ loaded, total }) => {
                redact.sent = Math.min(size, Math.floor((loaded / total) * size));
                if (loaded >= total) {
                    redact.stage = 'processing';
                }
            },
        });
        redact.stage = 'done';
        router.visit(incidentPath(code, `evidence/${created.code}`));
    } catch (error) {
        redact.stage = 'failed';
        redact.errors = error instanceof ApiError ? error.errors : {};
        redact.error = isAbort(error) ? 'Cancelled. No redaction was created.' : message(error);
    } finally {
        busy.value = null;
    }
}

const custody = reactive<{ open: boolean; action: 'transferred' | 'exported'; detail: string; error: string }>({ open: false, action: 'transferred', detail: '', error: '' });

async function recordCustody(): Promise<void> {
    busy.value = 'custody';
    custody.error = '';
    try {
        await api.post(`${base.value}/custody`, { action: custody.action, detail: custody.detail.trim() });
        custody.open = false;
        custody.detail = '';
        reload();
    } catch (error) {
        custody.error = message(error);
    } finally {
        busy.value = null;
    }
}

const contentUrl = computed(() => `${base.value}/content`);
const lines = computed(() => preview.data?.lines.map((line, i) => `${preview.start + i} ${line}`).join('\n') ?? '');
</script>

<template>
    <div>
        <PageHeader :crumbs="[{ label: 'Evidence', href: incidentPath(code, 'evidence') }, { label: evidenceCode }]" :code="evidenceCode" :title="full ? full.title : 'Restricted Evidence'">
            <template #meta>
                <template v-if="full">
                    <StateBadge :table="states.evidenceStatus" :state="full.status" />
                    <StateBadge v-if="full.restricted" :table="states.evidenceStatus" state="restricted" />
                    <Badge>{{ typeLabel(full.type) }}</Badge>
                    <span v-if="full.filename" class="nowrap mono">{{ full.filename }}</span>
                    <span>from {{ full.source_system }}</span>
                </template>
                <template v-else>
                    <StateBadge :table="states.evidenceStatus" state="restricted" />
                    <span>Viewing as {{ me }}, {{ capitalise(role) }}</span>
                </template>
                <span v-if="full?.restricted">Viewing as {{ me }}, {{ capitalise(role) }}</span>
            </template>
            <template #actions>
                <template v-if="full">
                    <Btn v-if="registered" icon="fingerprint" :disabled="busy === 'verify'" @click="verify">Verify hash</Btn>
                    <Btn v-if="registered && page.can_write" icon="scissors" @click="openRedact">Create redaction</Btn>
                    <Btn v-if="registered && page.can_manage && !full.restricted" icon="lock" @click="restrictDialog = true">Restrict</Btn>
                    <Btn v-if="page.can_manage && full.restricted" variant="danger-outline" icon="unlock" @click="liftDialog = true">Lift restriction</Btn>
                    <Btn v-if="registered" variant="primary" icon="download" :href="contentUrl" download>Download</Btn>
                </template>
                <template v-else>
                    <Btn icon="download" disabled aria-disabled="true">Download</Btn>
                    <Btn icon="fingerprint" disabled aria-disabled="true">Verify hash</Btn>
                </template>
            </template>
        </PageHeader>

        <Alert v-if="failure" tone="bad" role="alert" class="mb-20"><p>{{ failure }}</p></Alert>
        <Alert v-if="verification?.status === 'complete' && verification.matches" tone="ok" role="status" class="mb-20">
            <p><b>Hash matches, verified {{ formatUtc(verification.checked_at ?? '') }} UTC.</b> The stored object re-hashes to the SHA-256 recorded when it was collected. A verified entry was added to the Chain of Custody.</p>
        </Alert>
        <Alert v-else-if="verification?.status === 'complete'" tone="bad" role="alert" class="mb-20">
            <p><b>Hash does not match.</b> The stored object re-hashed to <span class="hash mono">{{ verification.sha256 }}</span>, not the recorded SHA-256. A verified entry was added to the Chain of Custody.</p>
        </Alert>
        <Alert v-else-if="verification?.status === 'queued'" role="status" class="mb-20">
            <p><b>Verification queued.</b> This item is large, so it is re-hashed in the background. The result appears in the Chain of Custody.</p>
        </Alert>

        <template v-if="full === null">
            <Alert role="note" icon="lock" class="mb-20">
                <p><b>You are not a named member of this Evidence.</b> You can see that it exists and its hash, and a reduced Chain of Custody. Title, type, description, source, content and preview are hidden, and downloading or verifying it needs access.<template v-if="!page.can_manage"> Named members are not shown to you.</template></p>
                <p v-if="item.view === 'restricted' && item.leads.length > 0" class="mt-8">To get access, ask a Lead of {{ code }}: <template v-for="lead in item.leads" :key="lead"><Author :username="lead" /> </template></p>
            </Alert>
            <Panel title="Content" bare class="mb-20">
                <EmptyState title="Content hidden" icon="lock" :level="3">No preview or download is offered for Restricted Evidence you are not named on. Findings that cite it show its code and hash only.</EmptyState>
            </Panel>
        </template>
        <template v-else>
            <Alert v-if="full.status === 'pending'" tone="info" icon="clock" role="status" class="mb-20"><p><b>Pending.</b> Not citable until the server has re-hashed the stored object and the hash is verified. Content, preview and verify open once it is registered.</p></Alert>
            <Alert v-else-if="full.status === 'failed'" tone="bad" role="alert" class="mb-20"><p><b>Failed.</b> The stored object did not match the declared SHA-256 and is never citable. Add the Evidence again.</p></Alert>
        </template>

        <Panel v-if="full" title="Tags" class="mb-20">
            <TagEditor :incident="code" :url="`${base}/tags`" :tags="full.tags" :can-write="page.can_write" />
        </Panel>

        <Panel v-if="page.can_manage && ((isRestricted && registered) || full === null)" title="Named members" class="mb-20">
            <template #head><span class="small muted">{{ named.length }} named</span></template>
            <NamedMembersEditor :members="page.members" :named="named" :saving="busy === 'named'" :error="nameError" :label="`Named members of ${evidenceCode}`" @save="saveNamed" @cancel="nameError = undefined" />
        </Panel>
        <Alert v-if="full?.restricted && page.can_manage" tone="warn" icon="alert" class="mb-20">
            <p><b>Lifting the restriction opens this item to every member of {{ code }}.</b> Use Create redaction instead to share a version with the sensitive content removed.</p>
        </Alert>

        <Alert v-if="full && full.redacted_copies.length > 0" tone="accent" icon="scissors" class="mb-20">
            <p><b>{{ full.redacted_copies.join(', ') }} {{ full.redacted_copies.length === 1 ? 'is the redacted copy' : 'are redacted copies' }} of this item.</b></p>
            <template #action><Btn v-for="copy in full.redacted_copies" :key="copy" size="sm" :href="incidentPath(code, `evidence/${copy}`)">Open {{ copy }}</Btn></template>
        </Alert>

        <Panel v-if="full && full.description.trim() !== ''" title="Description" class="mb-20"><Markdown :html="full.description_html" /></Panel>

        <Panel v-if="full && registered" title="Content preview" class="mb-20">
            <template #head><span v-if="preview.data" class="small muted">{{ preview.data.filename }}, lines {{ preview.start }} to {{ lastLine }} of {{ preview.data.total_lines.toLocaleString('en-GB') }}</span></template>
            <div class="stack">
                <p class="small muted">Viewing a preview is recorded as an accessed entry in the Chain of Custody.</p>
                <p v-if="preview.error" class="small" role="alert">{{ preview.error }}</p>
                <pre v-if="preview.data && preview.data.lines.length > 0" class="pre">{{ lines }}</pre>
                <div class="row">
                    <Btn v-if="!preview.open || preview.error" icon="eye" :disabled="preview.loading" @click="loadPreview(1)">Open preview</Btn>
                    <template v-else-if="preview.data">
                        <Btn icon="arrow-left" :disabled="preview.loading || preview.start <= 1" @click="loadPreview(Math.max(1, preview.start - preview.count))">Earlier lines</Btn>
                        <Btn icon="arrow-right" :disabled="preview.loading || lastLine >= preview.data.total_lines" @click="loadPreview(preview.start + preview.count)">Later lines</Btn>
                    </template>
                </div>
            </div>
        </Panel>

        <Panel v-if="full" title="Cited by" :count="page.cited_by.citations.length" bare class="mb-20">
            <p v-if="page.cited_by.citations.length === 0" class="muted small pad-8">No claim cites this Evidence yet.</p>
            <DataTable v-else caption="Claims that cite this Evidence">
                <template #head><tr><th scope="col">Claim</th><th scope="col">Stance</th><th scope="col">Locator</th><th scope="col">Review State</th></tr></template>
                <tr v-for="c in page.cited_by.citations" :key="`${c.code}-${c.stance}`">
                    <td><Code :code="c.code" :incident="code" /><span class="sub">{{ c.summary }}</span></td>
                    <td><StateBadge :table="states.stance" :state="c.stance" square /></td>
                    <td>{{ c.locator }}</td>
                    <td><StateBadge :table="states.reviewState" :state="c.review_state" /></td>
                </tr>
            </DataTable>
        </Panel>

        <template v-if="full === null">
            <div class="section-title"><h2>Chain of Custody</h2><span class="small muted">Reduced view</span></div>
            <DataTable :caption="`Chain of Custody of ${evidenceCode} visible to members who are not named`">
                <template #head><tr><th scope="col" class="num">No.</th><th scope="col">When (UTC)</th><th scope="col">Action</th><th scope="col">By</th><th scope="col">Detail</th></tr></template>
                <tr v-for="entry in page.custody" :key="entry.number">
                    <td class="num">{{ entry.number }}</td>
                    <td class="time nowrap"><Time :at="entry.occurred_at" /></td>
                    <td><span class="row"><Icon :name="custodyIcons[entry.action]" /><span class="code">{{ entry.action }}</span></span></td>
                    <td><Author v-if="entry.by" :username="entry.by" /><span v-else class="sr">Not shown</span></td>
                    <td class="wrap"><template v-if="entry.detail">{{ entry.detail }}</template><span v-else-if="entry.action === 'redaction_created'" class="muted small">Hash differs from the original</span></td>
                </tr>
                <template v-if="hidden.length > 0" #foot>Entries {{ hidden.join(', ') }} {{ hidden.length === 1 ? 'is' : 'are' }} not shown to you. Numbers keep their true position, so the gap is the only trace of them.</template>
            </DataTable>
        </template>
    </div>

    <aside class="aside" aria-label="Evidence details">
        <Panel title="Details">
            <dl class="dl">
                <dt>Status</dt>
                <dd>
                    <template v-if="full"><StateBadge :table="states.evidenceStatus" :state="full.status" /> <StateBadge v-if="full.restricted" :table="states.evidenceStatus" state="restricted" /></template>
                    <StateBadge v-else :table="states.evidenceStatus" state="restricted" />
                </dd>
                <dt>SHA-256</dt>
                <dd class="block"><span class="copy"><span class="hash mono break-all">{{ item.sha256 }}</span><CopyButton :text="item.sha256" /></span></dd>
                <template v-if="full">
                    <dt>Size</dt><dd>{{ formatBytes(full.size_bytes) }} ({{ full.size_bytes.toLocaleString('en-GB') }} bytes)</dd>
                    <dt>Collected by</dt><dd><Author :username="full.collected_by" /></dd>
                    <dt>Collected at</dt><dd><Time :at="full.collected_at" suffix /></dd>
                    <dt>Collection method</dt><dd>{{ full.collection_method }}</dd>
                    <dt>Saved</dt><dd><Time :at="full.saved_at" suffix /></dd>
                    <dt>Markings</dt><dd><RecordMarkings :tlp="full.tlp" :pap="full.pap" :tlp-inherited="full.tlp_inherited" :pap-inherited="full.pap_inherited" :incident="code" /><button v-if="page.can_write" type="button" class="link-btn block" @click="changingMarkings = true">Change</button></dd>
                    <template v-if="full.supersedes"><dt>Supersedes</dt><dd><Code :code="full.supersedes" :incident="code" /></dd></template>
                    <template v-if="full.superseded_by.length > 0"><dt>Superseded by</dt><dd><Code v-for="c in full.superseded_by" :key="c" :code="c" :incident="code" /></dd></template>
                    <template v-if="full.redacted_from"><dt>Redacted from</dt><dd><Code :code="full.redacted_from" :incident="code" /></dd></template>
                    <template v-if="full.redacted_copies.length > 0"><dt>Redacted copies</dt><dd><Code v-for="c in full.redacted_copies" :key="c" :code="c" :incident="code" /></dd></template>
                    <dt>Cited by</dt><dd>{{ plural(page.cited_by.citations.length, 'record') }}</dd>
                    <dt>Version</dt><dd class="mono">{{ full.version }}</dd>
                </template>
            </dl>
        </Panel>

        <Panel v-if="full === null && item.view === 'restricted'" title="Who can open it">
            <div class="stack stack--sm">
                <div class="small muted">Leads of {{ code }}</div>
                <div v-for="lead in item.leads" :key="lead"><Author :username="lead" /></div>
                <p v-if="!page.can_manage" class="small muted">Named members are listed to Leads only.</p>
            </div>
        </Panel>

        <Panel v-if="full" title="Chain of Custody">
            <template #head><span class="small muted">Append-only</span></template>
            <CustodyFeed :entries="page.custody" :label="`Chain of Custody of ${evidenceCode}`" />
            <template v-if="registered && page.can_write" #foot><Btn size="sm" icon="plus" @click="custody.open = true">Record transfer or export</Btn></template>
        </Panel>
    </aside>

    <MarkingsDialog v-if="full && changingMarkings" open :incident="code" :record="markingsRecord(full)" :label="evidenceCode" :may-loosen="page.can_manage" @close="changingMarkings = false" @saved="markingsSaved" @stale="markingsSaved" />

    <Dialog :open="restrictDialog" :title="`Restrict ${evidenceCode}`" @close="restrictDialog = false">
        <div class="dialog-body">
            <p>Other members will see only that the item exists, its hash and a reduced Chain of Custody. Choose who can open it.</p>
            <NamedMembersEditor :members="page.members" :named="initiallyNamed" :saving="busy === 'named'" :error="nameError" :label="`Named members of ${evidenceCode}`" @save="saveNamed" @cancel="restrictDialog = false" />
        </div>
    </Dialog>

    <Dialog :open="liftDialog" :title="`Lift the restriction on ${evidenceCode}`" @close="liftDialog = false">
        <div class="dialog-body"><p>Every member of {{ code }} will be able to open this item, its content and its preview. A restriction_changed entry is added to the Chain of Custody.</p></div>
        <div class="dialog-foot"><Btn @click="liftDialog = false">Cancel</Btn><Btn variant="danger" :disabled="busy === 'lift'" @click="lift">Lift restriction</Btn></div>
    </Dialog>

    <Dialog :open="redact.open" :title="`Create redaction of ${evidenceCode}`" @close="closeRedact">
        <form @submit.prevent="createRedaction">
            <div class="dialog-body">
                <div class="dropzone">
                    <Icon name="upload" size="lg" />
                    <label class="small"><input class="sr" type="file" required @change="pickFile" /><span class="link-btn">Choose the redacted file</span>. Redactions use the inline path, so the file must be under {{ formatBytes(page.threshold_bytes) }}.</label>
                </div>
                <UploadProgress v-if="redact.file && redact.stage" :name="redact.file.name" :size="redact.file.size" :loaded="redact.sent" :stage="redact.stage" :message="redact.stage === 'failed' ? redact.error : undefined" :cancellable="redact.stage === 'uploading'" @cancel="redacting?.abort()" />
                <Field v-slot="{ id, describedBy, invalid }" label="Title" :error="redact.errors.title?.[0]">
                    <input :id="id" v-model="redact.title" class="input" required maxlength="200" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Alert><p>This creates new Evidence with <span class="code">redacted_from</span> {{ evidenceCode }}. A file with the same hash as the original is refused, and a <span class="code">redaction_created</span> entry is added to the original's Chain of Custody. The new item is not restricted unless you restrict it.</p></Alert>
            </div>
            <div class="dialog-foot"><Btn @click="closeRedact">Cancel</Btn><Btn variant="primary" type="submit" :disabled="busy === 'redact' || redact.file === null">Create redaction</Btn></div>
        </form>
    </Dialog>

    <Dialog :open="custody.open" title="Record a custody entry" @close="custody.open = false">
        <form @submit.prevent="recordCustody">
            <div class="dialog-body">
                <Alert v-if="custody.error" tone="bad" role="alert"><p>{{ custody.error }}</p></Alert>
                <Field v-slot="{ id }" label="Action">
                    <select :id="id" v-model="custody.action" class="select"><option value="transferred">transferred</option><option value="exported">exported</option></select>
                </Field>
                <Field v-slot="{ id }" label="Detail" hint="Who received it, or where it went, and why.">
                    <textarea :id="id" v-model="custody.detail" class="textarea" rows="3" required></textarea>
                </Field>
            </div>
            <div class="dialog-foot"><Btn @click="custody.open = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="busy === 'custody'">Record entry</Btn></div>
        </form>
    </Dialog>
</template>

<style scoped>
.pre { max-height: 28rem; overflow: auto; }
.link-btn { color: var(--accent-text); text-decoration: underline; cursor: pointer; }
</style>
