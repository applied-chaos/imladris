<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import ConfidenceBar from '@/components/claims/ConfidenceBar.vue';
import { activityIcon, activitySummary, activityTimes } from '@/components/incidents/activity';
import LiveBanner from '@/components/live/LiveBanner.vue';
import Markdown from '@/components/text/Markdown.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Icon from '@/components/ui/Icon.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Stat from '@/components/ui/Stat.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import StatsStrip from '@/components/ui/StatsStrip.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { incidentPath, pathFor } from '@/lib/codes';
import { capitalise, expiresIn, formatDate, plural } from '@/lib/format';
import { sections } from '@/lib/nav';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { attentionKind } from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ overview: App.Data.OverviewData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const stats = computed(() => props.overview.stats);
const story = computed(() => props.overview.story);
const feed = computed(() => {
    const stamps = activityTimes(props.overview.activity.map((entry) => entry.occurred_at));
    return props.overview.activity.map((entry, index) => ({ entry, line: activitySummary(entry), stamp: stamps[index] }));
});
const href = (section: string): string => incidentPath(code.value, sections.find((s) => s.id === section)?.path ?? section);

function attentionHref(item: App.Data.AttentionItemData): string {
    return item.kind === 'token_expiring' ? `${incidentPath(code.value, 'members')}#agent-tokens` : pathFor(code.value, item.code);
}

function attentionLinks(item: App.Data.AttentionItemData): boolean {
    return item.kind === 'token_expiring' || pathFor(code.value, item.code) !== incidentPath(code.value);
}

function rest(item: App.Data.AttentionItemData): string {
    return item.kind === 'token_expiring' || !item.title.startsWith(item.code) ? item.title : item.title.slice(item.code.length);
}


function tokenNote(token: App.Data.AgentTokenData): string {
    const days = (new Date(token.expires_at).getTime() - Date.now()) / 86_400_000;
    const when = days <= 7 ? expiresIn(token.expires_at) : formatDate(token.expires_at);
    return days < 0 ? `token expired ${when}` : `token expires ${when}`;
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
            <Btn icon="status" :href="href('status')">Change status</Btn>
            <Btn variant="primary" icon="report" :href="href('report')">Generate Report</Btn>
        </template>
    </PageHeader>

    <LiveBanner />

    <StatsStrip label="Incident key numbers">
        <Stat label="Observations" icon="observations" :value="stats.observations" :note="`${plural(stats.hosts, 'Host')}, ${plural(stats.ip_addresses, 'IP Address', 'IP Addresses')}`" :href="href('observations')" />
        <Stat label="Evidence" icon="evidence" :value="stats.evidence" :note="`${stats.evidence_pending} pending, ${stats.evidence_restricted} Restricted`" :href="href('evidence')" />
        <Stat label="Supported" icon="s-supported" :value="stats.findings_supported" :note="`of ${plural(stats.findings, 'Finding')}`" :href="href('findings')" />
        <Stat label="Unsupported" icon="s-unsupported" :value="stats.findings_unsupported" :note="`Findings, ${stats.findings_refuted} refuted`" :href="href('findings')" />
        <Stat label="Events" icon="timeline" :value="stats.events" :note="plural(stats.clock_skews, 'Clock Skew')" :href="href('timeline')" />
        <Stat label="Awaiting review" icon="review" :value="stats.review" note="Proposed claims" :href="href('review')" />
    </StatsStrip>

    <div class="grid-2 overview-grid">
        <div class="stack">
            <Panel v-if="overview.key_findings.length > 0 || story.events > 0" title="In brief">
                <div class="stack--sm">
                    <ul v-if="overview.key_findings.length > 0" class="stack--sm list-plain" aria-label="Key Findings">
                        <li v-for="finding in overview.key_findings" :key="finding.code" class="row brief-finding">
                            <Code :code="finding.code" :incident="code" />
                            <span class="grow clamp-2" :title="finding.statement">{{ finding.statement }}</span>
                            <ConfidenceBar :value="finding.confidence" />
                        </li>
                    </ul>
                    <dl v-if="story.first && story.last" class="brief-timeline">
                        <dt>First Event</dt>
                        <dd><Time :at="story.first.time" suffix /> <Code :code="story.first.code" :incident="code" /> {{ story.first.title }}</dd>
                        <template v-if="story.events > 1">
                            <dt>Last Event</dt>
                            <dd><Time :at="story.last.time" suffix /> <Code :code="story.last.code" :incident="code" /> {{ story.last.title }}</dd>
                        </template>
                    </dl>
                    <Link v-if="story.events > 0" class="small" :href="href('timeline')">{{ plural(story.events, 'accepted Event') }} on the Timeline</Link>
                </div>
            </Panel>
            <Panel title="Needs attention" :count="overview.attention.length" bare>
                <ul v-if="overview.attention.length > 0" class="stack--sm list-plain">
                    <li v-for="item in overview.attention" :key="`${item.kind}-${item.code}`" class="row attention-item">
                        <Badge :tone="attentionKind[item.kind].tone" :icon="attentionKind[item.kind].icon" square class="mt-4" />
                        <div class="grow">
                            <b><Code v-if="item.kind !== 'token_expiring'" :code="item.code" :incident="attentionLinks(item) ? code : undefined" />{{ rest(item) }}</b>
                            <span class="small muted block">{{ item.detail }}</span>
                        </div>
                        <Btn v-if="attentionLinks(item)" size="sm" :href="attentionHref(item)">{{ attentionKind[item.kind].action }}</Btn>
                    </li>
                </ul>
                <p v-else class="muted pad-16">Nothing needs attention.</p>
            </Panel>
            <Panel v-if="incident.summary" title="Summary"><Markdown :html="incident.summary_html" /></Panel>
        </div>
        <div class="stack">
            <Panel title="Recent activity">
                <ol v-if="overview.activity.length > 0" class="feed" aria-label="Recent audit log entries">
                    <li v-for="{ entry, line, stamp } in feed" :key="entry.sequence">
                        <span class="feed-icon"><Icon :name="activityIcon(entry)" /></span>
                        <div class="feed-body">
                            <Code v-if="line.code" :code="line.code" :incident="code" /><template v-else>{{ line.label }}</template>
                            {{ line.text }} by <Author :username="entry.author" /> <StateBadge v-if="entry.review_state === 'proposed'" :table="states.reviewState" state="proposed" /><time class="time" :datetime="entry.occurred_at">{{ stamp }}</time>
                        </div>
                    </li>
                </ol>
                <p v-else class="muted">No activity yet.</p>
            </Panel>
            <Panel title="Members" :count="overview.members.length">
                <template #head><Link class="small" :href="incidentPath(code, 'members')">Manage</Link></template>
                <div class="stack--sm">
                    <div v-for="member in overview.members" :key="member.username" class="row member-row">
                        <Author :username="member.username" /><span class="grow"></span>
                        <Badge class="role-badge" :tone="member.role === 'lead' ? 'accent' : undefined">{{ capitalise(member.role) }}</Badge>
                    </div>
                    <template v-if="overview.agents.length > 0">
                        <div class="divider"></div>
                        <div v-for="token in overview.agents" :key="token.id" class="row member-row">
                            <Author :username="token.agent" /><span class="grow"></span><span class="small muted">{{ tokenNote(token) }}</span>
                        </div>
                    </template>
                </div>
            </Panel>
        </div>
    </div>
</template>

<style scoped>
.overview-grid { grid-template-columns: 3fr 2fr; align-items: start; }
.attention-item { padding: 12px 16px; border-bottom: 1px solid var(--line); align-items: flex-start; }
.block { display: block; }
.brief-finding { align-items: flex-start; }
.clamp-2 { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; }
.brief-timeline { display: grid; grid-template-columns: max-content 1fr; gap: 4px 12px; margin: 0; }
.brief-timeline dt { color: var(--text-3); font-size: var(--t-xs); font-weight: 500; padding-top: 2px; }
.brief-timeline dd { margin: 0; }
.member-row { min-height: 32px; }
.role-badge { min-width: 64px; justify-content: center; }
</style>
