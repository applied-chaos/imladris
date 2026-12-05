<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ActionTargetPicker from '@/components/actions/ActionTargetPicker.vue';
import { addTarget, disclosed, doneAtToUtc, fromTargetData, statusHint, statusOrder, type TargetDraft, targetErrors } from '@/components/actions/actions';
import CitationFields from '@/components/observations/CitationFields.vue';
import { type CitationDraft, emptyCitation, loadCitableEvidence } from '@/components/observations/citations';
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
import { ApiError, api, isStale } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import { actionStatus } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.ActionFormPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const existing = computed(() => props.page.detail?.action ?? null);
const list = computed(() => `/incidents/${code.value}/actions`);
const back = computed(() => (existing.value === null ? list.value : `${list.value}/${existing.value.code}`));

/** `YYYY-MM-DDTHH:mm` in the browser's zone, which is what datetime-local takes. */
function localTime(iso: string | null): string {
    if (iso === null) {
        return '';
    }
    const at = new Date(iso);
    const pad = (n: number): string => String(n).padStart(2, '0');
    return `${at.getFullYear()}-${pad(at.getMonth() + 1)}-${pad(at.getDate())}T${pad(at.getHours())}:${pad(at.getMinutes())}`;
}

const initial = {
    name: existing.value?.name ?? '',
    status: existing.value?.status ?? ('planned' as App.Actions.ActionStatus),
    owner: existing.value?.owner ?? '',
    due: existing.value?.due ?? '',
    doneAt: localTime(existing.value?.done_at ?? null),
    description: existing.value?.description ?? '',
    confidence: existing.value?.confidence?.toString() ?? '',
};
const form = reactive({ ...initial });
const targets = ref<TargetDraft[]>(
    existing.value !== null ? existing.value.targets.map(fromTargetData) : props.page.prefill !== null ? addTarget([], fromTargetData(props.page.prefill)) : [],
);
const citations = ref<CitationDraft[]>([]);
const evidence = ref<App.Data.EvidenceChoiceData[]>([]);
const evidenceFailure = ref('');
const errors = ref<Record<string, string[]>>({});
const busy = ref(false);
const stale = ref(false);

const open = reactive(disclosed(form, {}));
const citing = ref(false);
const targetProblems = computed(() => targetErrors(errors.value));

async function startCiting(): Promise<void> {
    citing.value = true;
    try {
        evidence.value = await loadCitableEvidence(code.value);
    } catch (error) {
        evidenceFailure.value = `The Evidence list did not load: ${errorMessage(error)}`;
    }
    citations.value = [emptyCitation(evidence.value[0]?.code)];
}

function body(): Record<string, unknown> {
    const confidence = form.confidence.trim() === '' ? null : Number(form.confidence);
    const fields: Record<string, unknown> = {
        name: form.name.trim(),
        status: form.status,
        description: form.description,
        owner: form.owner === '' ? null : form.owner,
        due: form.due === '' ? null : form.due,
        confidence,
        targets: targets.value.map((t) => ({ relation: t.relation, code: t.code })),
    };
    const doneAt = doneAtToUtc(form.doneAt);
    if (form.status === 'done' && doneAt !== null && (existing.value === null || form.doneAt !== initial.doneAt || initial.status !== 'done')) {
        fields.done_at = doneAt;
    }
    return fields;
}

async function save(): Promise<void> {
    errors.value = {};
    stale.value = false;
    if (form.name.trim() === '') {
        errors.value = { name: ['The name field is required.'] };
        return;
    }
    busy.value = true;
    const base = `/api/incidents/${code.value}/actions`;
    try {
        const saved =
            existing.value === null
                ? await api.post<App.Data.CourseOfActionDetailData>(base, {
                      ...body(),
                      citations: citations.value.filter((c) => c.evidence !== '').map((c) => ({ evidence: c.evidence, stance: c.stance, locator: c.locator, excerpt: c.excerpt })),
                  })
                : await api.patch<App.Data.CourseOfActionDetailData>(`${base}/${existing.value.code}`, { ...body(), version: existing.value.version });
        toast(existing.value === null ? `${saved.action.code} was recorded.` : `${saved.action.code} was saved.`);
        router.visit(`${list.value}/${saved.action.code}`);
    } catch (error) {
        if (isStale<App.Data.CourseOfActionData>(error)) {
            stale.value = true;
        } else if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
            const wanted = disclosed(form, error.errors);
            open.owner ||= wanted.owner;
            open.description ||= wanted.description;
            open.more ||= wanted.more;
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
            :crumbs="[{ label: 'Actions', href: list }, ...(existing ? [{ label: existing.code, href: back }] : []), { label: existing ? 'Edit' : 'New' }]"
            :title="existing ? `Edit ${existing.code}` : 'New Course of Action'"
        >
            <template #meta><span>What responders did or plan to do. Most arrive by Import or Agent; this form is for the occasional one.</span></template>
        </PageHeader>

        <Alert v-if="stale" tone="warn" role="alert" class="mb-16">
            <p><b>{{ existing?.code }} changed since you opened it.</b> Reload to see the current version, then make your edit again.</p>
            <template #action><Btn size="sm" icon="refresh" @click="router.reload()">Reload</Btn></template>
        </Alert>

        <form class="stack stack--lg form-narrow" :aria-label="existing ? `Edit ${existing.code}` : 'New Course of Action'" novalidate @submit.prevent="save">
            <Panel>
                <div class="stack">
                    <Field v-slot="{ id, describedBy, invalid }" label="Name" hint="What is being done, in a few words. At most 200 characters." :error="errors.name?.[0]">
                        <input :id="id" v-model="form.name" class="input" maxlength="200" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>

                    <fieldset class="plain">
                        <legend class="label">Status</legend>
                        <div class="choices">
                            <Choice v-for="s in statusOrder" :key="s" v-model="form.status" name="status" :value="s">
                                <template #title><span class="row"><Icon :name="actionStatus[s].icon" />{{ actionStatus[s].label }}</span></template>
                                {{ statusHint[s] }}
                            </Choice>
                        </div>
                        <span v-if="errors.status" class="error-text" role="alert">{{ errors.status[0] }}</span>
                    </fieldset>

                    <Field v-slot="{ id, describedBy }" label="Targets" hint="Pick from the Incident's Observations and Reference Data. Optional, and you can add them later." :error="errors.targets?.[0]">
                        <ActionTargetPicker v-model="targets" :incident="code" :id="id" :errors="targetProblems" :described-by="describedBy" />
                    </Field>
                </div>
            </Panel>

            <Panel title="More">
                <div class="stack">
                    <div class="disclosures row row--wrap">
                        <Btn v-if="!open.owner" size="sm" icon="plus" :aria-expanded="false" @click="open.owner = true">Owner and dates</Btn>
                        <Btn v-if="!open.description" size="sm" icon="plus" :aria-expanded="false" @click="open.description = true">Description</Btn>
                        <Btn v-if="!open.more" size="sm" icon="plus" :aria-expanded="false" @click="open.more = true">Confidence and markings</Btn>
                        <Btn v-if="!existing && !citing" size="sm" icon="plus" :aria-expanded="false" @click="startCiting">Cite Evidence</Btn>
                    </div>
                    <p v-if="!open.owner && !open.description && !open.more && !citing" class="small muted">Optional details stay closed until you need them.</p>

                    <div v-if="open.owner" class="form-grid">
                        <Field v-slot="{ id, describedBy, invalid }" label="Owner" optional hint="A person who is a member of this Incident." :error="errors.owner?.[0]">
                            <select :id="id" v-model="form.owner" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                                <option value="">No owner</option>
                                <option v-for="name in page.owners" :key="name" :value="name">{{ name }}</option>
                            </select>
                        </Field>
                        <Field v-slot="{ id, describedBy, invalid }" label="Due" optional :error="errors.due?.[0]">
                            <input :id="id" v-model="form.due" class="input" type="date" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <Field v-if="form.status === 'done'" v-slot="{ id, describedBy, invalid }" label="Done at" optional hint="Your local time. Empty means now." :error="errors.done_at?.[0]">
                            <input :id="id" v-model="form.doneAt" class="input" type="datetime-local" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                    </div>

                    <Field v-if="open.description" v-slot="{ id, describedBy, invalid }" label="Description" optional :error="errors.description?.[0]">
                        <textarea :id="id" v-model="form.description" class="textarea" rows="4" :aria-describedby="describedBy" :aria-invalid="invalid" />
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
                            <span class="hint">Inherited from {{ code }} unless overridden. Change them from the action's page after saving; only a Lead can loosen them.</span>
                        </div>
                    </div>

                    <div v-if="citing" class="stack">
                        <Alert v-if="evidenceFailure" tone="bad" role="alert"><p>{{ evidenceFailure }}</p></Alert>
                        <p class="small muted">A Done action rests on Evidence of the act (ticket, command output, screenshot). Planned and in-progress ones need none.</p>
                        <CitationFields v-model="citations" :evidence="evidence" :errors="errors" />
                    </div>
                </div>
            </Panel>

            <div class="row row--wrap justify-between">
                <span class="small muted">{{ page.agent ? 'You are an Agent: this will be Proposed until a person accepts it.' : 'Review State on save: Accepted.' }}</span>
                <span class="row"><Link class="btn" :href="back">Cancel</Link><Btn type="submit" variant="primary" :disabled="busy">{{ existing ? 'Save changes' : 'Record action' }}</Btn></span>
            </div>
        </form>
    </div>
</template>

<style scoped>
.form-narrow { max-width: 760px; }
.choices { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
@media (max-width: 560px) { .choices { grid-template-columns: 1fr; } }
</style>
