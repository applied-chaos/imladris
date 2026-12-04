<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation } from '@/components/observations/citations';
import { kindFields, kindIcon, kindLabel } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { plural } from '@/lib/format';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ subject: App.Data.ObservationChoiceData; candidates: App.Data.ObservationChoiceData[]; absorb: string }>();

const shared = usePage();
const incident = computed(() => (shared.props.incident as App.Data.IncidentContextData).incident);
const me = computed(() => (shared.props.auth as { user: App.Data.PrincipalData }).user.username);
const code = computed(() => incident.value.code);
const base = computed(() => `/api/incidents/${code.value}`);
const list = computed(() => incidentPath(code.value, 'observations'));
const here = computed(() => `${list.value}/${props.subject.code}`);
const closed = computed(() => incident.value.status === 'closed');

const absorbed = ref(props.candidates.some((item) => item.code === props.absorb) ? props.absorb : '');
const preview = ref<App.Data.MergePreviewData | null>(null);
const choices = ref<Record<string, 'survivor' | 'absorbed' | 'both'>>({});
const citations = ref<CitationDraft[]>([]);
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const loading = ref(false);
const merging = ref(false);
const merges = ref<App.Data.MergeRecordData[]>([]);

const conflicts = computed(() => preview.value?.fields.filter((field) => field.state === 'conflict') ?? []);
const identical = computed(() => preview.value?.fields.filter((field) => field.state === 'identical') ?? []);
const unresolved = computed(() => conflicts.value.filter((field) => choices.value[field.field] === undefined));
const textual = (field: string): boolean => {
    const spec = kindFields[props.subject.kind].find((item) => item.name === field);
    return spec !== undefined && (spec.type === undefined || spec.type === 'text' || spec.type === 'textarea') && field !== 'name';
};
const label = (field: string): string => kindFields[props.subject.kind].find((item) => item.name === field)?.label ?? field;
const moved = computed(() => preview.value?.moves.reduce((sum, move) => sum + move.count, 0) ?? 0);
const ready = computed(() => preview.value !== null && unresolved.value.length === 0 && citations.value.length > 0 && !merging.value && !closed.value);

async function loadMerges(): Promise<void> {
    merges.value = await api.get<App.Data.MergeRecordData[]>(`${base.value}/observations/${props.subject.code}/merges`);
}

async function loadPreview(): Promise<void> {
    preview.value = null;
    problem.value = '';
    errors.value = {};
    choices.value = {};
    if (absorbed.value === '') {
        return;
    }
    loading.value = true;
    try {
        preview.value = await api.get<App.Data.MergePreviewData>(`${base.value}/observations/${absorbed.value}/merge-preview?into=${props.subject.code}`);
        if (evidence.value.length === 0) {
            const rows = await api.get<App.Data.EvidenceData[]>(`${base.value}/evidence`);
            evidence.value = rows.filter((row) => row.status === 'registered').map((row) => ({ code: row.code, title: row.title, sha256: row.sha256 }));
        }
        citations.value = [emptyCitation(evidence.value[0]?.code)];
    } catch (error) {
        problem.value = error instanceof Error ? error.message : 'The comparison did not load.';
    } finally {
        loading.value = false;
    }
}

watch(absorbed, loadPreview);
onMounted(() => {
    void loadMerges();
    void loadPreview();
});

async function merge(): Promise<void> {
    if (preview.value === null) {
        return;
    }
    merging.value = true;
    problem.value = '';
    errors.value = {};
    try {
        await api.post(`${base.value}/observations/${absorbed.value}/merge`, {
            into: props.subject.code,
            version: preview.value.absorbed.version,
            into_version: preview.value.survivor.version,
            resolutions: choices.value,
            citations: citations.value,
        });
        toast(`${absorbed.value} was merged into ${props.subject.code}.`);
        router.visit(here.value);
    } catch (error) {
        if (isStale<App.Data.ObservationData>(error)) {
            problem.value = `${error.body.message} ${error.body.current.code} is now version ${error.body.current.version}; the comparison was reloaded.`;
            await loadPreview();
        } else if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
            problem.value = error.errors.resolutions?.[0] ?? error.errors.citations?.[0] ?? 'The Merge was refused. Check the fields below.';
        } else {
            problem.value = error instanceof Error ? error.message : 'The Merge failed.';
        }
    } finally {
        merging.value = false;
    }
}

const reversing = ref('');
async function reverse(record: App.Data.MergeRecordData): Promise<void> {
    reversing.value = record.id;
    try {
        await api.post(`${base.value}/merges/${record.id}/reverse`);
        toast(`Merge of ${record.absorbed} reversed.`);
        await loadMerges();
        router.reload({ only: ['candidates', 'incident'] });
    } catch (error) {
        toast(error instanceof Error ? error.message : 'The Merge was not reversed.', 'bad');
    } finally {
        reversing.value = '';
    }
}

</script>

<template>
    <div style="max-width: 1000px">
        <PageHeader :crumbs="[{ label: 'Observations', href: list }, { label: subject.code, href: here }, { label: 'Merge' }]" :code="subject.code" :title="absorbed ? `Merge ${absorbed} into ${subject.code}` : `Merge into ${subject.code}`">
            <template #meta>
                <Badge tone="plain" :icon="kindIcon[subject.kind]">{{ kindLabel[subject.kind] }}</Badge>
                <span>Same Kind</span><span class="sep"></span><span>Nothing is recorded until you merge</span>
            </template>
            <template #actions>
                <Btn :href="here">Cancel</Btn>
                <Btn variant="primary" icon="merge" :disabled="!ready" @click="merge">Merge into {{ subject.code }}</Btn>
            </template>
        </PageHeader>

        <Alert style="margin-bottom: 20px" icon="user">
            <p><b>Merging is for people.</b> Agents can record and cite but cannot merge or reverse. You are <Author :username="me" />, so you can do both.</p>
        </Alert>
        <Alert v-if="closed" tone="warn" style="margin-bottom: 20px"><p>{{ code }} is closed. Merges are read-only until the Incident is reopened.</p></Alert>
        <Alert v-if="problem" tone="bad" role="alert" style="margin-bottom: 20px" icon="alert-octagon"><p>{{ problem }}</p></Alert>

        <h2 style="margin-bottom: 12px">1. Compare</h2>
        <div class="panel" style="margin-bottom: 16px">
            <div class="panel-body">
                <Field v-slot="{ id }" label="Observation to absorb" :hint="candidates.length === 0 ? `There is no other ${kindLabel[subject.kind]} in ${code}.` : `Its Relationships, Citations and dependants move to ${subject.code}.`">
                    <select :id="id" v-model="absorbed" class="select">
                        <option value="">Choose a {{ kindLabel[subject.kind] }}</option>
                        <option v-for="item in candidates" :key="item.code" :value="item.code">{{ item.code }} {{ item.name }}</option>
                    </select>
                </Field>
            </div>
        </div>
        <p v-if="loading" class="muted">Loading the comparison.</p>

        <template v-if="preview">
            <div class="vs" style="margin-bottom: 16px">
                <section v-for="(side, index) in [preview.survivor, preview.absorbed]" :key="side.code" class="panel" :style="index === 0 ? 'border-color: var(--ok-line)' : undefined">
                    <div class="panel-head">
                        <div class="cmp-h"><Link class="code" :href="`${list}/${side.code}`">{{ side.code }}</Link><b>{{ side.name }}</b></div>
                        <Badge v-if="index === 0" tone="ok" icon="s-supported">Survives</Badge>
                        <Badge v-else tone="plain" icon="merge">Absorbed</Badge>
                    </div>
                    <div class="panel-body">
                        <dl class="dl">
                            <dt>Author</dt><dd><Author :username="side.created_by" /></dd>
                            <dt>Review State</dt><dd><StateBadge :table="states.reviewState" :state="side.review_state" /></dd>
                            <dt>Relationships</dt><dd>{{ side.relationships }}</dd>
                            <dt>Created</dt><dd><Time :at="side.created_at" suffix /></dd>
                            <dt>Version</dt><dd class="mono">{{ side.version }}</dd>
                        </dl>
                    </div>
                </section>
            </div>

            <h3 style="margin-bottom: 8px">Conflicts <span class="count">{{ conflicts.length }}</span></h3>
            <p class="small muted" style="margin-bottom: 8px">
                Every field that differs needs a choice.
                <template v-if="identical.length > 0">Identical fields ({{ identical.map((f) => label(f.field)).join(', ') }}) merge without one.</template>
                Plain text can keep both values.
            </p>
            <DataTable v-if="conflicts.length > 0" :caption="`Conflicting fields between ${subject.code} and ${absorbed}`" style="margin-bottom: 28px">
                <template #head>
                    <tr><th scope="col">Field</th><th scope="col">{{ subject.code }} (survivor)</th><th scope="col">{{ absorbed }} (absorbed)</th><th scope="col">Keep</th></tr>
                </template>
                <tr v-for="field in conflicts" :key="field.field">
                    <td>{{ label(field.field) }}</td>
                    <td class="wrap">{{ field.survivor }}</td>
                    <td class="wrap">{{ field.absorbed }}</td>
                    <td>
                        <div class="res" role="radiogroup" :aria-label="`Keep for ${label(field.field)}`">
                            <label class="row" style="gap: 6px"><input v-model="choices[field.field]" type="radio" :name="`r-${field.field}`" value="survivor" />Survivor</label>
                            <label class="row" style="gap: 6px"><input v-model="choices[field.field]" type="radio" :name="`r-${field.field}`" value="absorbed" />Absorbed</label>
                            <label v-if="textual(field.field)" class="row" style="gap: 6px"><input v-model="choices[field.field]" type="radio" :name="`r-${field.field}`" value="both" />Both</label>
                        </div>
                    </td>
                </tr>
            </DataTable>
            <p v-else class="muted" style="margin-bottom: 28px">No field conflicts. Nothing to choose.</p>

            <h2 style="margin-bottom: 12px">2. Cite the duplicate-of Relationship</h2>
            <section class="panel" style="margin-bottom: 28px">
                <div class="panel-body stack">
                    <p class="small muted">A Merge records <code>{{ absorbed }} duplicate-of {{ subject.code }}</code>. It needs at least one supporting Citation so the claim traces to Evidence.</p>
                    <Alert v-if="evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence to cite. Upload Evidence first.</p></Alert>
                    <CitationFields v-else v-model="citations" :evidence="evidence" :errors="errors" supports-only prefix="citations" :min="1" />
                </div>
            </section>

            <h2 style="margin-bottom: 12px">3. What will move</h2>
            <section class="panel" style="margin-bottom: 28px">
                <div class="panel-body stack">
                    <div class="stats moves" style="margin-bottom: 0">
                        <div v-for="move in preview.moves" :key="move.name" class="stat">
                            <span class="label">{{ move.label }}</span><span class="value">{{ move.count }}</span>
                            <span v-if="move.collisions.length > 0" class="note">{{ plural(move.collisions.length, 'collision') }} merge too</span>
                        </div>
                        <div v-if="preview.moves.length === 0" class="stat"><span class="label">Records</span><span class="value">{{ moved }}</span></div>
                    </div>
                    <ul class="small" style="margin: 0; padding-left: 18px">
                        <li>{{ absorbed }} becomes a tombstone: it keeps its code and points to {{ subject.code }}.</li>
                        <li>A duplicate-of Relationship is recorded with {{ plural(citations.length, 'Citation') }}.</li>
                        <li v-if="preview.proposed.length > 0">
                            Moved claims keep their Review State.
                            {{ preview.proposed.map((item) => item.code).join(', ') }} came from {{ [...new Set(preview.proposed.map((item) => item.author))].join(', ') }} and stay Proposed.
                        </li>
                        <li>The Merge is audited. Reverse it below, or from the History of {{ subject.code }}, to restore {{ absorbed }} and everything that moved.</li>
                    </ul>
                </div>
            </section>
        </template>

        <section id="merges" aria-labelledby="h-merges">
            <div class="section-title" style="margin-top: 0"><h2 id="h-merges">Merges of {{ subject.code }}</h2><span class="muted small">{{ merges.length }} recorded</span></div>
            <DataTable :caption="`Merges of ${subject.code}`">
                <template #head>
                    <tr><th scope="col">Survivor</th><th scope="col">Absorbed</th><th scope="col">Merged by</th><th scope="col" class="num">Merged (UTC)</th><th scope="col"><span class="sr">Actions</span></th></tr>
                </template>
                <tr v-if="merges.length === 0"><td colspan="5" class="muted">No Merge yet.</td></tr>
                <tr v-for="record in merges" :key="record.id">
                    <td><Link class="code" :href="`${list}/${record.survivor}`">{{ record.survivor }}</Link></td>
                    <td><Link class="code" :href="`${list}/${record.absorbed}`">{{ record.absorbed }}</Link><span class="sub">{{ record.duplicate_of }} duplicate-of</span></td>
                    <td><Author :username="record.merged_by" /></td>
                    <td class="num"><Time :at="record.merged_at" /></td>
                    <td class="num">
                        <Badge v-if="record.reversed" tone="plain" icon="undo">Reversed <Time v-if="record.reversed_at" :at="record.reversed_at" /></Badge>
                        <Btn v-else-if="!closed" size="sm" variant="danger-outline" icon="undo" :disabled="reversing === record.id" @click="reverse(record)">Reverse</Btn>
                    </td>
                </tr>
            </DataTable>
            <p class="hint" style="margin-top: 8px">Reversing is refused while a later Merge of the survivor stands, and a second time. Reversing restores exactly what moved.</p>
        </section>
    </div>
</template>

<style scoped>
.vs { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
.cmp-h { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.res { display: flex; gap: 16px; flex-wrap: wrap; }
.moves { grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); }
@media (max-width: 860px) { .vs { grid-template-columns: 1fr; } }
</style>
