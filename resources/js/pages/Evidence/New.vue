<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, reactive, ref, useTemplateRef } from 'vue';
import { collectionMethods, typeOptions } from '@/components/evidence/evidence';
import { hashFile } from '@/components/evidence/hash';
import { describeError, newSession, uploadEvidence } from '@/components/evidence/upload';
import MarkingPicker from '@/components/markings/MarkingPicker.vue';
import MarkdownField from '@/components/text/MarkdownField.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import UploadProgress from '@/components/ui/UploadProgress.vue';
import { stageLabel, type UploadStage } from '@/components/ui/uploadStage';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { formatBytes, parseUtc } from '@/lib/format';
import { parseRole, roleLabel } from '@/lib/roles';
import { useAuth, useIncident } from '@/lib/shared';
import { isAbort, useUnloadGuard } from '@/lib/upload';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.EvidenceNewPageData }>();

const incidentRef = useIncident();
const incident = incidentRef.value;
const me = useAuth().value.username;
const code = incident.code;
const base = `/api/incidents/${code}`;

const file = ref<File | null>(null);
const path = ref<App.Evidence.UploadPath | null>(null);
const hash = ref<string | null>(null);
const hashed = ref(0);
const hashError = ref('');
const sent = ref(0);
const uploading = ref(false);
const failure = ref('');
const errors = ref<Record<string, string[]>>({});
const stage = ref<UploadStage | null>(null);
const progressEl = useTemplateRef<HTMLElement>('progressEl');
let abort: AbortController | null = null;
let sending: AbortController | null = null;
useUnloadGuard(computed(() => uploading.value && stage.value === 'uploading'));
let session = newSession();

const methods: readonly string[] = collectionMethods;
const form = reactive({
    title: '',
    description: '',
    type: 'file' as App.Evidence.EvidenceType,
    method: methods[0] ?? '',
    collected_by: me,
    collected_at: new Date().toISOString().slice(0, 16).replace('T', ' '),
    source_system: '',
    tlp: incident.default_tlp,
    pap: incident.default_pap,
    restrict: false,
    named: [] as string[],
    supersedes: '',
});

const percent = (done: number): number => (file.value === null || file.value.size === 0 ? 100 : Math.floor((done / file.value.size) * 100));
const people = computed(() => props.page.members.map((m) => m.username));
const locked = computed(() => [...new Set([me, form.collected_by])]);
const extra = computed(() => form.named.filter((name) => !locked.value.includes(name)));
const addable = computed(() => people.value.filter((name) => !locked.value.includes(name) && !form.named.includes(name)));
const adding = ref('');
const role = (username: string): string => {
    const parsed = parseRole(props.page.members.find((m) => m.username === username)?.role ?? '');
    return parsed === undefined ? '' : roleLabel[parsed];
};
const ownMarkings = computed(() => ({
    tlp: form.tlp === incident.default_tlp ? undefined : form.tlp,
    pap: form.pap === incident.default_pap ? undefined : form.pap,
}));
const inherited = computed(() => ownMarkings.value.tlp === undefined && ownMarkings.value.pap === undefined);
const changingMarkings = ref(false);
const collectedIso = computed(() => parseUtc(form.collected_at));
const ready = computed(
    () => file.value !== null && hash.value !== null && !uploading.value && form.title.trim() !== '' && form.source_system.trim() !== '' && collectedIso.value !== null,
);

async function choose(next: File | undefined): Promise<void> {
    if (next === undefined) {
        return;
    }
    abort?.abort();
    abort = new AbortController();
    const signal = abort.signal;
    file.value = next;
    hash.value = null;
    hashed.value = 0;
    hashError.value = '';
    path.value = null;
    stage.value = null;
    failure.value = '';
    session = newSession();
    if (form.title === '') {
        form.title = next.name;
    }
    try {
        const policy = await api.get<App.Data.UploadPolicyData>(`/api/evidence/upload-policy?size_bytes=${Math.max(next.size, 1)}`);
        path.value = policy.path;
        hash.value = await hashFile(next, (done) => (hashed.value = done), signal);
    } catch (error) {
        if (!signal.aborted) {
            hashError.value = describeError(error);
        }
    }
}

function onPick(event: Event): void {
    const input = event.target;
    void choose(input instanceof HTMLInputElement ? input.files?.[0] : undefined);
}

function onDrop(event: DragEvent): void {
    if (!uploading.value) {
        void choose(event.dataTransfer?.files[0]);
    }
}

function addNamed(): void {
    if (adding.value !== '') {
        form.named.push(adding.value);
        adding.value = '';
    }
}

async function submit(): Promise<void> {
    const upload = file.value;
    if (upload === null || hash.value === null || path.value === null || collectedIso.value === null) {
        return;
    }
    uploading.value = true;
    failure.value = '';
    errors.value = {};
    sent.value = 0;
    stage.value = 'uploading';
    sending = new AbortController();
    // The submit button is far below the File panel, so bring the progress into view.
    void nextTick(() => progressEl.value?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
    try {
        const evidence = await uploadEvidence(
            base,
            upload,
            hash.value,
            {
                title: form.title.trim(),
                ...(form.description.trim() === '' ? {} : { description: form.description }),
                type: form.type,
                source_system: form.source_system.trim(),
                collection_method: form.method,
                collected_at: collectedIso.value,
                collected_by: form.collected_by,
                ...(form.supersedes.trim() === '' ? {} : { supersedes: form.supersedes.trim().toUpperCase() }),
                ...(form.restrict ? { restricted_to: form.named } : {}),
            },
            path.value,
            ownMarkings.value,
            (done) => {
                sent.value = done;
                if (done >= upload.size) {
                    // Inline: the server is hashing and registering; multipart: it is completing the parts, and settling re-hashes.
                    stage.value = path.value === 'multipart' ? 'verifying' : 'processing';
                }
            },
            session,
            sending.signal,
        );
        stage.value = 'done';
        router.visit(incidentPath(code, `evidence/${evidence.code}`));
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
            changingMarkings.value ||= errors.value.tlp !== undefined || errors.value.pap !== undefined;
        }
        stage.value = 'failed';
        failure.value = isAbort(error)
            ? 'Cancelled. Start upload again to carry on; parts already stored are kept.'
            : describeError(error);
        uploading.value = false;
    }
}

onBeforeUnmount(() => {
    abort?.abort();
    sending?.abort();
});
const err = (field: string): string | undefined => errors.value[field]?.[0];
</script>

<template>
    <div class="measure">
    <PageHeader title="Add Evidence" :crumbs="[{ label: 'Evidence', href: incidentPath(code, 'evidence') }, { label: 'Add Evidence' }]">
        <template #meta><span>Evidence cannot be edited once saved. To correct it, add new Evidence that supersedes it.</span></template>
    </PageHeader>

    <form class="stack stack--lg" aria-label="Add Evidence" @submit.prevent="submit">
        <Panel title="File">
            <div class="stack">
                <!-- biome-ignore lint/a11y/noStaticElementInteractions: drop target only, the file input is the keyboard path -->
                <div class="dropzone" @dragover.prevent @drop.prevent="onDrop">
                    <Icon name="file" size="lg" />
                    <div v-if="file"><b>{{ file.name }}</b> <span class="muted">{{ formatBytes(file.size) }}</span></div>
                    <div v-else>Drop a file here</div>
                    <div class="small">
                        {{ file ? 'Drop another file here to replace it, or' : 'or' }}
                        <label class="link-btn"><input class="sr" type="file" :disabled="uploading" @change="onPick" /><span>choose a file</span></label>.
                    </div>
                </div>
                <Alert v-if="path === 'multipart' && file" role="status">
                    <p><b>{{ formatBytes(file.size) }}, above the {{ formatBytes(page.threshold_bytes) }} inline limit: uploads in parts.</b> The browser sends the parts straight to storage. The item stays Pending, and cannot be cited, until the server has re-hashed it and the hash is verified.</p>
                </Alert>
                <Alert v-else-if="path === 'inline' && file" role="status">
                    <p><b>{{ formatBytes(file.size) }}, within the {{ formatBytes(page.threshold_bytes) }} inline limit: uploads through the app.</b> The server hashes it and registers it at once.</p>
                </Alert>
                <Alert v-if="hashError" tone="bad" role="alert"><p>{{ hashError }}</p></Alert>
                <div v-if="file" class="stack stack--sm">
                    <div class="row row--wrap">
                        <span class="label">SHA-256 computed in your browser</span><span class="grow"></span>
                        <span class="small muted">{{ formatBytes(hashed) }} of {{ formatBytes(file.size) }}, {{ percent(hashed) }}%</span>
                    </div>
                    <div class="progress" role="progressbar" aria-label="SHA-256 computation" :aria-valuenow="percent(hashed)" aria-valuemin="0" aria-valuemax="100"><i :style="{ width: `${percent(hashed)}%` }"></i></div>
                    <p v-if="hash" class="small muted">SHA-256 <span class="hash mono">{{ hash }}</span>. The server checks its own hash against this one.</p>
                    <p v-else class="small muted">Hash so far is not final. The upload starts when you press Start upload after it completes, and the server checks its own hash against this one.</p>
                </div>
                <div v-if="file && stage" ref="progressEl">
                    <UploadProgress
                    :name="file.name"
                    :size="file.size"
                    :loaded="sent"
                    :stage="stage"
                    :message="stage === 'failed' ? failure : undefined"
                    :cancellable="stage === 'uploading'"
                    @cancel="sending?.abort()"
                    />
                </div>
            </div>
        </Panel>

        <Panel title="Description">
            <div class="form-grid">
                <Field v-slot="{ id, describedBy, invalid }" class="full" label="Title" :error="err('title')">
                    <input :id="id" v-model="form.title" class="input" required maxlength="200" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <MarkdownField v-model="form.description" class="full" label="Description" optional :error="err('description')" :rows="4" :maxlength="10000" />
                <Field v-slot="{ id }" label="Type" :error="err('type')">
                    <select :id="id" v-model="form.type" class="select"><option v-for="t in typeOptions" :key="t.value" :value="t.value">{{ t.label }}</option></select>
                </Field>
                <Field v-slot="{ id }" label="Collection method" :error="err('collection_method')">
                    <select :id="id" v-model="form.method" class="select"><option v-for="m in collectionMethods" :key="m">{{ m }}</option></select>
                </Field>
                <Field v-slot="{ id }" label="Collected by" hint="Always named when the item is restricted, as is the uploader." :error="err('collected_by')">
                    <select :id="id" v-model="form.collected_by" class="select"><option v-for="name in people" :key="name">{{ name }}</option></select>
                </Field>
                <Field v-slot="{ id, describedBy, invalid }" label="Collected at (UTC)" :error="err('collected_at') ?? (collectedIso === null ? 'Use the form 2026-12-03 07:30' : undefined)">
                    <input :id="id" v-model="form.collected_at" class="input input--time" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
                <Field v-slot="{ id, describedBy, invalid }" class="full" label="Source" hint="Where it was taken from and how, so a reader can repeat it." :error="err('source_system')">
                    <input :id="id" v-model="form.source_system" class="input" required maxlength="500" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
            </div>
        </Panel>

        <Panel title="Markings">
            <div class="stack">
                <div class="row row--wrap">
                    <MarkingGroup :tlp="form.tlp" :pap="form.pap" :inherited-from="inherited ? code : undefined" />
                    <span class="small muted">{{ inherited ? `Inherited from ${code}.` : `Set for this item; ${code} defaults to ${incident.default_tlp} and ${incident.default_pap}.` }}</span>
                    <Btn v-if="!changingMarkings" size="sm" :aria-expanded="false" @click="changingMarkings = true">Change markings</Btn>
                </div>
                <template v-if="changingMarkings">
                    <div class="form-grid">
                        <MarkingPicker v-model="form.tlp" kind="TLP" :current="incident.default_tlp" :default-value="incident.default_tlp" :may-loosen="page.may_loosen" />
                        <MarkingPicker v-model="form.pap" kind="PAP" :current="incident.default_pap" :default-value="incident.default_pap" :may-loosen="page.may_loosen" />
                    </div>
                    <p class="hint">{{ page.may_loosen ? 'As a Lead you may also loosen markings.' : 'Analysts may only make markings stricter than the Incident default. Loosening them needs a Lead, and the options above are limited to what you may choose.' }}</p>
                </template>
            </div>
        </Panel>

        <Panel title="Access and supersession">
            <div class="stack">
                <label class="choice" :class="{ 'is-checked': form.restrict }">
                    <input v-model="form.restrict" type="checkbox" />
                    <div><b>Restrict to named members</b><span>Other members see only that the item exists, its hash and a reduced Chain of Custody. Agents are never named.</span></div>
                </label>
                <div v-if="form.restrict" class="field">
                    <span class="label">Named members</span>
                    <div class="row row--wrap">
                        <Badge v-for="name in locked" :key="name" icon="lock">{{ name }}<span class="small muted">{{ name === me ? 'uploader' : 'collector' }}</span></Badge>
                        <span v-for="name in extra" :key="name" class="badge badge--accent">
                            {{ name }}
                            <button type="button" class="chip-x" :aria-label="`Remove ${name}`" @click="form.named = form.named.filter((n) => n !== name)"><Icon name="x" size="sm" /></button>
                        </span>
                    </div>
                    <div class="row mt-8">
                        <select v-model="adding" class="select" aria-label="Add a named member">
                            <option value="">Add a named member</option>
                            <option v-for="name in addable" :key="name" :value="name">{{ name }} ({{ role(name) }})</option>
                        </select>
                        <Btn :disabled="adding === ''" @click="addNamed">Add</Btn>
                    </div>
                    <span v-if="err('restricted_to')" class="error-text">{{ err('restricted_to') }}</span>
                    <span v-else class="hint">Uploader and collector are always named.</span>
                </div>
                <Field v-slot="{ id, describedBy, invalid }" label="Supersedes" optional hint="The older item stays on record and is marked superseded. You need content access to it." :error="err('supersedes')">
                    <input :id="id" v-model="form.supersedes" class="input input--code mono" placeholder="EV-025" pattern="EV-\d+" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
            </div>
        </Panel>

        <div class="row">
        <p id="start-hint" class="small muted grow" aria-live="polite">
            {{ uploading && stage ? `${stageLabel[stage]}${stage === 'uploading' ? `, ${percent(sent)}%` : ''}` : file === null ? 'Choose a file to begin.' : hash === null ? 'Start upload unlocks when the SHA-256 is complete.' : 'Ready to upload.' }}
        </p>
            <Btn :href="incidentPath(code, 'evidence')">Cancel</Btn>
            <Btn variant="primary" type="submit" aria-describedby="start-hint" :disabled="!ready">{{ uploading ? 'Uploading' : 'Start upload' }}</Btn>
        </div>
    </form>
    </div>
</template>

<style scoped>
.link-btn { color: var(--accent-text); text-decoration: underline; cursor: pointer; }
.link-btn:focus-within { outline: 2px solid var(--focus); outline-offset: 2px; }
.chip-x { display: inline-grid; place-items: center; border: 0; background: none; color: inherit; padding: 0; cursor: pointer; }
</style>
