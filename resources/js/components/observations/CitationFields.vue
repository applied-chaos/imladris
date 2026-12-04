<script setup lang="ts">
import Btn from '@/components/ui/Btn.vue';
import Field from '@/components/ui/Field.vue';

/** One Citation to send with a new claim; `supportsOnly` fixes the stance (a duplicate-of is always supported). */
export interface CitationDraft {
    evidence: string;
    stance: 'supports' | 'refutes';
    locator: string;
    excerpt: string;
}

export function emptyCitation(evidence = ''): CitationDraft {
    return { evidence, stance: 'supports', locator: '', excerpt: '' };
}

const drafts = defineModel<CitationDraft[]>({ required: true });
const props = defineProps<{
    evidence: App.Data.EvidenceChoiceData[];
    errors?: Record<string, string[]> | undefined;
    supportsOnly?: boolean;
    prefix?: string;
    min?: number;
    startAt?: number;
}>();

const key = (index: number, field: string): string => `${props.prefix ?? 'citations'}.${index}.${field}`;
const error = (index: number, field: string): string | undefined => props.errors?.[key(index, field)]?.[0];
const number = (index: number): number => index + (props.startAt ?? 1);

function add(): void {
    drafts.value = [...drafts.value, emptyCitation(props.evidence[0]?.code)];
}

function remove(index: number): void {
    drafts.value = drafts.value.filter((_, at) => at !== index);
}
</script>

<template>
    <div class="stack">
        <div v-for="(draft, index) in drafts" :key="index" class="panel" style="background: var(--panel-2)">
            <div class="panel-body stack--sm stack">
                <div class="row">
                    <b class="small grow">Citation {{ number(index) }}</b>
                    <Btn v-if="drafts.length > (min ?? 0)" size="sm" variant="ghost" icon="x" icon-only :aria-label="`Remove Citation ${number(index)}`" @click="remove(index)" />
                </div>
                <div class="form-grid">
                    <Field v-slot="{ id, describedBy, invalid }" label="Evidence" hint="Only registered Evidence in this Incident can be cited." :error="error(index, 'evidence')">
                        <select :id="id" v-model="draft.evidence" class="select" :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" :aria-invalid="invalid">
                            <option v-for="item in evidence" :key="item.code" :value="item.code">{{ item.code }} {{ item.title }}</option>
                        </select>
                    </Field>
                    <div class="field">
                        <span :id="`stance-${prefix}-${index}`" class="label">Stance</span>
                        <span v-if="supportsOnly" class="badge badge--ok badge--square" style="align-self: flex-start">Supports</span>
                        <div v-else class="row" role="radiogroup" :aria-labelledby="`stance-${prefix}-${index}`">
                            <label v-for="stance in ['supports', 'refutes'] as const" :key="stance" class="choice" :class="{ 'is-checked': draft.stance === stance }" style="padding: 7px 12px">
                                <input v-model="draft.stance" type="radio" :name="`stance-${prefix}-${index}`" :value="stance" />
                                <b>{{ stance === 'supports' ? 'Supports' : 'Refutes' }}</b>
                            </label>
                        </div>
                    </div>
                    <Field v-slot="{ id, describedBy, invalid }" label="Locator" hint="Record id, line range or offset." :error="error(index, 'locator')">
                        <input :id="id" v-model="draft.locator" class="input" :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>
                    <Field v-slot="{ id }" label="Excerpt" optional>
                        <input :id="id" v-model="draft.excerpt" class="input" />
                    </Field>
                </div>
            </div>
        </div>
        <div><Btn size="sm" icon="plus" @click="add">Add Citation</Btn></div>
    </div>
</template>
