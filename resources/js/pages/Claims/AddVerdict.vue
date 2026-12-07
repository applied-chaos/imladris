<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
import { kindLabel as observationKindLabel } from '@/components/observations/kinds';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import ConfidenceInput from '@/components/ui/ConfidenceInput.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { useAuth, useIncident } from '@/lib/shared';
import { verdict as verdictSpec } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ target: App.Data.VerdictTargetData }>();

const incident = useIncident();
const auth = useAuth();
const me = computed(() => auth.value.username);
const code = computed(() => incident.value.code);
const back = computed(() => `/incidents/${code.value}/observations/${props.target.code}`);

const choices = [
    { value: 'malicious', hint: 'Evidence shows hostile use' },
    { value: 'suspicious', hint: 'Unusual, not proven' },
    { value: 'benign', hint: 'Evidence shows legitimate use' },
    { value: 'unknown', hint: 'No conclusion possible' },
] as const;

const form = reactive<{ verdict: App.Observations.VerdictValue | ''; confidence: number | null }>({ verdict: '', confidence: null });
const citations = ref<CitationDraft[]>([emptyCitation()]);
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const evidenceFailure = ref('');
const existing = ref<App.Data.VerdictData[]>([]);
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);
const supporting = computed(() => citations.value.filter((c) => c.stance === 'supports' && c.evidence !== '').length);
const ready = computed(() => form.verdict !== '' && supporting.value > 0);

onMounted(async () => {
    const base = `/api/incidents/${code.value}`;
    try {
        evidence.value = await loadCitableEvidence(code.value);
    } catch (error) {
        evidenceFailure.value = `The Evidence list did not load: ${errorMessage(error)}`;
    }
    try {
        existing.value = (await api.get<App.Data.VerdictData[]>(`${base}/verdicts?observation=${props.target.code}`)).filter((v) => v.review_state === 'proposed');
    } catch {
        existing.value = [];
    }
});

async function save(): Promise<void> {
    busy.value = true;
    errors.value = {};
    try {
        await api.post(`/api/incidents/${code.value}/observations/${props.target.code}/verdicts`, {
            verdict: form.verdict,
            confidence: form.confidence,
            citations: citations.value.map((c) => ({ evidence: c.evidence, stance: c.stance, locator: c.locator, excerpt: c.excerpt })),
        });
        toast(`Verdict added to ${props.target.code}.`);
        router.visit(back.value);
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            toast(errorMessage(error), 'bad');
        }
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div>
        <PageHeader :crumbs="[{ label: 'Observations', href: `/incidents/${code}/observations` }, { label: target.code, href: back }, { label: 'Add Verdict' }]" title="Add Verdict">
            <template #meta><span class="code">{{ target.name }}</span><span>{{ observationKindLabel[target.kind] }}. A Verdict is a claim with its own Citations.</span></template>
        </PageHeader>

        <Alert v-for="v in existing" :key="v.code" tone="info" icon="s-proposed" class="mb-16">
            <p><b>{{ v.created_by }} already has a Proposed {{ v.verdict }} Verdict on {{ target.code }}</b> ({{ v.code }}). Yours is recorded separately; Review resolves both.</p>
            <template #action><Btn size="sm" :href="`/incidents/${code}/review?select=${v.code}`">View {{ v.code }}</Btn></template>
        </Alert>

        <Alert v-if="evidenceFailure" tone="bad" icon="alert-octagon" role="alert" class="mb-16"><p>{{ evidenceFailure }}</p></Alert>

        <form class="stack stack--lg" aria-label="Add Verdict" novalidate @submit.prevent="save">
            <Panel>
                <div class="stack">
                    <div class="field">
                        <span id="vlabel" class="label">Verdict</span>
                        <div class="vchoices" role="radiogroup" aria-labelledby="vlabel">
                            <Choice v-for="c in choices" :key="c.value" v-model="form.verdict" name="verdict" :value="c.value">
                                <template #title><span class="row gap-6"><Icon :name="verdictSpec[c.value].icon" />{{ c.value }}</span></template>
                                {{ c.hint }}
                            </Choice>
                        </div>
                        <span v-if="errors.verdict" class="error-text">{{ errors.verdict[0] }}</span>
                    </div>
                    <div class="form-grid">
                        <Field v-slot="{ id, describedBy, invalid }" label="Confidence" optional hint="0 to 100. Empty means none." :error="errors.confidence?.[0]">
                            <ConfidenceInput :id="id" v-model="form.confidence" :described-by="describedBy" :invalid="invalid" />
                        </Field>
                    </div>
                    <div class="field">
                        <span class="label">Markings <span class="opt">(optional)</span></span>
                        <div class="row row--wrap">
                            <MarkingGroup :tlp="incident.default_tlp" :pap="incident.default_pap" :inherited-from="code" />
                            <span class="small muted">Inherited from {{ code }}. Set an override after saving; only a Lead can loosen it.</span>
                        </div>
                    </div>
                </div>
            </Panel>

            <Panel title="Supporting Citation">
                <template #head><span class="badge" :class="supporting > 0 ? 'badge--ok' : 'badge--warn'"><Icon :name="supporting > 0 ? 'check' : 'alert'" />{{ supporting === 0 ? 'No supporting Citation yet' : `${supporting} supporting` }}</span></template>
                <div class="stack">
                    <p class="small muted">At least one Citation with stance Supports is required, and the last one cannot be withdrawn later.</p>
                    <CitationFields v-model="citations" :evidence="evidence" :errors="errors" :min="1" />
                    <p v-if="errors.citations" class="error-text" role="alert">{{ errors.citations[0] }}</p>
                </div>
            </Panel>

            <div class="row justify-between">
                <span class="small muted">Author {{ me }} (you). Review State on save: Accepted. Verdicts from Agents start Proposed until a person accepts them.</span>
                <span class="row"><Link class="btn" :href="back">Cancel</Link><Btn type="submit" variant="primary" :disabled="busy || !ready">Add Verdict</Btn></span>
            </div>
        </form>
    </div>
</template>

<style scoped>
.vchoices { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
</style>
