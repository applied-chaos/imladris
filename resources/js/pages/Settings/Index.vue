<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConflictDialog from '@/components/live/ConflictDialog.vue';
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

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ settings: App.Data.SettingsData; inline_threshold_bytes: number }>();

const tlps = [
    { value: 'RED', hint: 'Named recipients only.' },
    { value: 'AMBER', hint: 'Organisation and clients.' },
    { value: 'AMBER+STRICT', hint: 'Organisation only.' },
    { value: 'GREEN', hint: 'Community.' },
];
const paps = [
    { value: 'RED', hint: 'No active use.' },
    { value: 'AMBER', hint: 'Passive lookups only.' },
    { value: 'GREEN', hint: 'Active use allowed.' },
    { value: 'CLEAR', hint: 'No restriction.' },
];

const tlp = ref<string>(props.settings.default_tlp);
const pap = ref<string>(props.settings.default_pap);
const conflict = ref<App.Data.SettingsData | null>(null);
const version = ref(props.settings.version);
const based = ref<App.Data.SettingsData>(props.settings);
const conflictFields: ConflictField<'default_tlp' | 'default_pap'>[] = [
    { key: 'default_tlp', label: 'Default TLP', kind: 'scalar' },
    { key: 'default_pap', label: 'Default PAP', kind: 'scalar' },
];
const values = (row: { default_tlp: string; default_pap: string }): Values<'default_tlp' | 'default_pap'> => ({ default_tlp: row.default_tlp, default_pap: row.default_pap });
const failure = ref('');

function megabytes(bytes: number): string {
    return bytes >= 1024 ** 3 ? `${bytes / 1024 ** 3} GB` : `${Math.round(bytes / 1024 ** 2)} MB`;
}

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
            failure.value = error instanceof ApiError ? error.message : 'The settings were not saved.';
        }
    }
}

function settle(next: Values<'default_tlp' | 'default_pap'>, to: App.Data.SettingsData): void {
    tlp.value = String(next.default_tlp);
    pap.value = String(next.default_pap);
    version.value = to.version;
    based.value = to;
    conflict.value = null;
}
</script>

<template>
    <PageHeader title="System settings">
        <template #meta><span>Version <span class="mono">{{ settings.version }}</span></span></template>
        <template #actions><Btn variant="primary" type="submit" form="mk-form">Save settings</Btn></template>
    </PageHeader>
    <div class="settings">
        <nav class="subnav" aria-label="Settings sections">
            <a href="#markings" aria-current="page"><Icon name="tag" />Markings</a>
            <a href="#evidence-uploads"><Icon name="upload" />Evidence uploads</a>
            <a href="/admin/retention"><Icon name="archive" />Retention and Purge</a>
        </nav>
        <div class="stack">
            <ConflictDialog
                v-if="conflict"
                open
                noun="Settings"
                :fields="conflictFields"
                :base="values(based)"
                :mine="values({ default_tlp: tlp, default_pap: pap })"
                :current="values(conflict)"
                :base-version="version"
                :current-version="conflict.version"
                @reapply="(next) => settle(next, conflict as App.Data.SettingsData)"
                @keep="settle(values(conflict as App.Data.SettingsData), conflict as App.Data.SettingsData)"
                @close="conflict = null"
            />
            <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
            <form id="mk-form" class="panel" @submit.prevent="save">
                <div id="markings" class="panel-head"><h2>Markings</h2><span class="small muted">FIRST TLP 2.0</span></div>
                <div class="panel-body stack">
                    <fieldset style="border: 0; padding: 0; margin: 0">
                        <legend class="label">Default TLP for new Incidents</legend>
                        <div class="grid-3" style="grid-template-columns: repeat(4, 1fr)">
                            <Choice v-for="item in tlps" :key="item.value" v-model="tlp" name="default_tlp" :value="item.value">
                                <template #title><MarkingBadge kind="TLP" :value="item.value" /></template>{{ item.hint }}
                            </Choice>
                        </div>
                    </fieldset>
                    <fieldset style="border: 0; padding: 0; margin: 0">
                        <legend class="label">Default PAP for new Incidents</legend>
                        <div class="grid-3" style="grid-template-columns: repeat(4, 1fr)">
                            <Choice v-for="item in paps" :key="item.value" v-model="pap" name="default_pap" :value="item.value">
                                <template #title><MarkingBadge kind="PAP" :value="item.value" /></template>{{ item.hint }}
                            </Choice>
                        </div>
                    </fieldset>
                    <Alert><p>New Incidents start at <MarkingGroup :tlp="settings.default_tlp" :pap="settings.default_pap" />. A Lead can set a different default on any Incident, and a human Lead can loosen or tighten the marking of a single record. Records without an override inherit the Incident default. Existing Incidents are not changed.</p></Alert>
                </div>
            </form>
            <Panel id="evidence-uploads" title="Evidence uploads">
                <template #head><Badge tone="plain" icon="lock">Set by environment</Badge></template>
                <Field v-slot="{ id }" label="Inline upload threshold" hint="Files up to this size upload in one request; larger files use multipart. Set with EVIDENCE_INLINE_THRESHOLD_BYTES, not editable here.">
                    <input :id="id" class="input" :value="megabytes(inline_threshold_bytes)" readonly style="max-width: 280px" />
                </Field>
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
