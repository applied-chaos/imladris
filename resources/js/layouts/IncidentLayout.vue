<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { isCurrent, type Section, sectionHref, sections } from '@/lib/nav';
import AppLayout from './AppLayout.vue';

/** AppLayout plus the Incident side navigation, driven by the shared `incident` prop and the list in lib/nav.ts. */
defineProps<{ narrow?: boolean; split?: boolean }>();
const page = usePage();
const context = computed(() => page.props.incident as App.Data.IncidentContextData);
const incident = computed(() => context.value.incident);
const groups = computed(() => (['main', 'manage'] as const).map((group) => sections.filter((s) => s.enabled && s.group === group)));

function count(section: Section): number | undefined {
    return section.count === undefined ? undefined : context.value.counts[section.count];
}
</script>

<template>
    <AppLayout :narrow="narrow" :split="split">
        <template #side>
            <aside class="sidenav" aria-label="Incident">
                <Link class="inc-switch" href="/incidents" aria-label="Switch Incident">
                    <span class="row"><span class="code">{{ incident.code }}</span><Icon class="muted" name="chevrons-up-down" size="sm" /></span>
                    <strong>{{ incident.title }}</strong>
                    <span class="row"><StatusBadge :state="incident.status" /><span class="markings"><MarkingBadge kind="TLP" :value="incident.default_tlp" /></span></span>
                </Link>
                <template v-for="(group, index) in groups" :key="index">
                    <div v-if="index > 0" class="side-label">Manage</div>
                    <nav :aria-label="index === 0 ? 'Incident sections' : 'Manage Incident'">
                        <Link v-for="section in group" :key="section.id" :href="sectionHref(incident.code, section)" :aria-current="isCurrent(section, incident.code, page.url) ? 'page' : undefined">
                            <Icon :name="section.icon" />{{ section.label }}
                            <span v-if="count(section) !== undefined" class="count" :class="{ 'count--accent': section.accent && (count(section) ?? 0) > 0 }">{{ count(section) }}</span>
                        </Link>
                    </nav>
                </template>
            </aside>
        </template>
        <slot />
    </AppLayout>
</template>
