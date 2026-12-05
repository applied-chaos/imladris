<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { asStatus, retentionEnds, statusHint, statusIcon, statusOrder, yearsLabel } from '@/components/lifecycle/status';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import Code from '@/components/ui/Code.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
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
    <div class="split">
        <div>
        <PageHeader :code="incident.code" title="Incident Status">
            <template #meta>
                <StateBadge :table="states.incidentStatus" :state="incident.status" />
                <span>since <Time :at="since" suffix /></span>
                <MarkingGroup :tlp="incident.default_tlp" :pap="incident.default_pap" />
            </template>
        </PageHeader>

    <LiveBanner />
            <Alert v-if="closed" tone="info" role="status" class="mb-20">
                <p><b>{{ incident.code }} is closed.</b> Records are read-only; exports and the Report still work. Changes to its records are refused until a Lead reopens it.</p>
                <template v-if="status.can_change" #action>
                    <Btn size="sm" icon="undo" :disabled="busy" @click="change(reopenTo, '')">Reopen</Btn>
                </template>
            </Alert>
            <Alert v-if="failure" tone="bad" role="alert" class="mb-20"><p>{{ failure }}</p></Alert>

            <Panel v-if="status.can_change" title="Change Incident Status" class="mb-20">
                <template #head><Badge tone="plain" icon="key">Lead only</Badge></template>
                <form class="stack" aria-label="Change Incident Status" @submit.prevent="submit">
                    <fieldset class="plain">
                        <legend class="label">New status</legend>
                        <div class="choices">
                            <Choice v-for="item in statusOrder" :key="item" v-model="target" name="status" :value="item" :disabled="item === incident.status">
                                <template #title><span class="opt-title"><Icon :name="statusIcon(item)" />{{ incidentStatus[item].label }}</span></template>
                                {{ item === incident.status ? 'Current status. Choose another to change it.' : statusHint[item] }}
                            </Choice>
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
            </Panel>
            <Alert v-else tone="info" class="mb-20"><p>Only a Lead who is a person can change the Incident Status.</p></Alert>

            <Panel title="Status history" class="mb-20">
                <template #head><span class="small muted">From status Events on the Timeline</span></template>
                <ul class="feed">
                    <li v-for="change in status.history" :key="change.code">
                        <span class="feed-icon"><Icon :name="change.to === null ? 'status' : statusIcon(change.to)" /></span>
                        <div class="feed-body">
                            <Code :code="change.code" :incident="incident.code" />{{ ' ' }}
                            <template v-if="change.from !== null && change.to !== null">
                                <StateBadge :table="states.incidentStatus" :state="change.from" /> <Icon name="arrow-right" size="sm" /> <StateBadge :table="states.incidentStatus" :state="change.to" />
                            </template>
                            <span v-if="change.reason !== ''" class="sub muted small">{{ change.reason }}</span>
                            <span class="meta"><Time :at="change.at" suffix /> <span aria-hidden="true">·</span> <Author :username="change.by" /></span>
                        </div>
                    </li>
                    <li>
                        <span class="feed-icon"><Icon :name="statusIcon('open')" /></span>
                        <div class="feed-body">
                            Incident opened as <StateBadge :table="states.incidentStatus" state="open" />
                            <span class="meta"><Time :at="incident.created_at" suffix /></span>
                        </div>
                    </li>
                </ul>
            </Panel>

            <Panel v-if="closed && incident.retention" title="State when closed">
                <dl class="dl">
                    <dt>Incident Status</dt><dd><StateBadge :table="states.incidentStatus" state="closed" /> <Time :at="incident.retention.closed_at" suffix /></dd>
                    <dt>Retention Period</dt><dd>{{ yearsLabel(incident.retention.years) }}, ends <span class="time">{{ formatDate(incident.retention.expires_at) }}</span> · set by <Author :username="incident.retention.set_by" /></dd>
                    <dt>Still available</dt><dd>Exports, Reports, revoking Agent tokens, changing status</dd>
                    <dt>Blocked</dt><dd>Adding or changing Observations, Evidence, Findings, Events, Imports, members</dd>
                </dl>
            </Panel>
        </div>
        <aside class="aside" aria-label="Status rules">
            <Panel title="Rules">
                <div class="prose small">
                    <p>A Lead can move the Incident to any other status, including back from Closed.</p>
                    <p>Each change writes a status Event on the Timeline. Status Events sit outside Support: they cannot be edited, cited or reviewed.</p>
                    <p>Closing starts a Retention Period. Reopening ends it.</p>
                </div>
            </Panel>
        </aside>
    </div>
</template>

<style scoped>
.split { display: grid; grid-template-columns: minmax(0, 1fr) var(--aside-w); gap: 24px; align-items: start; }
.choices { display: grid; grid-template-columns: 1fr; gap: 8px; }
.opt-title { display: inline-flex; align-items: center; gap: 8px; }
legend.label { padding: 0; }
.ends { display: flex; align-items: center; }
.sub { display: block; }
.open-actions { margin: 8px 0 0; padding-left: 20px; }
.meta { display: block; margin-top: 2px; font-size: var(--t-xs); color: var(--text-3); }
.meta :deep(.time) { display: inline; margin: 0; }
.aside { position: sticky; top: 76px; }
@media (max-width: 1100px) { .split { grid-template-columns: 1fr; } .aside { position: static; } }
</style>
