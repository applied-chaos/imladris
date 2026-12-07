<script setup lang="ts">
import { computed } from 'vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Tabs from '@/components/ui/Tabs.vue';
import { incidentPath } from '@/lib/codes';
import { settingsTabs } from '@/lib/nav';
import { useIncident } from '@/lib/shared';

/** Same title and tabs on every settings tab, so the tabs never move; each tab puts its own detail in a SettingsSection below. */
const props = defineProps<{ current: string }>();

const incident = useIncident();
const tabs = computed(() => settingsTabs.map((tab) => ({ id: tab.id, label: tab.label, href: incidentPath(incident.value.code, tab.path) })));
const current = computed({ get: () => props.current, set: () => undefined });
</script>

<template>
    <div class="settings-shell">
        <PageHeader title="Incident settings" />
        <Tabs v-model="current" :tabs="tabs" label="Incident settings" class="settings-tabs" />
    </div>
</template>

<style scoped>
.settings-shell {
    max-width: var(--settings-w);
}
.settings-shell :deep(.settings-tabs) {
    margin-bottom: 24px;
}
</style>
