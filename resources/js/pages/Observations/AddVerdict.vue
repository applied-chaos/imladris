<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation } from '@/components/observations/citations';
import { type ConfidenceLabel, confidenceLabels, confidenceScore } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { incidentPath } from '@/lib/codes';
import { verdict as verdictSpec } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ form: App.Data.ObservationFormData }>();

const shared = usePage();
const incident = computed(() => (shared.props.incident as App.Data.IncidentContextData).incident);
const me = computed(() => (shared.props.auth as { user: App.Data.PrincipalData }).user.username);
const code = computed(() => incident.value.code);
const subject = computed(() => props.form.observation as App.Data.ObservationData);
const here = computed(() => `${incidentPath(code.value, 'observations')}/${subject.value.code}`);

const meanings = {
    malicious: 'Evidence shows hostile use',
    suspicious: 'Unusual, not proven',
    benign: 'Evidence shows legitimate use',
    unknown: 'No conclusion possible',
} as const;
const choices = Object.keys(meanings) as (keyof typeof meanings)[];

const verdict = ref<keyof typeof meanings>('malicious');
const confidence = ref<ConfidenceLabel>('high');
const citations = ref<CitationDraft[]>([emptyCitation(props.form.evidence[0]?.code)]);
const errors = ref<Record<string, string[]>>({});
const problem = ref('');
const saving = ref(false);
const supports = computed(() => citations.value.filter((item) => item.stance === 'supports').length);

async function save(): Promise<void> {
    errors.value = {};
    problem.value = '';
    saving.value = true;
    try {
        await api.post(`/api/incidents/${code.value}/observations/${subject.value.code}/verdicts`, {
            verdict: verdict.value,
            confidence: confidenceScore[confidence.value],
            citations: citations.value,
        });
        toast('Verdict added.');
        router.visit(here.value);
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
            problem.value = error.errors.citations?.[0] ?? '';
        } else {
            problem.value = error instanceof Error ? error.message : 'The Verdict was not added.';
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <div style="max-width: 880px">
        <PageHeader :crumbs="[{ label: 'Observations', href: incidentPath(code, 'observations') }, { label: subject.code, href: here }, { label: 'Add Verdict' }]" :code="subject.code" title="Add Verdict">
            <template #meta><span class="code">{{ subject.name }}</span><span>A Verdict is a claim with its own Citations.</span></template>
        </PageHeader>

        <Alert v-if="form.agent_verdict" style="margin-bottom: 16px" icon="s-proposed">
            <p><b>An agent already has a Proposed Verdict on {{ subject.code }}</b> ({{ form.agent_verdict }}). Yours is recorded separately; Review resolves both.</p>
        </Alert>
        <Alert v-if="problem" tone="bad" role="alert" style="margin-bottom: 16px"><p>{{ problem }}</p></Alert>

        <form class="stack stack--lg" aria-label="Add Verdict" @submit.prevent="save">
            <section class="panel">
                <div class="panel-body stack">
                    <div class="field">
                        <span id="vlabel" class="label">Verdict</span>
                        <div class="vchoices" role="radiogroup" aria-labelledby="vlabel">
                            <label v-for="choice in choices" :key="choice" class="choice" :class="{ 'is-checked': verdict === choice }">
                                <input v-model="verdict" type="radio" name="verdict" :value="choice" />
                                <div>
                                    <b style="display: flex; align-items: center; gap: 6px"><Icon :name="verdictSpec[choice].icon" size="sm" />{{ choice }}</b>
                                    <span>{{ meanings[choice] }}</span>
                                </div>
                            </label>
                        </div>
                        <span v-if="errors.verdict?.[0]" class="error-text">{{ errors.verdict[0] }}</span>
                    </div>
                    <div class="form-grid">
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
                <div class="panel-head">
                    <h2>Supporting Citation</h2>
                    <span class="badge" :class="supports > 0 ? 'badge--ok' : 'badge--warn'"><Icon :name="supports > 0 ? 'check' : 'alert'" />{{ supports }} supports added</span>
                </div>
                <div class="panel-body stack">
                    <p class="small muted">At least one Citation with stance Supports is required, and the last one cannot be withdrawn later.</p>
                    <Alert v-if="form.evidence.length === 0" tone="warn"><p>This Incident has no registered Evidence to cite yet.</p></Alert>
                    <CitationFields v-else v-model="citations" :evidence="form.evidence" :errors="errors" prefix="citations" :min="1" />
                </div>
            </section>

            <div class="row" style="justify-content: space-between">
                <span class="small muted">Author <Author :username="me" /> (you). Review State on save: {{ form.agent ? 'Proposed' : 'Accepted' }}. Verdicts from Agents start Proposed until a person accepts them.</span>
                <span class="row">
                    <Btn :href="here">Cancel</Btn>
                    <Btn type="submit" :disabled="saving || supports === 0 || form.evidence.length === 0">Add Verdict</Btn>
                </span>
            </div>
        </form>
    </div>
</template>

<style scoped>
.vchoices { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
@media (max-width: 860px) { .vchoices { grid-template-columns: repeat(2, 1fr); } }
</style>
