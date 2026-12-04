<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import { toast } from '@/components/ui/toast';
import { api, isStale } from '@/lib/api';
import type { ConflictField } from '@/lib/conflict';
import { errorMessage } from '@/lib/format';
import MarkingPicker from './MarkingPicker.vue';
import { asPap, asTlp, loosens, type Pap, type Tlp } from './markings';
import RecordMarkings from './RecordMarkings.vue';

const props = defineProps<{
    open: boolean;
    incident: string;
    /** The record's markings as last read; `version` is the concurrency token. */
    record: App.Data.MarkingsData;
    label?: string | undefined;
    mayLoosen: boolean;
}>();
const emit = defineEmits<{ close: []; saved: [markings: App.Data.MarkingsData]; stale: [current: App.Data.MarkingsData] }>();

const tlp = ref<Tlp>(props.record.tlp);
const pap = ref<Pap>(props.record.pap);
const base = ref<App.Data.MarkingsData>(props.record);
const confirmed = ref(false);
const failure = ref('');
const conflict = ref<App.Data.MarkingsData | null>(null);
const saving = ref(false);

interface MarkingsBody {
    version: number;
    tlp?: Tlp;
    pap?: Pap;
}
type MarkingKey = 'tlp' | 'pap';
const conflictFields: ConflictField<MarkingKey>[] = [
    { key: 'tlp', label: 'TLP' },
    { key: 'pap', label: 'PAP' },
];
const values = (m: Pick<App.Data.MarkingsData, MarkingKey>) => ({ tlp: m.tlp, pap: m.pap });

function reapplyMine(next: Record<MarkingKey, unknown>, version: number): void {
    const current = conflict.value;
    if (current === null) {
        return;
    }
    reset({ ...current, version });
    tlp.value = asTlp(next.tlp, current.tlp);
    pap.value = asPap(next.pap, current.pap);
    conflict.value = null;
}

function reset(markings: App.Data.MarkingsData): void {
    base.value = markings;
    tlp.value = markings.tlp;
    pap.value = markings.pap;
    confirmed.value = false;
    failure.value = '';
}

watch(
    () => [props.open, props.record] as const,
    ([open]) => {
        if (open) {
            conflict.value = null;
            reset(props.record);
        }
    },
    { immediate: true },
);

const tlpChanged = computed(() => tlp.value !== base.value.tlp);
const papChanged = computed(() => pap.value !== base.value.pap);
const changes = computed(() => {
    const out: string[] = [];
    if (tlpChanged.value && loosens('TLP', base.value.tlp, tlp.value)) {
        out.push(`TLP from ${base.value.tlp} to ${tlp.value}`);
    }
    if (papChanged.value && loosens('PAP', base.value.pap, pap.value)) {
        out.push(`PAP from ${base.value.pap} to ${pap.value}`);
    }
    return out;
});
const loosening = computed(() => changes.value.length > 0);
const canSave = computed(() => (tlpChanged.value || papChanged.value) && (!loosening.value || confirmed.value) && !saving.value);
const saveLabel = computed(() => {
    if (!loosening.value) {
        return 'Save markings';
    }
    return `Loosen to ${[tlpChanged.value && loosens('TLP', base.value.tlp, tlp.value) ? `TLP:${tlp.value}` : null, papChanged.value && loosens('PAP', base.value.pap, pap.value) ? `PAP:${pap.value}` : null].filter(Boolean).join(' and ')}`;
});

async function save(): Promise<void> {
    saving.value = true;
    failure.value = '';
    try {
        const body: MarkingsBody = { version: base.value.version };
        if (tlpChanged.value) {
            body.tlp = tlp.value;
        }
        if (papChanged.value) {
            body.pap = pap.value;
        }
        const saved = await api.put<App.Data.MarkingsData>(`/api/incidents/${props.incident}/records/${props.record.code}/markings`, body);
        toast(`Markings of ${props.record.code} saved.`);
        emit('saved', saved);
        emit('close');
    } catch (error) {
        if (isStale<App.Data.MarkingsData>(error)) {
            conflict.value = error.body.current;
            emit('stale', error.body.current);
        } else {
            failure.value = errorMessage(error);
        }
    } finally {
        saving.value = false;
    }
}

function useCurrent(): void {
    if (conflict.value !== null) {
        reset(conflict.value);
        conflict.value = null;
    }
}
</script>

<template>
    <Dialog :open="open" :title="`Change markings of ${record.code}`" wide @close="emit('close')">
        <div class="dialog-body">
            <p class="small">
                Current: <RecordMarkings :tlp="base.tlp" :pap="base.pap" :tlp-inherited="base.tlp_inherited" :pap-inherited="base.pap_inherited" :incident="incident" />
                <span v-if="label" class="label-text">{{ label }}.</span>
                <template v-if="!mayLoosen"> You can make a marking stricter. Loosening one needs a Lead.</template>
            </p>
            <div class="form-grid">
                <MarkingPicker v-model="tlp" kind="TLP" :current="base.tlp" :may-loosen="mayLoosen" />
                <MarkingPicker v-model="pap" kind="PAP" :current="base.pap" :may-loosen="mayLoosen" />
            </div>
            <Alert v-if="loosening" tone="warn">
                <p><b>This loosens a marking.</b> The change is written to the audit log under your name and may let {{ record.code }} into Reports, Timeline exports and STIX exports whose Export Ceiling is as loose as the new marking.</p>
            </Alert>
            <label v-if="loosening" class="row confirm">
                <input v-model="confirmed" type="checkbox" />
                <span class="small">I confirm that loosening {{ changes.join(' and ') }} on {{ record.code }} is authorised.</span>
            </label>
            <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
        </div>
        <div class="dialog-foot">
            <Btn @click="emit('close')">Cancel</Btn>
            <Btn v-if="loosening" icon="unlock" :disabled="!canSave" @click="save">{{ saveLabel }}</Btn>
            <Btn v-else variant="primary" :disabled="!canSave" @click="save">{{ saveLabel }}</Btn>
        </div>
    </Dialog>
    <ConflictDialog
        v-if="conflict"
        open
        noun="markings"
        :code="record.code"
        :fields="conflictFields"
        :base="values(base)"
        :mine="{ tlp, pap }"
        :current="values(conflict)"
        :base-version="base.version"
        :current-version="conflict.version"
        @reapply="reapplyMine"
        @keep="useCurrent"
        @close="conflict = null"
    />
</template>

<style scoped>
.label-text {
    margin: 0 4px;
}
.confirm {
    align-items: flex-start;
}
.confirm input {
    margin-top: 2px;
}
</style>
