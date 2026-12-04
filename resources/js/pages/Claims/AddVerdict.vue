<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onMounted, reactive, ref } from 'vue';
import { confidenceScore, observationKindLabel } from '@/components/claims/claims';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { verdict as verdictSpec } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ target: App.Data.VerdictTargetData }>();

const shell = usePage();
const incident = computed(() => (shell.props.incident as App.Data.IncidentContextData).incident);
const me = computed(() => (shell.props.auth as { user: App.Data.PrincipalData }).user.username);
const code = computed(() => incident.value.code);
const back = computed(() => `/incidents/${code.value}/observations/${props.target.code}`);

const choices = [
    { value: 'malicious', hint: 'Evidence shows hostile use' },
    { value: 'suspicious', hint: 'Unusual, not proven' },
    { value: 'benign', hint: 'Evidence shows legitimate use' },
    { value: 'unknown', hint: 'No conclusion possible' },
] as const;

interface CitationRow {
    evidence: string;
    stance: 'supports' | 'refutes';
    locator: string;
    excerpt: string;
}
const blank = (): CitationRow => ({ evidence: '', stance: 'supports', locator: '', excerpt: '' });

const form = reactive({ verdict: 'malicious', confidence: 'high' as keyof typeof confidenceScore });
const citations = ref<CitationRow[]>([blank()]);
const evidence = ref<{ code: string; title: string }[]>([]);
const existing = ref<App.Data.VerdictData[]>([]);
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);
const supporting = computed(() => citations.value.filter((c) => c.stance === 'supports' && c.evidence !== '').length);

onMounted(async () => {
    const base = `/api/incidents/${code.value}`;
    try {
        const items = await api.get<(App.Data.EvidenceData | App.Data.RestrictedEvidenceData)[]>(`${base}/evidence`);
        evidence.value = items.flatMap((e) => (e.view === 'full' && e.status === 'registered' ? [{ code: e.code, title: e.title }] : []));
    } catch {
        evidence.value = [];
    }
    try {
        existing.value = (await api.get<App.Data.VerdictData[]>(`${base}/verdicts?observation=${props.target.code}`)).filter((v) => v.review_state === 'proposed');
    } catch {
        existing.value = [];
    }
});

function remove(index: number): void {
    citations.value = citations.value.filter((_, i) => i !== index);
}

async function save(): Promise<void> {
    busy.value = true;
    errors.value = {};
    try {
        await api.post(`/api/incidents/${code.value}/observations/${props.target.code}/verdicts`, {
            verdict: form.verdict,
            confidence: confidenceScore[form.confidence],
            citations: citations.value.map((c) => ({ evidence: c.evidence, stance: c.stance, locator: c.locator, excerpt: c.excerpt })),
        });
        toast(`Verdict added to ${props.target.code}.`);
        router.visit(back.value);
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            toast(error instanceof Error ? error.message : 'The Verdict was not added.', 'bad');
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

        <Alert v-for="v in existing" :key="v.code" tone="info" icon="s-proposed" style="margin-bottom: 16px">
            <p><b>{{ v.created_by }} already has a Proposed {{ v.verdict }} Verdict on {{ target.code }}</b> ({{ v.code }}). Yours is recorded separately; Review resolves both.</p>
            <template #action><Btn size="sm" :href="`/incidents/${code}/review?select=${v.code}`">View {{ v.code }}</Btn></template>
        </Alert>

        <form class="stack stack--lg" aria-label="Add Verdict" novalidate @submit.prevent="save">
            <Panel>
                <div class="stack">
                    <div class="field">
                        <span id="vlabel" class="label">Verdict</span>
                        <div class="vchoices" role="radiogroup" aria-labelledby="vlabel">
                            <Choice v-for="c in choices" :key="c.value" v-model="form.verdict" name="verdict" :value="c.value">
                                <template #title><span class="row" style="gap: 6px"><Icon :name="verdictSpec[c.value].icon" />{{ c.value }}</span></template>
                                {{ c.hint }}
                            </Choice>
                        </div>
                        <span v-if="errors.verdict" class="error-text">{{ errors.verdict[0] }}</span>
                    </div>
                    <div class="form-grid">
                        <Field v-slot="{ id }" label="Confidence" :error="errors.confidence?.[0]">
                            <select :id="id" v-model="form.confidence" class="select">
                                <option v-for="(_, name) in confidenceScore" :key="name" :value="name">{{ name }}</option>
                            </select>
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
                <template #head><span class="badge" :class="supporting > 0 ? 'badge--ok' : 'badge--warn'"><Icon :name="supporting > 0 ? 'check' : 'alert'" />{{ supporting }} supports added</span></template>
                <div class="stack">
                    <p class="small muted">At least one Citation with stance Supports is required, and the last one cannot be withdrawn later.</p>
                    <div v-for="(c, index) in citations" :key="index" class="panel" style="background: var(--panel-2)">
                        <div class="panel-body stack stack--sm">
                            <div class="row">
                                <b class="small grow">Citation {{ index + 1 }}</b>
                                <Btn v-if="citations.length > 1" variant="ghost" size="sm" icon="x" icon-only :aria-label="`Remove Citation ${index + 1}`" @click="remove(index)" />
                            </div>
                            <div class="form-grid">
                                <Field v-slot="{ id, describedBy, invalid }" label="Evidence" hint="Only registered Evidence in this Incident can be cited." :error="errors[`citations.${index}.evidence`]?.[0]">
                                    <select :id="id" v-model="c.evidence" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                                        <option value="" disabled>Choose Evidence</option>
                                        <option v-for="e in evidence" :key="e.code" :value="e.code">{{ e.code }} {{ e.title }}</option>
                                    </select>
                                </Field>
                                <div class="field">
                                    <span :id="`st${index}`" class="label">Stance</span>
                                    <div class="row" role="radiogroup" :aria-labelledby="`st${index}`">
                                        <label class="choice" :class="{ 'is-checked': c.stance === 'supports' }" style="padding: 7px 12px"><input v-model="c.stance" type="radio" :name="`stance${index}`" value="supports" /><b>Supports</b></label>
                                        <label class="choice" :class="{ 'is-checked': c.stance === 'refutes' }" style="padding: 7px 12px"><input v-model="c.stance" type="radio" :name="`stance${index}`" value="refutes" /><b>Refutes</b></label>
                                    </div>
                                </div>
                                <Field v-slot="{ id }" label="Locator" hint="Record id, line range or offset." :error="errors[`citations.${index}.locator`]?.[0]">
                                    <input :id="id" v-model="c.locator" class="input" />
                                </Field>
                                <Field v-slot="{ id }" label="Excerpt" optional :error="errors[`citations.${index}.excerpt`]?.[0]">
                                    <input :id="id" v-model="c.excerpt" class="input" />
                                </Field>
                            </div>
                        </div>
                    </div>
                    <p v-if="errors.citations" class="error-text" role="alert">{{ errors.citations[0] }}</p>
                    <div><Btn size="sm" icon="plus" @click="citations.push(blank())">Add Citation</Btn></div>
                </div>
            </Panel>

            <div class="row" style="justify-content: space-between">
                <span class="small muted">Author {{ me }} (you). Review State on save: Accepted. Verdicts from Agents start Proposed until a person accepts them.</span>
                <span class="row"><Link class="btn" :href="back">Cancel</Link><Btn type="submit" :disabled="busy">Add Verdict</Btn></span>
            </div>
        </form>
    </div>
</template>

<style scoped>
.vchoices { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
</style>
