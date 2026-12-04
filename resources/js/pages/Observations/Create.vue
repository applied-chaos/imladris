<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AttributeFields, { type Values } from '@/components/observations/AttributeFields.vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import type { CitationDraft } from '@/components/observations/citations';
import { type ConfidenceLabel, confidenceLabels, confidenceScore, kindFields, kindIcon, kindLabel, kindPrefix, kinds, payloadFrom, valuesFrom } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Field from '@/components/ui/Field.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ form: App.Data.ObservationFormData }>();

const shared = usePage();
const incident = computed(() => (shared.props.incident as App.Data.IncidentContextData).incident);
const me = computed(() => (shared.props.auth as { user: App.Data.PrincipalData }).user.username);
const code = computed(() => incident.value.code);
const list = computed(() => incidentPath(code.value, 'observations'));
const base = computed(() => `/api/incidents/${code.value}`);

const kind = ref<App.Observations.Kind>('host');
const values = ref<Values>(valuesFrom('host', {}));
const confidence = ref<ConfidenceLabel>('med');
const citations = ref<CitationDraft[]>([]);
const relations = ref<{ type: string; other: string }[]>([]);
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const duplicate = computed(() => /([A-Z]{2}-\d+)/.exec(problem.value)?.[1]);
const saving = ref(false);

watch(kind, (next) => {
    values.value = valuesFrom(next, {});
    errors.value = {};
    problem.value = '';
});

const reviewOnSave = computed(() => (props.form.agent ? 'Proposed' : 'Accepted'));
const flat = computed(() => Object.entries(errors.value).filter(([key]) => !kindFields[kind.value].some((field) => field.name === key) && !key.startsWith('citations')));

function reset(): void {
    errors.value = {};
    problem.value = '';
}

async function save(): Promise<void> {
    reset();
    saving.value = true;
    const body: Record<string, unknown> = { kind: kind.value, ...payloadFrom(kind.value, values.value) };
    if (kind.value === 'exposure') {
        body.confidence = confidenceScore[confidence.value];
    }
    let created: App.Data.ObservationData;
    try {
        created = await api.post<App.Data.ObservationData>(`${base.value}/observations`, body);
    } catch (error) {
        saving.value = false;
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            problem.value = error instanceof Error ? error.message : 'The Observation was not created.';
        }
        return;
    }
    const failed: string[] = [];
    for (const draft of citations.value) {
        try {
            await api.post(`${base.value}/observations/${created.code}/citations`, { ...draft });
        } catch (error) {
            failed.push(`Citation of ${draft.evidence}: ${error instanceof Error ? error.message : 'not added'}`);
        }
    }
    for (const relation of relations.value.filter((row) => row.other !== '')) {
        try {
            await api.post(`${base.value}/relationships`, { type: relation.type, source: created.code, target: relation.other });
        } catch (error) {
            failed.push(`Relationship to ${relation.other}: ${error instanceof Error ? error.message : 'not recorded'}`);
        }
    }
    saving.value = false;
    toast(failed.length === 0 ? `${created.code} was created.` : `${created.code} was created, but ${failed.length} follow-up ${failed.length === 1 ? 'step' : 'steps'} failed: ${failed.join('; ')}`, failed.length === 0 ? 'ok' : 'bad');
    router.visit(`${list.value}/${created.code}`);
}

const choose = (prefix: string): App.Data.ObservationChoiceData[] => props.form.observations.filter((item) => item.code !== prefix);
</script>

<template>
    <div style="max-width: 880px">
        <PageHeader :crumbs="[{ label: 'Observations', href: list }, { label: 'New Observation' }]" title="New Observation">
            <template #meta>
                <Badge tone="plain" :icon="kindIcon[kind]">{{ kindLabel[kind] }}</Badge>
                <span class="author"><Author :username="me" />(you)</span>
                <span>Review State on save: {{ reviewOnSave }}</span>
            </template>
        </PageHeader>

        <Alert v-if="problem" tone="bad" role="alert" icon="alert-octagon" style="margin-bottom: 20px">
            <p><b>This Observation was not created.</b> {{ problem }}</p>
            <template v-if="duplicate" #action><Btn size="sm" :href="`${list}/${duplicate}`">Open {{ duplicate }}</Btn></template>
        </Alert>
        <Alert v-if="flat.length > 0" tone="bad" role="alert" icon="alert-octagon" style="margin-bottom: 20px">
            <p><b>{{ flat.length === 1 ? '1 problem stops' : `${flat.length} problems stop` }} this Observation being created.</b> <template v-for="[field, messages] in flat" :key="field">{{ messages[0] }} </template></p>
        </Alert>

        <form class="stack stack--lg" aria-label="New Observation" @submit.prevent="save">
            <section class="panel">
                <div class="panel-head"><h2>Kind</h2></div>
                <div class="panel-body stack">
                    <div class="kinds" role="radiogroup" aria-label="Observation Kind">
                        <label v-for="item in kinds" :key="item" class="choice" :class="{ 'is-checked': kind === item }">
                            <input v-model="kind" type="radio" name="kind" :value="item" />
                            <div><b>{{ kindLabel[item] }}</b><span class="mono">{{ kindPrefix[item] }}</span></div>
                        </label>
                    </div>
                    <p class="hint">Host, IP Address, Domain Name, Network, Service and File are unique within an Incident by natural key, for example protocol, port and Host for a Service. Recording the same one again is refused and names the existing Observation.</p>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>{{ kindLabel[kind] }}</h2></div>
                <div class="panel-body stack">
                    <AttributeFields v-model="values" :kind="kind" :choices="form.observations" :errors="errors" />
                    <div v-if="kind === 'exposure'" class="form-grid">
                        <Field v-slot="{ id }" label="Confidence">
                            <select :id="id" v-model="confidence" class="select"><option v-for="label in confidenceLabels" :key="label" :value="label">{{ label }}</option></select>
                        </Field>
                    </div>
                    <div class="field">
                        <span class="label">Markings <span class="opt">optional</span></span>
                        <div class="row row--wrap">
                            <span class="markings">
                                <MarkingBadge kind="TLP" :value="incident.default_tlp" :inherited-from="code" />
                                <MarkingBadge kind="PAP" :value="incident.default_pap" :inherited-from="code" />
                            </span>
                            <span class="small muted">Inherited from {{ code }}. Set an override after saving; only a Lead can loosen it.</span>
                        </div>
                    </div>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>Citations</h2><span class="badge badge--plain">{{ citations.length }} added</span></div>
                <div class="panel-body stack">
                    <Alert v-if="form.evidence.length === 0" tone="info"><p>This Incident has no registered Evidence yet. Upload Evidence first, then cite it here or from the record.</p></Alert>
                    <CitationFields v-else v-model="citations" :evidence="form.evidence" :errors="errors" prefix="citations" />
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>Relationships <span class="opt muted small" style="font-weight: 400">optional</span></h2></div>
                <div class="panel-body stack--sm stack">
                    <div v-for="(relation, index) in relations" :key="index" class="form-grid">
                        <Field v-slot="{ id }" label="Type">
                            <select :id="id" v-model="relation.type" class="select"><option v-for="type in form.relationship_types" :key="type" :value="type">{{ type }}</option></select>
                        </Field>
                        <Field v-slot="{ id }" label="Other Observation">
                            <select :id="id" v-model="relation.other" class="select"><option value="">Choose</option><option v-for="item in choose('')" :key="item.code" :value="item.code">{{ item.code }} {{ item.name }}</option></select>
                        </Field>
                    </div>
                    <div><Btn size="sm" icon="plus" @click="relations.push({ type: form.relationship_types[0] ?? 'related-to', other: '' })">Add Relationship</Btn></div>
                    <p class="hint">{{ relations.length === 0 ? 'None added. Relationships can also be added from the new Observation.' : 'Each is recorded from the new Observation to the one you pick.' }}</p>
                </div>
            </section>

            <div class="row" style="justify-content: flex-end">
                <Btn :href="list">Cancel</Btn>
                <Btn variant="primary" type="submit" :disabled="saving">Create {{ kindLabel[kind] }}</Btn>
            </div>
        </form>
    </div>
</template>

<style scoped>
.kinds { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
.kinds .choice { padding: 8px 10px; }
.kinds .choice div { display: flex; justify-content: space-between; align-items: baseline; gap: 6px; width: 100%; }
@media (max-width: 860px) { .kinds { grid-template-columns: repeat(2, 1fr); } }
</style>
