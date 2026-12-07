<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { asStatus, retentionEnds, statusHint, statusIcon, statusOrder, yearsLabel } from '@/components/lifecycle/status';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import SettingsHeader from '@/components/settings/SettingsHeader.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import Code from '@/components/ui/Code.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import type { ConflictField, Values } from '@/lib/conflict';
import { errorMessage, formatDate, plural } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { incidentStatus } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ status: App.Data.StatusPageData }>();

const incident = useIncident();
const closed = computed(() => incident.value.status === 'closed');
const last = computed(() => props.status.history[0]);
const since = computed(() => last.value?.at ?? incident.value.created_at);

const target = ref<App.Incidents.IncidentStatus | ''>('');
const reason = ref('');
const years = ref(props.status.default_years);
const busy = ref(false);
const failure = ref('');
const statusField: ConflictField<'status'>[] = [{ key: 'status', label: 'Status', kind: 'scalar', format: (v) => { const status = asStatus(v); return status === null ? '' : incidentStatus[status].label; } }];
const statusConflict = ref<{ mine: App.Incidents.IncidentStatus; reason: string; base: App.Incidents.IncidentStatus; baseVersion: number; current: App.Data.IncidentData } | null>(null);
const reasonError = ref<string | undefined>(undefined);

const closing = computed(() => target.value === 'closed');
const endsIfToday = computed(() => retentionEnds(new Date(), years.value));
// The server accepts any other status; going back to where the Incident was before closing is only the default offered.
const reopenTo = computed<App.Incidents.IncidentStatus>(() => {
    const before = props.status.history.find((change) => change.to === 'closed')?.from;
    return before ?? 'open';
});

async function change(status: App.Incidents.IncidentStatus, why: string): Promise<void> {
    busy.value = true;
    failure.value = '';
    reasonError.value = undefined;
    try {
        await api.post(`/api/incidents/${incident.value.code}/status`, {
            status,
            version: incident.value.version,
            ...(why === '' ? {} : { reason: why }),
            ...(status === 'closed' ? { retention_years: years.value } : {}),
        });
        toast(status === 'closed' ? `${incident.value.code} is closed.` : `${incident.value.code} is now ${incidentStatus[status].label}.`);
        target.value = '';
        reason.value = '';
        router.reload();
    } catch (error) {
        if (isStale<App.Data.IncidentData>(error)) {
            statusConflict.value = { mine: status, reason: why, base: incident.value.status, baseVersion: incident.value.version, current: error.body.current };
            router.reload();
        } else if (error instanceof ApiError) {
            reasonError.value = error.firstError('reason');
            failure.value = reasonError.value === undefined ? error.message : '';
        } else {
            failure.value = errorMessage(error);
        }
    } finally {
        busy.value = false;
    }
}

async function reapplyStatus(values: Values<'status'>): Promise<void> {
    const pending = statusConflict.value;
    statusConflict.value = null;
    const status = asStatus(values.status);
    if (pending !== null && status !== null) {
        await change(status, pending.reason);
    }
}

function submit(): void {
    if (target.value !== '') {
        void change(target.value, reason.value.trim());
    }
}

function cancel(): void {
    target.value = '';
    reason.value = '';
    failure.value = '';
}
</script>

<template>
    <ConflictDialog
        v-if="statusConflict"
        open
        noun="Incident Status"
        :code="incident.code"
        :fields="statusField"
        :base="{ status: statusConflict.base }"
        :mine="{ status: statusConflict.mine }"
        :current="{ status: statusConflict.current.status }"
        :base-version="statusConflict.baseVersion"
        :current-version="statusConflict.current.version"
        @reapply="reapplyStatus"
        @keep="statusConflict = null"
        @close="statusConflict = null"
    />
    <SettingsHeader current="status" />

    <LiveBanner />
            <Alert v-if="closed" tone="info" role="status" class="mb-20">
                <p class="prose"><b>{{ incident.code }} is closed.</b> Records are read-only; exports and the Report still work. Changes to its records are refused until a Lead reopens it.</p>
                <template v-if="status.can_change" #action>
                    <Btn size="sm" icon="undo" :disabled="busy" @click="change(reopenTo, '')">Reopen</Btn>
                </template>
            </Alert>
            <Alert v-if="failure" tone="bad" role="alert" class="mb-20"><p>{{ failure }}</p></Alert>

    <SettingsSection id="status" title="Status">
        <template #summary>
            <StateBadge :table="states.incidentStatus" :state="incident.status" />
            <span>since <Time :at="since" suffix /></span>
            <span>Each change is a status Event on the Timeline. Closing makes the Incident read-only and starts a Retention Period; reopening ends it.</span>
        </template>
                <form v-if="status.can_change" class="stack status-form" aria-label="Change Incident Status" @submit.prevent="submit">
                    <fieldset class="plain">
                        <legend class="label">New status</legend>
                        <div class="status-list">
                            <template v-for="item in statusOrder" :key="item">
                                <div v-if="item === incident.status" class="status-current">
                                    <span class="opt-title"><Icon :name="statusIcon(item)" />{{ incidentStatus[item].label }}</span>
                                    <span class="small muted">Current status</span>
                                </div>
                                <Choice v-else v-model="target" name="status" :value="item">
                                    <template #title><span class="opt-title"><Icon :name="statusIcon(item)" />{{ incidentStatus[item].label }}</span></template>
                                    {{ statusHint[item] }}
                                </Choice>
                            </template>
                        </div>
                    </fieldset>
                    <div class="form-grid">
                        <Field v-slot="{ id, describedBy, invalid }" class="full" label="Reason" optional :error="reasonError">
                            <textarea :id="id" v-model="reason" class="textarea" rows="3" :aria-describedby="describedBy" :aria-invalid="invalid" />
                        </Field>
                        <template v-if="closing">
                            <Field v-slot="{ id }" label="Retention years" hint="The default is set by an Admin in system settings.">
                                <select :id="id" v-model.number="years" class="select">
                                    <option v-for="item in status.allowed_years" :key="item" :value="item">{{ yearsLabel(item) }}{{ item === status.default_years ? ' (system default)' : '' }}</option>
                                </select>
                            </Field>
                            <div class="field">
                                <span class="label">Retention ends</span>
                                <span class="input ends">{{ endsIfToday }} if closed today</span>
                                <span class="hint">After this date an Admin may Purge the Incident.</span>
                            </div>
                        </template>
                    </div>
                    <Alert v-if="closing && status.open_actions.length > 0" tone="warn" role="status">
                        <p><b>{{ plural(status.open_actions.length, 'action') }} {{ status.open_actions.length === 1 ? 'is' : 'are' }} still open.</b> Closing does not stop or finish them; they stay as they are until a Lead reopens {{ incident.code }}.</p>
                        <ul class="open-actions">
                            <li v-for="a in status.open_actions" :key="a.code"><Code :code="a.code" :incident="incident.code" /> {{ a.name }} <StateBadge :table="states.actionStatus" :state="a.status" /><span v-if="a.overdue" class="text-bad small"> overdue</span></li>
                        </ul>
                    </Alert>
                    <div class="row">
                        <span class="small muted grow">{{ closing ? `Closing makes ${incident.code} read-only until a Lead reopens it.` : '' }}</span>
                        <Btn :disabled="busy" @click="cancel">Cancel</Btn>
                        <Btn variant="primary" type="submit" icon="check" :disabled="busy || target === ''">{{ closing ? 'Close Incident' : 'Change status' }}</Btn>
                    </div>
                </form>
                <p v-else class="small muted">Only a Lead who is a person can change the status.</p>

            <Panel v-if="closed && incident.retention" title="State when closed" class="mt-20">
                <dl class="dl">
                    <dt>Incident Status</dt><dd><StateBadge :table="states.incidentStatus" state="closed" /> <Time :at="incident.retention.closed_at" suffix /></dd>
                    <dt>Retention Period</dt><dd>{{ yearsLabel(incident.retention.years) }}, ends <span class="time">{{ formatDate(incident.retention.expires_at) }}</span> · set by <Author :username="incident.retention.set_by" /></dd>
                    <dt>Still available</dt><dd>Exports, Reports, revoking Agent tokens, changing status</dd>
                    <dt>Blocked</dt><dd>Adding or changing Observations, Evidence, Findings, Events, Imports, members</dd>
                </dl>
            </Panel>
    </SettingsSection>
</template>

<style scoped>
.status-form { max-width: 720px; }
.status-list { display: flex; flex-direction: column; border: 1px solid var(--line); border-radius: var(--r); background: var(--panel); }
.status-list :deep(.choice) { align-items: center; padding: 10px 12px; border: 0; border-radius: 0; background: transparent; }
.status-list > * + * { border-top: 1px solid var(--line); }
.status-current { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; padding: 10px 12px 10px 37px; font-size: var(--t-sm); font-weight: 600; background: var(--panel-2, var(--panel)); }
.status-list :deep(.choice.is-checked) { background: var(--accent-soft); }
.status-list :deep(.choice > div) { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; }
.opt-title { display: inline-flex; align-items: center; gap: 8px; }
legend.label { padding: 0; }
.ends { display: flex; align-items: center; }
.sub { display: block; }
.open-actions { margin: 8px 0 0; padding-left: 20px; }
.meta { display: block; margin-top: 2px; font-size: var(--t-xs); color: var(--text-3); }
.meta :deep(.time) { display: inline; margin: 0; }
</style>
