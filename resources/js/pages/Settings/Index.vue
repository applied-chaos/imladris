<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
import { type Pap, papOptions, type Tlp, tlpOptions } from '@/components/markings/markings';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Choice from '@/components/ui/Choice.vue';
import Field from '@/components/ui/Field.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import type { ConflictField, Values } from '@/lib/conflict';
import { errorMessage, formatBytes } from '@/lib/format';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ settings: App.Data.SettingsData; inline_threshold_bytes: number }>();

const tlp = ref<Tlp>(props.settings.default_tlp);
const pap = ref<Pap>(props.settings.default_pap);
const conflict = ref<App.Data.SettingsData | null>(null);
const version = ref(props.settings.version);
const based = ref<App.Data.SettingsData>(props.settings);
type SettingKey = 'default_tlp' | 'default_pap';
const conflictFields: ConflictField<SettingKey>[] = [
    { key: 'default_tlp', label: 'Default TLP', kind: 'scalar' },
    { key: 'default_pap', label: 'Default PAP', kind: 'scalar' },
];
const values = (row: Pick<App.Data.SettingsData, SettingKey>): Values<SettingKey> => ({ default_tlp: row.default_tlp, default_pap: row.default_pap });
const mine = (): Values<SettingKey> => ({ default_tlp: tlp.value, default_pap: pap.value });

// A reload after a save brings the new version; without this the second save would send the old one and 409.
watch(
    () => props.settings,
    (next) => {
        version.value = next.version;
        based.value = next;
        tlp.value = next.default_tlp;
        pap.value = next.default_pap;
    },
);
const failure = ref('');

async function save(): Promise<void> {
    conflict.value = null;
    failure.value = '';
    try {
        await api.patch('/api/settings', { version: version.value, default_tlp: tlp.value, default_pap: pap.value });
        toast('Settings saved.');
        router.reload();
    } catch (error) {
        if (isStale<App.Data.SettingsData>(error)) {
            conflict.value = error.body.current;
        } else {
            failure.value = error instanceof ApiError ? error.message : `The settings were not saved: ${errorMessage(error)}`;
        }
    }
}

function reapply(next: Values<SettingKey>): void {
    if (conflict.value !== null) {
        settle(next, conflict.value);
    }
}

function keepCurrent(): void {
    if (conflict.value !== null) {
        settle(values(conflict.value), conflict.value);
    }
}

function settle(next: Values<SettingKey>, to: App.Data.SettingsData): void {
    tlp.value = tlpOptions.find((o) => o.value === next.default_tlp)?.value ?? to.default_tlp;
    pap.value = papOptions.find((o) => o.value === next.default_pap)?.value ?? to.default_pap;
    version.value = to.version;
    based.value = to;
    conflict.value = null;
}
</script>

<template>
    <PageHeader title="System settings">
        <template #meta><span>Version <span class="mono">{{ settings.version }}</span></span></template>
    </PageHeader>
    <div class="settings">
        <nav class="subnav" aria-label="Settings sections">
            <a href="#markings" aria-current="page"><Icon name="tag" />Markings</a>
            <a href="#evidence-uploads"><Icon name="upload" />Evidence uploads</a>
            <a href="/settings/allowlist"><Icon name="key" />Sign-in allowlist</a>
            <a href="/settings/categories"><Icon name="tag" />Categories</a>
            <a href="/settings/tags"><Icon name="tag" />Tags</a>
            <a href="/admin/retention"><Icon name="archive" />Retention and Purge</a>
        </nav>
        <div class="stack">
            <ConflictDialog
                v-if="conflict"
                open
                noun="Settings"
                :fields="conflictFields"
                :base="values(based)"
                :mine="mine()"
                :current="values(conflict)"
                :base-version="version"
                :current-version="conflict.version"
                @reapply="reapply"
                @keep="keepCurrent"
                @close="conflict = null"
            />
            <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
            <form id="mk-form" class="panel" @submit.prevent="save">
                <div id="markings" class="panel-head"><h2>Markings</h2></div>
                <div class="panel-body stack">
                    <fieldset class="plain">
                        <legend class="label">Default TLP for new Incidents</legend>
                        <div class="grid-5">
                            <Choice v-for="item in tlpOptions" :key="item.value" v-model="tlp" name="default_tlp" :value="item.value">
                                <template #title><MarkingBadge kind="TLP" :value="item.value" /></template>{{ item.hint }}
                            </Choice>
                        </div>
                    </fieldset>
                    <fieldset class="plain">
                        <legend class="label">Default PAP for new Incidents</legend>
                        <div class="grid-5">
                            <Choice v-for="item in papOptions" :key="item.value" v-model="pap" name="default_pap" :value="item.value">
                                <template #title><MarkingBadge kind="PAP" :value="item.value" /></template>{{ item.hint }}
                            </Choice>
                        </div>
                    </fieldset>
                    <Alert><p class="prose">New Incidents start at <MarkingGroup :tlp="settings.default_tlp" :pap="settings.default_pap" />. A Lead can set a different default on any Incident, and a human Lead can loosen or tighten the marking of a single record. Records without an override inherit the Incident default. Existing Incidents are not changed.</p></Alert>
                </div>
                <div class="panel-foot panel-foot--sticky"><Btn variant="primary" type="submit">Save settings</Btn></div>
            </form>
            <Panel id="evidence-uploads" title="Evidence uploads">
                <template #head><Badge tone="plain" icon="lock">Set by environment</Badge></template>
                <Field v-slot="{ id }" label="Inline upload threshold" hint="Files up to this size upload in one request; larger files use multipart. Set with EVIDENCE_INLINE_THRESHOLD_BYTES, not editable here.">
                    <input :id="id" class="input measure-sm" :value="formatBytes(inline_threshold_bytes)" readonly />
                </Field>
            </Panel>
            <Panel id="sign-in" title="Sign-in allowlist">
                <p class="prose">Choose who may sign in and who is an Admin. Sign-in is denied by default.</p>
                <Btn class="mt-12" href="/settings/allowlist" icon="key">Manage sign-in allowlist</Btn>
            </Panel>
            <Panel id="categories" title="Categories">
                <p class="prose">Manage the lists of Categories that Events and each Observation kind can take.</p>
                <Btn class="mt-12" href="/settings/categories" icon="tag">Manage Categories</Btn>
            </Panel>
        </div>
    </div>
</template>

<style scoped>
.subnav { display: flex; flex-direction: column; gap: 2px; }
.subnav a { display: flex; align-items: center; gap: 8px; padding: 7px 10px; border-radius: var(--r-sm); color: var(--text-2); font-size: var(--t-sm); }
.subnav a:hover { background: var(--panel-2); text-decoration: none; }
.subnav a[aria-current="page"] { background: var(--accent-soft); color: var(--accent-text); font-weight: 600; }
.settings { display: grid; grid-template-columns: 200px minmax(0, 1fr); gap: 32px; align-items: start; }
</style>
