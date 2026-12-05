<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import ReferenceItemPicker from '@/components/claims/ReferenceItemPicker.vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, loadCitableEvidence } from '@/components/observations/citations';
import { type ConfidenceLabel, confidenceLabels, confidenceScore, kindLabel as observationKindLabel } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import Field from '@/components/ui/Field.vue';
import MoreFields from '@/components/ui/MoreFields.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { useAuth, useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ target: App.Data.VerdictTargetData }>();

const incident = useIncident();
const auth = useAuth();
const me = computed(() => auth.value.username);
const code = computed(() => incident.value.code);
const back = computed(() => `/incidents/${code.value}/observations/${props.target.code}`);

const kind = ref<'malware' | 'tool'>('malware');
const reference = ref('');
const confidence = ref<ConfidenceLabel | ''>('');
const description = ref('');
const citations = ref<CitationDraft[]>([]);
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const evidenceFailure = ref('');
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const busy = ref(false);

const moreErrors = computed(() => Object.keys(errors.value).some((key) => key === 'confidence' || key === 'description' || key.startsWith('citations')));

onMounted(async () => {
    try {
        evidence.value = await loadCitableEvidence(code.value);
    } catch (error) {
        evidenceFailure.value = `The Evidence list did not load: ${errorMessage(error)}`;
    }
});

async function save(): Promise<void> {
    busy.value = true;
    errors.value = {};
    problem.value = '';
    try {
        await api.post(`/api/incidents/${code.value}/reference-links`, {
            type: 'sample-of',
            source: props.target.code,
            reference: reference.value,
            ...(confidence.value === '' ? {} : { confidence: confidenceScore[confidence.value] }),
            ...(description.value.trim() === '' ? {} : { description: description.value }),
            ...(citations.value.length === 0 ? {} : { citations: citations.value.map((c) => ({ evidence: c.evidence, stance: c.stance, locator: c.locator, excerpt: c.excerpt })) }),
        });
        toast(`${props.target.code} linked as a sample.`);
        router.visit(back.value);
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            problem.value = errorMessage(error);
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div class="measure">
        <PageHeader :crumbs="[{ label: 'Observations', href: `/incidents/${code}/observations` }, { label: target.code, href: back }, { label: 'Link to Malware or Tool' }]" title="Link to Malware or Tool">
            <template #meta><span class="code">{{ target.name }}</span><span>{{ observationKindLabel[target.kind] }}. Says this File is a sample of a family or tool; it is a claim with its own Citations.</span></template>
        </PageHeader>

        <Alert v-if="problem" tone="bad" role="alert" icon="alert-octagon" class="mb-16"><p><b>The link was not recorded.</b> {{ problem }}</p></Alert>
        <Alert v-if="evidenceFailure" tone="bad" icon="alert-octagon" role="alert" class="mb-16"><p>{{ evidenceFailure }}</p></Alert>

        <form class="stack stack--lg" aria-label="Link File to Malware or Tool" novalidate @submit.prevent="save">
            <Panel>
                <div class="stack">
                    <div class="field">
                        <span id="klabel" class="label">Is a sample of</span>
                        <div class="kchoices" role="radiogroup" aria-labelledby="klabel">
                            <Choice v-model="kind" name="kind" value="malware"><template #title>Malware</template>A family such as Qakbot</Choice>
                            <Choice v-model="kind" name="kind" value="tool"><template #title>Tool</template>For example PsExec</Choice>
                        </div>
                    </div>
                    <Field v-slot="{ id, describedBy, invalid }" :label="kind === 'malware' ? 'Malware' : 'Tool'" :hint="`Only items in Reference Data can be linked. A Lead or Admin adds a missing ${kind}.`" :error="errors.reference?.[0] ?? errors.source?.[0]">
                        <ReferenceItemPicker :id="id" v-model="reference" :kind="kind" :label="kind === 'malware' ? 'Malware' : 'Tool'" :described-by="describedBy" :invalid="invalid" />
                    </Field>
                    <MoreFields :count="3" :open="moreErrors">
                        <Field v-slot="{ id }" label="Confidence" optional :error="errors.confidence?.[0]">
                            <select :id="id" v-model="confidence" class="select"><option value="">Not stated</option><option v-for="name in confidenceLabels" :key="name" :value="name">{{ name }}</option></select>
                        </Field>
                        <Field v-slot="{ id }" label="Description" optional :error="errors.description?.[0]" class="full">
                            <textarea :id="id" v-model="description" class="textarea" rows="3"></textarea>
                        </Field>
                        <div class="field full">
                            <span class="label">Citations <span class="opt">optional</span></span>
                            <p class="hint">A Citation is needed before a reviewer can accept the link.</p>
                            <Alert v-if="evidence.length === 0" tone="info"><p>This Incident has no registered Evidence yet. Upload it first, then cite it from the link.</p></Alert>
                            <CitationFields v-else v-model="citations" :evidence="evidence" :errors="errors" />
                        </div>
                    </MoreFields>
                </div>
            </Panel>

            <div class="row justify-between actions">
                <span class="small muted">Author {{ me }} (you). Review State on save: Accepted. Links from Agents start Proposed.</span>
                <span class="row"><Link class="btn" :href="back">Cancel</Link><Btn variant="primary" type="submit" :disabled="busy || reference === ''">Add link</Btn></span>
            </div>
        </form>
    </div>
</template>

<style scoped>
.kchoices { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
@media (max-width: 520px) {
    .actions { flex-direction: column-reverse; align-items: stretch; }
    .actions > * { justify-content: center; min-height: 44px; }
}
</style>
