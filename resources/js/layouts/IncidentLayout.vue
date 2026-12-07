<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useIncidentLive } from '@/components/live/useIncidentLive';
import Icon from '@/components/ui/Icon.vue';
import MarkingBadge from '@/components/ui/MarkingBadge.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { isCurrent, type Section, sectionGroups, sectionHref, sections } from '@/lib/nav';
import { useIncidentContext } from '@/lib/shared';
import * as states from '@/lib/states';
import AppLayout from './AppLayout.vue';

/** AppLayout plus the Incident side navigation, driven by the shared `incident` prop and the list in lib/nav.ts. */
defineProps<{ narrow?: boolean; split?: boolean }>();
const page = usePage();
const context = useIncidentContext();
const incident = computed(() => context.value.incident);
const groups = sectionGroups.map((group) => ({ ...group, sections: sections.filter((s) => s.group === group.id) }));

const feed = useIncidentLive(() => incident.value.code);
const connectionLabel = { live: 'Live updates on', connecting: 'Connecting to live updates', offline: 'Live updates off, reload to see changes' } as const;

function count(section: Section): number | undefined {
    if (section.count === undefined) {
        return undefined;
    }
    return section.count === 'review' ? (feed.review.value ?? context.value.counts.review) : context.value.counts[section.count];
}
</script>

<template>
    <AppLayout :narrow="narrow" :split="split">
        <template #side>
            <aside class="sidenav" aria-label="Incident">
                <Link class="inc-switch" href="/incidents" aria-label="Switch Incident">
                    <span class="row"><span class="code">{{ incident.code }}</span><Icon class="muted" name="chevrons-up-down" size="sm" /></span>
                    <strong>{{ incident.title }}</strong>
                    <span class="row"><StateBadge :table="states.incidentStatus" :state="incident.status" /><span class="markings"><MarkingBadge kind="TLP" :value="incident.default_tlp" /></span></span>
                </Link>
                <template v-for="group in groups" :key="group.id">
                    <div v-if="group.label" class="side-label">{{ group.label }}</div>
                    <nav :aria-label="group.label ?? 'Incident sections'">
                        <Link v-for="section in group.sections" :key="section.id" :href="sectionHref(incident.code, section)" :aria-current="isCurrent(section, incident.code, page.url) ? 'page' : undefined">
                            <Icon :name="section.icon" />{{ section.label }}
                            <span v-if="count(section) !== undefined" class="count" :class="{ 'count--accent': section.accent && (count(section) ?? 0) > 0 }">{{ count(section) }}</span>
                        </Link>
                    </nav>
                </template>
                <div class="live-status small muted" role="status">
                    <span class="live-dot" :class="{ 'is-off': feed.connection.value !== 'live' }" aria-hidden="true"></span>
                    <span>{{ feed.count.value > 0 ? `${feed.count.value} ${feed.count.value === 1 ? 'record' : 'records'} changed` : connectionLabel[feed.connection.value] }}</span>
                </div>
            </aside>
        </template>
        <slot />
    </AppLayout>
</template>

<style scoped>
.live-status { display: flex; align-items: center; gap: 8px; padding: 12px; margin-top: auto; }
.live-dot.is-off { background: var(--text-3); }
.live-dot.is-off::after { animation: none; border-color: transparent; }
</style>
