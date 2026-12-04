<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { activityIcon, entityLabel } from '@/components/incidents/activity';
import LiveSlot from '@/components/incidents/LiveSlot.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Icon from '@/components/ui/Icon.vue';
import type { IconId } from '@/components/ui/icons';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Stat from '@/components/ui/Stat.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import StatsStrip from '@/components/ui/StatsStrip.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { incidentPath, pathFor } from '@/lib/codes';
import { expiresIn, formatDate, plural } from '@/lib/format';
import { sections } from '@/lib/nav';
import type { Tone } from '@/lib/states';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ overview: App.Data.OverviewData }>();

const incident = computed(() => (usePage().props.incident as App.Data.IncidentContextData).incident);
const code = computed(() => incident.value.code);
const stats = computed(() => props.overview.stats);
const enabled = (id: string): boolean => sections.some((s) => s.id === id && s.enabled);
const href = (section: string): string => incidentPath(code.value, sections.find((s) => s.id === section)?.path ?? section);

const attentionStyle: Record<string, { tone: Tone; icon: IconId; action: string }> = {
    finding_unsupported: { tone: 'warn', icon: 's-unsupported', action: 'Open' },
    finding_refuted: { tone: 'bad', icon: 's-refuted', action: 'Open' },
    evidence_pending: { tone: 'info', icon: 'clock', action: 'View Evidence' },
    token_expiring: { tone: 'warn', icon: 'key', action: 'Manage tokens' },
};

function attentionHref(item: App.Data.AttentionItemData): string {
    return item.kind === 'token_expiring' ? `${incidentPath(code.value, 'members')}#agent-tokens` : pathFor(code.value, item.code);
}

function attentionLinks(item: App.Data.AttentionItemData): boolean {
    return item.kind === 'token_expiring' || pathFor(code.value, item.code) !== incidentPath(code.value);
}

function rest(item: App.Data.AttentionItemData): string {
    return item.kind === 'token_expiring' ? item.title : item.title.slice(item.code.length);
}

function activityVerb(entry: App.Data.ActivityData): string {
    return entry.action === 'created' ? 'created' : entry.action === 'deleted' ? 'deleted' : 'updated';
}

function tokenNote(token: App.Data.AgentTokenData): string {
    const days = (new Date(token.expires_at).getTime() - Date.now()) / 86_400_000;
    return days <= 7 ? `token expires ${expiresIn(token.expires_at)}` : `token expires ${formatDate(token.expires_at)}`;
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Incidents', href: '/incidents' }, { label: code }]" :code="code" :title="incident.title">
        <template #meta>
            <StateBadge :table="states.incidentStatus" :state="incident.status" />
            <MarkingGroup :tlp="incident.default_tlp" :pap="incident.default_pap" />
            <span v-if="overview.lead">Lead <Author :username="overview.lead" /></span>
            <span>Opened <Time :at="incident.created_at" suffix /></span>
        </template>
        <template #actions>
            <Btn v-if="enabled('status')" icon="status" :href="href('status')">Change status</Btn>
            <Btn v-if="enabled('report')" variant="primary" icon="report" :href="href('report')">Generate Report</Btn>
        </template>
    </PageHeader>

    <LiveSlot />

    <StatsStrip label="Incident key numbers">
        <Stat label="Observations" icon="observations" :value="stats.observations" :note="`${plural(stats.hosts, 'Host')}, ${plural(stats.ip_addresses, 'IP Address', 'IP Addresses')}`" :href="enabled('observations') ? href('observations') : undefined" />
        <Stat label="Evidence" icon="evidence" :value="stats.evidence" :note="`${stats.evidence_pending} pending, ${stats.evidence_restricted} Restricted`" :href="enabled('evidence') ? href('evidence') : undefined" />
        <Stat label="Findings supported" icon="s-supported" :value="stats.findings_supported" :note="`of ${plural(stats.findings, 'Finding')}`" :href="enabled('findings') ? href('findings') : undefined" />
        <Stat label="Findings unsupported" icon="s-unsupported" :value="stats.findings_unsupported" :note="`${stats.findings_refuted} refuted`" :href="enabled('findings') ? href('findings') : undefined" />
        <Stat label="Events" icon="timeline" :value="stats.events" :note="plural(stats.clock_skews, 'Clock Skew')" :href="enabled('timeline') ? href('timeline') : undefined" />
        <Stat label="Awaiting review" icon="review" :value="stats.review" note="Proposed claims" :href="enabled('review') ? href('review') : undefined" />
    </StatsStrip>

    <div class="grid-2" style="grid-template-columns: 3fr 2fr; align-items: start">
        <div class="stack">
            <Panel title="Needs attention" :count="overview.attention.length" bare>
                <ul v-if="overview.attention.length > 0" class="stack--sm" style="list-style: none; margin: 0; padding: 0">
                    <li v-for="item in overview.attention" :key="`${item.kind}-${item.code}`" class="row" style="padding: 12px 16px; border-bottom: 1px solid var(--line); align-items: flex-start">
                        <Badge :tone="attentionStyle[item.kind]?.tone" :icon="attentionStyle[item.kind]?.icon" square style="margin-top: 2px" />
                        <div class="grow">
                            <b><Code v-if="item.kind !== 'token_expiring'" :code="item.code" :incident="attentionLinks(item) ? code : undefined" />{{ rest(item) }}</b>
                            <span class="small muted" style="display: block">{{ item.detail }}</span>
                        </div>
                        <Btn v-if="attentionLinks(item)" size="sm" :href="attentionHref(item)">{{ attentionStyle[item.kind]?.action }}</Btn>
                    </li>
                </ul>
                <p v-else class="muted" style="padding: 16px">Nothing needs attention.</p>
            </Panel>
            <Panel v-if="incident.summary" title="Summary"><div class="prose"><p>{{ incident.summary }}</p></div></Panel>
        </div>
        <div class="stack">
            <Panel title="Recent activity">
                <ol v-if="overview.activity.length > 0" class="feed" aria-label="Recent audit log entries">
                    <li v-for="entry in overview.activity" :key="entry.sequence">
                        <span class="feed-icon"><Icon :name="activityIcon(entry)" /></span>
                        <div class="feed-body">
                            <Code v-if="entry.code" :code="entry.code" :incident="code" /><template v-else>{{ entityLabel(entry.entity_type) }}</template>
                            {{ activityVerb(entry) }} by <Author :username="entry.author" /><Time :at="entry.occurred_at" suffix />
                        </div>
                    </li>
                </ol>
                <p v-else class="muted">No activity yet.</p>
            </Panel>
            <Panel title="Members" :count="overview.members.length">
                <template #head><Link class="small" :href="incidentPath(code, 'members')">Manage</Link></template>
                <div class="stack--sm">
                    <div v-for="member in overview.members" :key="member.username" class="row">
                        <Author :username="member.username" /><span class="grow"></span>
                        <span class="badge" :class="{ 'badge--accent': member.role === 'lead' }">{{ member.role.charAt(0).toUpperCase() + member.role.slice(1) }}</span>
                    </div>
                    <template v-if="overview.agents.length > 0">
                        <div class="divider"></div>
                        <div v-for="token in overview.agents" :key="token.id" class="row">
                            <Author :username="token.agent" /><span class="grow"></span><span class="small muted">{{ tokenNote(token) }}</span>
                        </div>
                    </template>
                </div>
            </Panel>
        </div>
    </div>
</template>
