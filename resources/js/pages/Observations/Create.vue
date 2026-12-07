<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CategoryPicker from '@/components/categories/CategoryPicker.vue';
import RecordMarkings from '@/components/markings/RecordMarkings.vue';
import AttributeFields, { type Values } from '@/components/observations/AttributeFields.vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import type { CitationDraft } from '@/components/observations/citations';
import { type AttributePayload, kindFields, kindIcon, kindLabel, kindPrefix, kinds, payloadFrom, valuesFrom } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import ConfidenceInput from '@/components/ui/ConfidenceInput.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, conflictCodes } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { errorMessage } from '@/lib/format';
import { useAuth, useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ form: App.Data.ObservationFormData }>();

const incident = useIncident();
const auth = useAuth();
const me = computed(() => auth.value.username);
const code = computed(() => incident.value.code);
const list = computed(() => incidentPath(code.value, 'observations'));
const base = computed(() => `/api/incidents/${code.value}`);

const kind = ref<App.Observations.Kind>('host');
const values = ref<Values>(valuesFrom('host', {}));
const confidence = ref<number | null>(null);
const category = ref<string | null>(null);
const citations = ref<CitationDraft[]>([]);
const relations = ref<{ type: App.Observations.RelationshipType; other: string }[]>([]);
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const duplicate = ref<string | undefined>(undefined);
const saving = ref(false);

watch(kind, (next) => {
    category.value = null;
    values.value = valuesFrom(next, {});
    errors.value = {};
    problem.value = '';
});

const reviewOnSave = computed(() => (props.form.agent ? 'Proposed' : 'Accepted'));
const flat = computed(() => Object.entries(errors.value).filter(([key]) => !kindFields[kind.value].some((field) => field.name === key) && key !== 'confidence' && !key.startsWith('citations')));

function reset(): void {
    errors.value = {};
    problem.value = '';
    duplicate.value = undefined;
}

async function save(): Promise<void> {
    reset();
    saving.value = true;
    const body: AttributePayload = {
        kind: kind.value,
        ...payloadFrom(kind.value, values.value),
        ...(kind.value === 'exposure' && confidence.value !== null ? { confidence: confidence.value } : {}),
        ...(category.value === null ? {} : { category: category.value }),
    };
    let created: App.Data.ObservationData;
    try {
        created = await api.post<App.Data.ObservationData>(`${base.value}/observations`, body);
    } catch (error) {
        saving.value = false;
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            problem.value = errorMessage(error);
            duplicate.value = conflictCodes(error)[0];
        }
        return;
    }
    const failed: string[] = [];
    for (const draft of citations.value) {
        try {
            await api.post(`${base.value}/observations/${created.code}/citations`, { ...draft });
        } catch (error) {
            failed.push(`Citation of ${draft.evidence}: ${errorMessage(error)}`);
        }
    }
    for (const relation of relations.value.filter((row) => row.other !== '')) {
        try {
            await api.post(`${base.value}/relationships`, { type: relation.type, source: created.code, target: relation.other });
        } catch (error) {
            failed.push(`Relationship to ${relation.other}: ${errorMessage(error)}`);
        }
    }
    saving.value = false;
    toast(failed.length === 0 ? `${created.code} was created.` : `${created.code} was created, but ${failed.length} follow-up ${failed.length === 1 ? 'step' : 'steps'} failed: ${failed.join('; ')}`, failed.length === 0 ? 'ok' : 'bad');
    router.visit(`${list.value}/${created.code}`);
}

</script>

<template>
    <div class="measure">
        <PageHeader :crumbs="[{ label: 'Observations', href: list }, { label: 'New Observation' }]" title="New Observation">
            <template #meta>
                <Badge tone="plain" :icon="kindIcon[kind]">{{ kindLabel[kind] }}</Badge>
                <span class="author"><Author :username="me" />(you)</span>
                <span>Review State on save: {{ reviewOnSave }}</span>
            </template>
        </PageHeader>

        <Alert v-if="problem" tone="bad" role="alert" icon="alert-octagon" class="mb-20">
            <p><b>This Observation was not created.</b> {{ problem }}</p>
            <template v-if="duplicate" #action><Btn size="sm" :href="`${list}/${duplicate}`">Open {{ duplicate }}</Btn></template>
        </Alert>
        <Alert v-if="flat.length > 0" tone="bad" role="alert" icon="alert-octagon" class="mb-20">
            <p><b>{{ flat.length === 1 ? '1 problem stops' : `${flat.length} problems stop` }} this Observation being created.</b> <template v-for="[field, messages] in flat" :key="field">{{ messages[0] }} </template></p>
        </Alert>

        <form novalidate class="stack stack--lg" aria-label="New Observation" @submit.prevent="save">
            <section class="panel">
                <div class="panel-head"><h2>Kind</h2></div>
                <div class="panel-body stack">
                    <div class="kinds" role="radiogroup" aria-label="Observation Kind">
                        <Choice v-for="item in kinds" :key="item" v-model="kind" name="kind" :value="item"><template #title>{{ kindLabel[item] }}</template><span class="mono">{{ kindPrefix[item] }}</span></Choice>
                    </div>
                    <details class="hint"><summary>How duplicates are handled</summary><p>Host, IP Address, Domain Name, Network, Autonomous System, Service and File are unique within an Incident by natural key. Recording the same one again is refused and names the existing Observation.</p></details>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><h2>{{ kindLabel[kind] }}</h2></div>
                <div class="panel-body stack">
                    <AttributeFields v-model="values" :kind="kind" :choices="form.observations" :errors="errors" />
                    <div v-if="kind === 'exposure'" class="form-grid">
                        <Field v-slot="{ id, describedBy, invalid }" label="Confidence" optional hint="0 to 100. Empty means none." :error="errors.confidence?.[0]">
                            <ConfidenceInput :id="id" v-model="confidence" :described-by="describedBy" :invalid="invalid" />
                        </Field>
                    </div>
                    <div class="form-grid"><CategoryPicker v-model="category" subject="observation" :kind="kind" :error="errors.category?.[0]" /></div>
                    <div class="field marking-row">
                        <span class="label">Markings <span class="opt">optional</span></span>
                        <div class="row row--wrap">
                            <RecordMarkings :tlp="incident.default_tlp" :pap="incident.default_pap" tlp-inherited pap-inherited :incident="code" />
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
                <div class="panel-head"><h2>Relationships <span class="opt muted small fw-normal">optional</span></h2></div>
                <div class="panel-body stack--sm stack">
                    <div v-for="(relation, index) in relations" :key="index" class="form-grid">
                        <Field v-slot="{ id }" label="Type">
                            <select :id="id" v-model="relation.type" class="select"><option v-for="type in form.relationship_types" :key="type" :value="type">{{ type }}</option></select>
                        </Field>
                        <Field v-slot="{ id }" label="Other Observation">
                            <select :id="id" v-model="relation.other" class="select"><option value="">Choose</option><option v-for="item in form.observations" :key="item.code" :value="item.code">{{ item.code }} {{ item.name }}</option></select>
                        </Field>
                    </div>
                    <div><Btn size="sm" icon="plus" @click="relations.push({ type: form.relationship_types[0] ?? 'related-to', other: '' })">Add Relationship</Btn></div>
                    <p class="hint">{{ relations.length === 0 ? 'None added. Relationships can also be added from the new Observation.' : 'Each is recorded from the new Observation to the one you pick.' }}</p>
                </div>
            </section>

            <div class="row justify-end actions">
                <Btn :href="list">Cancel</Btn>
                <Btn variant="primary" type="submit" :disabled="saving">Create {{ kindLabel[kind] }}</Btn>
            </div>
        </form>
    </div>
</template>

<style scoped>
.kinds { display: grid; grid-template-columns: repeat(auto-fill, minmax(10.5rem, 1fr)); gap: 8px; }
.kinds .choice { padding: 8px 10px; }
.kinds .choice div { display: flex; justify-content: space-between; align-items: baseline; gap: 6px; width: 100%; }
/* Markings are a different job from the Kind's attributes: a wider gap than the field rhythm sets them apart. */
.marking-row { margin-top: 8px; padding-top: 16px; border-top: 1px solid var(--line); }
.actions { flex-wrap: wrap; }
@media (max-width: 520px) {
    .kinds { grid-template-columns: repeat(2, 1fr); }
    .actions { flex-direction: column-reverse; align-items: stretch; }
    .actions > * { justify-content: center; min-height: 44px; }
}
</style>
