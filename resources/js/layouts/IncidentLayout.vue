<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import { isCurrent, type Section, sectionHref, sections } from '@/lib/nav';
import { useShared } from '@/lib/shared';
import AppLayout from './AppLayout.vue';

/** AppLayout plus the Incident side navigation from the shared `incident` prop; a page with no authorised Incident renders as a global page. */
defineProps<{ narrow?: boolean; split?: boolean }>();
const page = useShared();
const incident = computed(() => page.props.incident);
const visible = computed(() => {
    const held = incident.value?.capabilities ?? [];
    return sections.filter((section) => held.includes(section.capability));
});

function count(section: Section): number | null {
    return section.count === undefined ? null : (incident.value?.counts[section.count] ?? null);
}
</script>

<template>
    <AppLayout :global="incident === null" :narrow="narrow" :split="split">
        <template v-if="incident" #side>
            <aside class="sidenav" aria-label="Incident">
                <Link class="inc-switch" href="/incidents" :title="`${incident.title} (switch Incident)`">
                    <span class="row"><span class="mono">{{ incident.reference }}</span><Icon class="muted" name="chevrons-up-down" size="sm" /></span>
                    <strong class="inc-title">{{ incident.title }}</strong>
                </Link>
                <nav aria-label="Incident sections">
                    <Link
                        v-for="section in visible"
                        :key="section.id"
                        :href="sectionHref(incident.reference, section)"
                        :aria-current="isCurrent(section, page.url) ? 'page' : undefined"
                    >
                        <Icon :name="section.icon" /><span class="label">{{ section.label }}</span>
                        <span v-if="count(section) !== null" class="count" :class="{ 'count--accent': section.accent && (count(section) ?? 0) > 0 }">{{ count(section) }}</span>
                    </Link>
                </nav>
            </aside>
        </template>
        <slot />
    </AppLayout>
</template>
