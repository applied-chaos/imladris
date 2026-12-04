<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import { formatBytes, purgeColumn } from '@/components/lifecycle/retention';
import { yearsLabel } from '@/components/lifecycle/status';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import Hash from '@/components/ui/Hash.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { formatDate, plural } from '@/lib/format';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ overview: App.Data.RetentionOverviewData }>();

const years = ref(props.overview.default_years);
const failure = ref('');
const saving = ref(false);

const counts = computed(() => {
    const columns = props.overview.closed.map((row) => purgeColumn(row, props.overview.tombstones));
    const n = (state: string): number => columns.filter((c) => c === state).length;
    const live = n('not_yet') + n('eligible');
    return `${live} closed in retention, ${n('eligible')} eligible, ${n('removing')} purge running, ${n('purged')} purged`;
});
const removing = computed(() => props.overview.tombstones.filter((t) => !t.bytes_removed));
const finished = computed(() => props.overview.tombstones.filter((t) => t.bytes_removed));

async function saveDefault(): Promise<void> {
    saving.value = true;
    failure.value = '';
    try {
        await api.put('/api/admin/retention/default', { years: years.value });
        toast('Default Retention Period saved.');
        router.reload();
    } catch (error) {
        failure.value = error instanceof ApiError ? error.message : 'The default was not saved.';
    } finally {
        saving.value = false;
    }
}

const purging = ref<App.Data.ClosedIncidentData | null>(null);
const preview = ref<App.Data.PurgePreviewData | null>(null);
const previewError = ref('');
const confirm = ref('');
const purgeError = ref<string | undefined>(undefined);
const busy = ref(false);
const matches = computed(() => purging.value !== null && confirm.value === purging.value.code);

async function review(row: App.Data.ClosedIncidentData): Promise<void> {
    purging.value = row;
    preview.value = null;
    previewError.value = '';
    confirm.value = '';
    purgeError.value = undefined;
    try {
        preview.value = await api.get<App.Data.PurgePreviewData>(`/api/admin/retention/incidents/${row.code}/purge`);
    } catch (error) {
        previewError.value = error instanceof ApiError ? error.message : 'The preview could not be loaded.';
    }
}

function close(): void {
    purging.value = null;
}

const timers = new Set<number>();
onBeforeUnmount(() => {
    for (const timer of timers) {
        window.clearTimeout(timer);
    }
});

/** Polls the tombstone until the stored objects are gone; a 404 only means the job has not written it yet. */
function watch(code: string, tries = 0): void {
    const timer = window.setTimeout(async () => {
        timers.delete(timer);
        let done = false;
        try {
            const tombstone = await api.get<App.Data.TombstoneData>(`/api/admin/retention/tombstones/${code}`);
            done = tombstone.bytes_removed;
            router.reload({ only: ['overview'] });
        } catch {
            done = tries > 120;
        }
        if (done) {
            toast(`${code} purged; stored objects removed.`);
        } else {
            watch(code, tries + 1);
        }
    }, 2000);
    timers.add(timer);
}
for (const tombstone of props.overview.tombstones) {
    if (!tombstone.bytes_removed) {
        watch(tombstone.code);
    }
}

async function purge(): Promise<void> {
    const row = purging.value;
    if (row === null || !matches.value) {
        return;
    }
    busy.value = true;
    purgeError.value = undefined;
    try {
        await api.post(`/api/admin/retention/incidents/${row.code}/purge`, { confirm: confirm.value });
        toast(`Purge of ${row.code} queued.`);
        close();
        router.reload({ only: ['overview'] });
        watch(row.code);
    } catch (error) {
        purgeError.value = error instanceof ApiError ? (error.firstError('confirm') ?? error.message) : 'The Purge was not queued.';
    } finally {
        busy.value = false;
    }
}

const purgeBadge = {
    not_yet: { tone: 'plain', icon: 'clock', label: 'Not yet' },
    eligible: { tone: 'warn', icon: 'alert', label: 'Eligible' },
    removing: { tone: 'info', icon: 'loader', label: 'Removing stored objects' },
    purged: { tone: 'ok', icon: 'check', label: 'Purged' },
} as const;
const endsLabel = (row: App.Data.ClosedIncidentData): string => `${yearsLabel(row.years)}, ${row.purge === 'not_yet' ? 'ends' : 'ended'} ${formatDate(row.expires_at)}`;
</script>

<template>
    <PageHeader title="Retention and Purge">
        <template #meta><span>{{ counts }}</span></template>
    </PageHeader>
    <Alert icon="eye-off" role="note" class="gap">
        <p><b>Metadata only.</b> Admins see no Incident contents: only code, title, status, dates and sizes appear here.</p>
    </Alert>
    <Alert v-if="failure" tone="bad" role="alert" class="gap"><p>{{ failure }}</p></Alert>
    <Panel title="Default Retention Period" class="gap">
        <template #head><span class="small muted">System setting</span></template>
        <form class="row row--wrap bottom" @submit.prevent="saveDefault">
            <Field v-slot="{ id }" label="Default for new closures" class="width">
                <select :id="id" v-model.number="years" class="select">
                    <option v-for="item in overview.allowed_years" :key="item" :value="item">{{ yearsLabel(item) }}</option>
                </select>
            </Field>
            <Btn type="submit" :disabled="saving || years === overview.default_years">Save default</Btn>
            <span class="small muted grow">Leads set each Incident's Retention Period when closing. A change applies only to Incidents closed afterwards. Also under <a href="/settings">System settings</a>.</span>
        </form>
    </Panel>
    <DataTable caption="Closed Incidents and their Purge state">
        <template #head>
            <tr>
                <th scope="col">Incident</th><th scope="col">Closed</th><th scope="col">Retention</th><th scope="col">Purge</th>
                <th scope="col" class="num">Evidence bytes</th><th scope="col" class="num"><span class="sr">Action</span></th>
            </tr>
        </template>
        <tr v-if="overview.closed.length === 0"><td colspan="6" class="muted">No Incident has been closed yet.</td></tr>
        <tr v-for="row in overview.closed" :key="row.code">
            <td><span class="code">{{ row.code }}</span><span class="sub">{{ row.title }}</span></td>
            <td class="nowrap"><span class="time">{{ formatDate(row.closed_at) }}</span></td>
            <td class="nowrap">{{ endsLabel(row) }}</td>
            <td><Badge :tone="purgeBadge[purgeColumn(row, overview.tombstones)].tone" :icon="purgeBadge[purgeColumn(row, overview.tombstones)].icon">{{ purgeBadge[purgeColumn(row, overview.tombstones)].label }}</Badge></td>
            <td class="num">{{ formatBytes(row.evidence_bytes) }}</td>
            <td class="num"><Btn v-if="row.purge === 'eligible'" size="sm" variant="danger-outline" @click="review(row)">Review Purge</Btn></td>
        </tr>
    </DataTable>
    <div class="section-title"><h2>Tombstones</h2><span class="small muted">What remains after a Purge</span></div>
    <Panel>
        <p v-if="overview.tombstones.length === 0" class="small muted">Nothing has been purged.</p>
        <div v-else class="stack">
            <template v-for="tombstone in removing" :key="tombstone.code">
                <div class="row row--wrap">
                    <span class="code">{{ tombstone.code }}</span><span>{{ tombstone.title }}</span>
                    <Badge tone="info" icon="loader">Removing stored objects</Badge>
                    <span class="small muted grow">Records deleted <Time :at="tombstone.purged_at" suffix />; the Evidence objects are still being removed</span>
                </div>
                <div class="progress" role="progressbar" aria-label="Evidence objects removed" aria-valuetext="Removal under way"><i class="busy" /></div>
                <p class="small muted">This page checks every two seconds and finishes when the stored objects are gone. Repeating the Purge for a purged Incident finishes byte removal.</p>
                <hr class="divider" />
            </template>
            <template v-for="(tombstone, index) in finished" :key="tombstone.code">
                <hr v-if="index > 0" class="divider" />
                <dl class="dl">
                    <dt>{{ tombstone.code }}</dt>
                    <dd>{{ tombstone.title }} · <Badge tone="ok" icon="check">Purged</Badge> <Time :at="tombstone.purged_at" suffix /></dd>
                    <dt>Kept</dt>
                    <dd>Id, title, opened, closed and purged dates, purging Admin <Author :username="tombstone.purged_by" />, hash manifest of {{ tombstone.manifest.length }} Evidence {{ plural(tombstone.manifest.length, 'item') }} (<Hash :value="tombstone.manifest_sha256" :length="6" />)</dd>
                    <dt>Objects</dt>
                    <dd><Badge tone="ok" icon="check">All removed</Badge></dd>
                </dl>
            </template>
        </div>
    </Panel>

    <Dialog :open="purging !== null" :title="`Purge ${purging?.code ?? ''}`" @close="close">
        <div class="dialog-body">
            <template v-if="purging">
                <p class="small muted">{{ purging.title }} · closed {{ formatDate(purging.closed_at) }} · Retention ended {{ formatDate(purging.expires_at) }}</p>
                <Alert tone="bad" role="alert"><p><b>This cannot be undone.</b> Purge is the only hard delete. Records, Evidence objects and audit entries of this Incident are removed; only a tombstone remains.</p></Alert>
                <Alert v-if="previewError" tone="bad" role="alert"><p>{{ previewError }}</p></Alert>
                <dl v-if="preview" class="dl">
                    <dt>Records removed</dt>
                    <dd>{{ preview.case_data.filter((c) => c.count > 0).map((c) => `${c.count} ${c.label}`).join(', ') || 'No records' }}, custody and audit entries</dd>
                    <dt>Evidence objects</dt>
                    <dd>{{ preview.evidence_items }} {{ plural(preview.evidence_items, 'item') }}, {{ formatBytes(preview.evidence_bytes) }}</dd>
                    <dt>Kept as tombstone</dt>
                    <dd>Id, title, dates, purging Admin, hash manifest of {{ preview.manifest_hashes }} Evidence {{ plural(preview.manifest_hashes, 'item') }}</dd>
                </dl>
                <Field v-slot="{ id, describedBy, invalid }" :label="`Type ${purging.code} to confirm`" :error="purgeError" :hint="matches ? `Matches ${purging.code}.` : ''">
                    <input :id="id" v-model="confirm" class="input" autocomplete="off" spellcheck="false" :aria-describedby="describedBy" :aria-invalid="invalid" />
                </Field>
            </template>
        </div>
        <div class="dialog-foot">
            <Btn @click="close">Cancel</Btn>
            <Btn variant="danger" icon="trash" :disabled="!matches || busy || preview === null" @click="purge">Purge {{ purging?.code }}</Btn>
        </div>
    </Dialog>
</template>

<style scoped>
.gap { margin-bottom: 20px; }
.bottom { align-items: flex-end; }
.width { width: 220px; }
.sub { display: block; }
.busy { width: 40%; animation: sweep 1.4s ease-in-out infinite alternate; }
@keyframes sweep { from { margin-left: 0; } to { margin-left: 60%; } }
@media (prefers-reduced-motion: reduce) { .busy { animation: none; width: 100%; } }
</style>
