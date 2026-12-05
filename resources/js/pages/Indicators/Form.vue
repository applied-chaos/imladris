<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { doneAtToUtc } from '@/components/actions/actions';
import IndicatorLinkPicker from '@/components/indicators/IndicatorLinkPicker.vue';
import {
    disclosed,
    fromLinkData,
    type IndicatorType,
    type LinkDraft,
    linkErrors,
    localTime,
    type PatternType,
    patternExcerpt,
    patternHint,
    patternLabel,
    patternTypes,
    type Tactic,
    tacticLabel,
    typeLabel,
} from '@/components/indicators/indicators';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Field from '@/components/ui/Field.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { useIncident } from '@/lib/shared';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.IndicatorFormPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const existing = computed(() => props.page.detail?.indicator ?? null);
const list = computed(() => `/incidents/${code.value}/indicators`);
const back = computed(() => (existing.value === null ? list.value : `${list.value}/${existing.value.code}`));

const initial = {
    patternType: existing.value?.pattern_type ?? ('stix' as PatternType),
    pattern: existing.value?.pattern ?? '',
    name: existing.value?.name ?? '',
    description: existing.value?.description ?? '',
    validFrom: localTime(existing.value?.valid_from ?? null),
    validUntil: localTime(existing.value?.valid_until ?? null),
    types: [...(existing.value?.indicator_types ?? [])] as IndicatorType[],
    phases: [...(existing.value?.kill_chain_phases ?? [])] as Tactic[],
    confidence: existing.value?.confidence?.toString() ?? '',
};
const form = reactive({ ...initial });
const links = ref<LinkDraft[]>((existing.value?.links ?? []).map(fromLinkData));
const citations = ref<CitationDraft[]>([]);
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const evidenceFailure = ref('');
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);
const stale = ref(false);
const citing = ref(false);

const open = reactive(disclosed({ ...form, indicates: links.value.filter((l) => l.relation === 'indicates').length }, {}));
const problems = computed(() => linkErrors(errors.value));
const indicatesCount = computed(() => links.value.filter((l) => l.relation === 'indicates').length);
const closedAll = computed(() => !open.name && !open.description && !open.validity && !open.classify && !open.indicates && !open.more && !citing.value);

async function startCiting(): Promise<void> {
    citing.value = true;
    try {
        evidence.value = await loadCitableEvidence(code.value);
    } catch (error) {
        evidenceFailure.value = `The Evidence list did not load: ${errorMessage(error)}`;
    }
    citations.value = [emptyCitation(evidence.value[0]?.code)];
}

/** An empty name is filled from the pattern so the one required API field never blocks a quick entry. */
function nameToSend(): string {
    const typed = form.name.trim();
    return typed !== '' ? typed : `${patternLabel[form.patternType]} rule ${patternExcerpt(form.pattern, 60)}`.slice(0, 200);
}

function body(): Record<string, unknown> {
    const from = doneAtToUtc(form.validFrom);
    const fields: Record<string, unknown> = {
        name: nameToSend(),
        description: form.description,
        indicator_types: form.types,
        kill_chain_phases: form.phases,
        confidence: form.confidence.trim() === '' ? null : Number(form.confidence),
        valid_until: doneAtToUtc(form.validUntil),
        links: links.value.map((l) => ({ relation: l.relation, code: l.code })),
    };
    if (from !== null && (existing.value === null || form.validFrom !== initial.validFrom)) {
        fields.valid_from = from;
    }
    return fields;
}

async function save(): Promise<void> {
    errors.value = {};
    stale.value = false;
    if (existing.value === null && form.pattern.trim() === '') {
        errors.value = { pattern: ['The pattern field is required.'] };
        return;
    }
    busy.value = true;
    const base = `/api/incidents/${code.value}/indicators`;
    try {
        const saved =
            existing.value === null
                ? await api.post<App.Data.IndicatorDetailData>(base, {
                      ...body(),
                      pattern_type: form.patternType,
                      pattern: form.pattern,
                      citations: citations.value.filter((c) => c.evidence !== '').map((c) => ({ evidence: c.evidence, stance: c.stance, locator: c.locator, excerpt: c.excerpt })),
                  })
                : await api.patch<App.Data.IndicatorDetailData>(`${base}/${existing.value.code}`, { ...body(), version: existing.value.version });
        toast(existing.value === null ? `${saved.indicator.code} was recorded.` : `${saved.indicator.code} was saved.`);
        router.visit(`${list.value}/${saved.indicator.code}`);
    } catch (error) {
        if (isStale<App.Data.IndicatorData>(error)) {
            stale.value = true;
        } else if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
            const wanted = disclosed({ ...form, indicates: indicatesCount.value }, error.errors);
            for (const key of ['name', 'description', 'validity', 'classify', 'indicates', 'more'] as const) {
                open[key] ||= wanted[key];
            }
        } else if (error instanceof ApiError && error.status === 409) {
            errors.value = { pattern: [error.message] };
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
        <PageHeader
            :crumbs="[{ label: 'Indicators', href: list }, ...(existing ? [{ label: existing.code, href: back }] : []), { label: existing ? 'Edit' : 'New' }]"
            :title="existing ? `Edit ${existing.code}` : 'New Indicator'"
        >
            <template #meta><span>Detection content built on what the Incident found. Most arrive by Import or Agent; this form is for the occasional one.</span></template>
        </PageHeader>

        <Alert v-if="stale" tone="warn" role="alert" class="mb-16">
            <p><b>{{ existing?.code }} changed since you opened it.</b> Reload to see the current version, then make your edit again.</p>
            <template #action><Btn size="sm" icon="refresh" @click="router.reload()">Reload</Btn></template>
        </Alert>

        <form class="stack stack--lg form-narrow" :aria-label="existing ? `Edit ${existing.code}` : 'New Indicator'" novalidate @submit.prevent="save">
            <Panel>
                <div class="stack">
                    <template v-if="existing">
                        <dl class="dl dl--wide">
                            <dt>Pattern type</dt><dd>{{ patternLabel[existing.pattern_type] }}</dd>
                            <dt>Pattern</dt><dd><pre class="pattern">{{ existing.pattern }}</pre></dd>
                        </dl>
                        <p class="small muted">The type and pattern are fixed once recorded. For a different rule, record a new Indicator.</p>
                    </template>
                    <template v-else>
                        <Field v-slot="{ id, describedBy, invalid }" label="Pattern type" :hint="patternHint[form.patternType]" :error="errors.pattern_type?.[0]">
                            <select :id="id" v-model="form.patternType" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                                <option v-for="t in patternTypes" :key="t" :value="t">{{ patternLabel[t] }}</option>
                            </select>
                        </Field>
                        <Field v-slot="{ id, describedBy, invalid }" label="Pattern" :error="errors.pattern?.[0]">
                            <textarea :id="id" v-model="form.pattern" class="textarea mono" rows="5" required spellcheck="false" autocomplete="off" placeholder="[ipv4-addr:value = '203.0.113.9']" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                    </template>

                    <Field v-slot="{ id, describedBy }" label="Based on" optional hint="The Observations this rule was built from. Pick from the Incident's Observations." :error="errors.links?.[0]">
                        <IndicatorLinkPicker v-model="links" :incident="code" :id="id" :relations="['based-on']" label="Based on" :errors="problems" :described-by="describedBy" placeholder="Search Observations by code or name" />
                    </Field>
                </div>
            </Panel>

            <Panel title="More">
                <div class="stack">
                    <div class="disclosures row row--wrap">
                        <Btn v-if="!open.name" size="sm" icon="plus" :aria-expanded="false" @click="open.name = true">Name</Btn>
                        <Btn v-if="!open.description" size="sm" icon="plus" :aria-expanded="false" @click="open.description = true">Description</Btn>
                        <Btn v-if="!open.validity" size="sm" icon="plus" :aria-expanded="false" @click="open.validity = true">Validity</Btn>
                        <Btn v-if="!open.classify" size="sm" icon="plus" :aria-expanded="false" @click="open.classify = true">Types and kill chain</Btn>
                        <Btn v-if="!open.indicates" size="sm" icon="plus" :aria-expanded="false" @click="open.indicates = true">Indicates</Btn>
                        <Btn v-if="!open.more" size="sm" icon="plus" :aria-expanded="false" @click="open.more = true">Confidence and markings</Btn>
                        <Btn v-if="!existing && !citing" size="sm" icon="plus" :aria-expanded="false" @click="startCiting">Cite Evidence</Btn>
                    </div>
                    <p v-if="closedAll" class="small muted">Optional details stay closed until you need them. Without a name, one is made from the pattern.</p>

                    <Field v-if="open.name" v-slot="{ id, describedBy, invalid }" label="Name" optional hint="At most 200 characters." :error="errors.name?.[0]">
                        <input :id="id" v-model="form.name" class="input" maxlength="200" :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>

                    <Field v-if="open.description" v-slot="{ id, describedBy, invalid }" label="Description" optional :error="errors.description?.[0]">
                        <textarea :id="id" v-model="form.description" class="textarea" rows="4" :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>

                    <div v-if="open.validity" class="form-grid">
                        <Field v-slot="{ id, describedBy, invalid }" label="Valid from" optional hint="Your local time. Empty means now." :error="errors.valid_from?.[0]">
                            <input :id="id" v-model="form.validFrom" class="input" type="datetime-local" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <Field v-slot="{ id, describedBy, invalid }" label="Valid until" optional hint="Empty means no end. After it the Indicator reads as expired." :error="errors.valid_until?.[0]">
                            <input :id="id" v-model="form.validUntil" class="input" type="datetime-local" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                    </div>

                    <div v-if="open.classify" class="stack">
                        <fieldset class="plain">
                            <legend class="label">Indicator types</legend>
                            <div class="checks">
                                <label v-for="(label, value) in typeLabel" :key="value" class="check"><input v-model="form.types" type="checkbox" :value="value" /> {{ label }}</label>
                            </div>
                            <span v-if="errors.indicator_types" class="error-text" role="alert">{{ errors.indicator_types[0] }}</span>
                        </fieldset>
                        <fieldset class="plain">
                            <legend class="label">Kill chain (ATT&amp;CK tactics)</legend>
                            <div class="checks">
                                <label v-for="(label, value) in tacticLabel" :key="value" class="check"><input v-model="form.phases" type="checkbox" :value="value" /> {{ label }}</label>
                            </div>
                            <span v-if="errors.kill_chain_phases" class="error-text" role="alert">{{ errors.kill_chain_phases[0] }}</span>
                        </fieldset>
                    </div>

                    <Field v-if="open.indicates" v-slot="{ id, describedBy }" label="Indicates" optional hint="What the rule detects." :error="errors.links?.[0]">
                        <IndicatorLinkPicker v-model="links" :incident="code" :id="id" :relations="['indicates']" label="Indicates" :errors="problems" :described-by="describedBy" placeholder="Search Threat Actors, Attack Patterns, Intrusion Sets, Malware, Tools" />
                    </Field>

                    <div v-if="open.more" class="form-grid">
                        <Field v-slot="{ id, describedBy, invalid }" label="Confidence" optional hint="0 to 100. Empty means none." :error="errors.confidence?.[0]">
                            <input :id="id" v-model="form.confidence" class="input" type="number" min="0" max="100" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <div class="field">
                            <span class="label">Markings</span>
                            <div class="row row--wrap">
                                <MarkingGroup
                                    :tlp="existing?.tlp ?? incident.default_tlp"
                                    :pap="existing?.pap ?? incident.default_pap"
                                    :inherited-from="existing === null || (existing.tlp_inherited && existing.pap_inherited) ? code : undefined"
                                />
                            </div>
                            <span class="hint">Inherited from {{ code }} unless overridden. Change them from the Indicator's page after saving; only a Lead can loosen them.</span>
                        </div>
                    </div>

                    <div v-if="citing" class="stack">
                        <Alert v-if="evidenceFailure" tone="bad" role="alert"><p>{{ evidenceFailure }}</p></Alert>
                        <p class="small muted">An Indicator needs Support from Evidence before it is accepted or exported.</p>
                        <CitationFields v-model="citations" :evidence="evidence" :errors="errors" />
                    </div>
                </div>
            </Panel>

            <div class="row row--wrap justify-between">
                <span class="small muted">{{ page.agent ? 'You are an Agent: this will be Proposed until a person accepts it.' : 'Review State on save: Accepted.' }}</span>
                <span class="row"><Link class="btn" :href="back">Cancel</Link><Btn type="submit" variant="primary" :disabled="busy">{{ existing ? 'Save changes' : 'Record Indicator' }}</Btn></span>
            </div>
        </form>
    </div>
</template>

<style scoped>
.form-narrow { max-width: 760px; }
.pattern { margin: 0; padding: 8px 12px; overflow-x: auto; white-space: pre-wrap; overflow-wrap: anywhere; background: var(--panel-2); border: 1px solid var(--line); border-radius: var(--r-sm); font-family: var(--mono, monospace); font-size: var(--t-sm); }
.checks { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 4px 12px; }
.mono { font-family: var(--mono, monospace); }
</style>
