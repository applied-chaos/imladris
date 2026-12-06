<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import Field from '@/components/ui/Field.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api, isStale } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import * as states from '@/lib/states';
import { skewText } from './query';

/** The Clock Skew of one Host: show it, replace it (needs a Citation) or clear it. The Observation page places it. */
const props = defineProps<{
    incident: string;
    host: string;
    skew: App.Data.SkewData | null;
    canWrite: boolean;
    linkedEvents?: number;
}>();
const emit = defineEmits<{ changed: [] }>();

const url = computed(() => `/api/incidents/${props.incident}/hosts/${props.host}/clock-skew`);
const open = ref(false);
const errors = ref<Record<string, string[]>>({});
const saving = ref(false);

interface SkewBody {
    offset_seconds: number;
    note: string | null;
    citations: { evidence: string; stance: 'supports'; locator?: string }[];
}
const form = reactive({ seconds: '', note: '', evidence: '', locator: '' });

function show(): void {
    errors.value = {};
    form.seconds = props.skew === null ? '' : String(props.skew.offset_seconds);
    form.note = props.skew?.note ?? '';
    form.evidence = '';
    form.locator = '';
    open.value = true;
}

async function save(): Promise<void> {
    errors.value = {};
    saving.value = true;
    const body: SkewBody = {
            offset_seconds: Number(form.seconds),
            note: form.note === '' ? null : form.note,
            citations: [{ evidence: form.evidence.trim().toUpperCase(), stance: 'supports', ...(form.locator === '' ? {} : { locator: form.locator }) }],
    };
    try {
        await api.put(url.value, body);
        toast('Clock Skew saved.');
        open.value = false;
        emit('changed');
    } catch (error) {
        if (error instanceof ApiError && (error.status === 422 || error.status === 409)) {
            errors.value = error.status === 422 ? error.errors : { offset_seconds: [error.message] };
        } else {
            toast(errorMessage(error), 'bad');
        }
    } finally {
        saving.value = false;
    }
}

async function clear(): Promise<void> {
    if (props.skew === null) {
        return;
    }
    try {
        await api.delete(`${url.value}?version=${props.skew.version}`);
        toast('Clock Skew cleared.');
    } catch (error) {
        toast(isStale<App.Data.SkewData>(error) ? 'The Clock Skew changed since you opened this page. Reloaded.' : errorMessage(error), 'bad');
    }
    emit('changed');
}
</script>

<template>
    <section :aria-labelledby="`cs-${host}`" class="mb-28">
        <div class="section-title mt-0">
            <h2 :id="`cs-${host}`">Clock Skew</h2>
            <template v-if="canWrite">
                <Btn size="sm" icon="refresh" @click="show">{{ skew ? 'Replace Clock Skew' : 'Set Clock Skew' }}</Btn>
                <Btn v-if="skew" size="sm" variant="danger-outline" icon="x" @click="clear">Clear</Btn>
            </template>
        </div>
        <Panel v-if="skew">
            <div class="row row--wrap skew-line">
                <span class="mono skew-value">{{ skew.code }} {{ skewText(skew.label) }}</span>
                <StateBadge :table="states.reviewState" :state="skew.review_state" />
                <Author :username="skew.recorded_by" />
                <span class="muted small">Corrects times this Host recorded.<template v-if="linkedEvents !== undefined"> {{ linkedEvents }} linked Events are shifted on read;</template> The recorded time stays as logged.<template v-if="skew.review_state !== 'accepted'"> Only an accepted Clock Skew shifts times.</template></span>
            </div>
            <template v-if="skew.note"><hr class="divider" /><p class="small">{{ skew.note }}</p></template>
            <hr class="divider" />
            <div class="row row--wrap"><span class="small muted">Cited by</span><span v-for="ev in skew.evidence" :key="ev" class="code">{{ ev }}</span></div>
            <hr class="divider" />
            <TagEditor :incident="incident" :url="`/api/incidents/${incident}/clock-skews/${skew.code}/tags`" :tags="skew.tags" :can-write="canWrite" />
        </Panel>
        <Alert v-else tone="info">No Clock Skew on {{ host }}. Its recorded times are used as logged.</Alert>

        <Dialog :open="open" :title="`${skew ? 'Replace' : 'Set'} Clock Skew on ${host}`" @close="open = false">
            <form @submit.prevent="save">
                <div class="dialog-body stack">
                    <Field label="Offset in seconds" hint="Seconds to add to this Host's recorded times, for example 94 or -3600." :error="errors.offset_seconds?.[0]" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="form.seconds" class="input input--num" type="number" step="1" min="-604800" max="604800" required :aria-describedby="describedBy" :aria-invalid="invalid" /></Field>
                    <Field label="Evidence code" hint="The Evidence that shows the offset, for example EV-031." :error="errors['citations.0.evidence']?.[0] ?? errors.citations?.[0]" v-slot="{ id, describedBy, invalid }"><input :id="id" v-model="form.evidence" class="input input--code" required pattern="EV-\d+" :aria-describedby="describedBy" :aria-invalid="invalid" /></Field>
                    <Field label="Locator" optional v-slot="{ id }"><input :id="id" v-model="form.locator" class="input" /></Field>
                    <Field label="Note" optional :error="errors.note?.[0]" v-slot="{ id }"><textarea :id="id" v-model="form.note" class="textarea" maxlength="1000"></textarea></Field>
                </div>
                <div class="dialog-foot"><Btn @click="open = false">Cancel</Btn><Btn variant="primary" type="submit" :disabled="saving">Save Clock Skew</Btn></div>
            </form>
        </Dialog>
    </section>
</template>

<style scoped>
.skew-line { gap: 12px 16px; }
.skew-value { font-size: var(--t-xl); font-weight: 600; }
</style>
