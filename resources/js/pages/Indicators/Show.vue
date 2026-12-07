<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActionCitationDialog from '@/components/actions/ActionCitationDialog.vue';
import { patternLabel, relationLabel, tacticLabel, typeLabel } from '@/components/indicators/indicators';
import LiveBanner from '@/components/live/LiveBanner.vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Markdown from '@/components/text/Markdown.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Excerpt from '@/components/ui/Excerpt.vue';
import Hash from '@/components/ui/Hash.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import Menu from '@/components/ui/Menu.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.IndicatorPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const i = computed(() => props.page.detail.indicator);
const base = computed(() => `/api/incidents/${code.value}/indicators/${i.value.code}`);
const list = computed(() => `/incidents/${code.value}/indicators`);
const basedOn = computed(() => i.value.links.filter((l) => l.relation === 'based-on'));
const indicates = computed(() => i.value.links.filter((l) => l.relation === 'indicates'));
const citing = ref(false);
const removing = ref(false);
const busy = ref(false);

function reload(): void {
    router.reload({ only: ['page', 'incident'] });
}

async function withdraw(citation: App.Data.CitationData): Promise<void> {
    try {
        await api.delete(`${base.value}/citations/${citation.id}?version=${citation.version}`);
        toast(`Citation of ${citation.evidence} was withdrawn.`);
    } catch (error) {
        toast(errorMessage(error), 'bad');
    }
    reload();
}

async function remove(): Promise<void> {
    busy.value = true;
    try {
        await api.delete(`${base.value}?version=${i.value.version}`);
        toast(`${i.value.code} was removed.`);
        router.visit(list.value);
    } catch (error) {
        removing.value = false;
        busy.value = false;
        toast(errorMessage(error), 'bad');
    }
}

function cited(): void {
    citing.value = false;
    reload();
}
</script>

<template>
    <RecordView section="Indicators" :list="list" :code="i.code" :title="i.name">
        <template #meta>
            <StateBadge :table="states.reviewState" :state="i.review_state" />
            <StateBadge :table="states.supportState" :state="i.support" />
            <Badge v-if="i.expired" tone="warn" icon="clock">Expired</Badge>
            <MarkingGroup :tlp="i.tlp" :pap="i.pap" />
            <Author :username="i.author" />
            <span>Updated <Time :at="i.updated_at" suffix /></span>
        </template>
        <template v-if="page.can_write" #actions>
            <Btn icon="pencil" :href="`${list}/${i.code}/edit`">Edit</Btn>
            <Btn variant="primary" icon="plus" @click="citing = true">Cite Evidence</Btn>
            <Menu label="More actions" :items="[{ label: 'Remove Indicator', onSelect: () => (removing = true) }]">
                <template #trigger><span class="sr">More actions</span>…</template>
            </Menu>
        </template>

        <LiveBanner />

        <Alert v-if="i.support === 'unsupported'" tone="warn" icon="s-unsupported" class="mb-20">
            <p><b>{{ i.code }} cites no Evidence.</b> It cannot be accepted or exported until a Citation of Evidence supports it.</p>
            <template v-if="page.can_write" #action><Btn size="sm" @click="citing = true">Cite Evidence</Btn></template>
        </Alert>

        <div class="stack stack--lg">
            <Panel title="Rule">
                <dl class="dl dl--wide">
                    <dt>Pattern type</dt><dd>{{ patternLabel[i.pattern_type] }}<span v-if="i.pattern_version" class="muted"> {{ i.pattern_version }}</span></dd>
                </dl>
                <pre class="pattern">{{ i.pattern }}</pre>
                <p class="small muted pattern-note">Fixed once recorded. A different rule is a new Indicator.</p>
            </Panel>

            <Panel title="Tags">
                <TagEditor :incident="code" :url="`${base}/tags`" :tags="i.tags" :can-write="page.can_write" />
            </Panel>

            <Panel v-if="i.description" title="Description">
                <Markdown :html="i.description_html" />
            </Panel>

            <Panel title="Links" :count="i.links.length">
                <ul v-if="i.links.length > 0" class="links">
                    <li v-for="l in [...basedOn, ...indicates]" :key="`${l.relation}-${l.code}`">
                        <span class="muted">{{ relationLabel[l.relation] }}</span>
                        <Code :code="l.code" :incident="l.reference ? undefined : code" />
                        <span>{{ l.name }}</span>
                        <span v-if="l.reference" class="muted small">Reference Data</span>
                    </li>
                </ul>
                <EmptyState v-else title="No links" icon="link" :level="3">Edit the Indicator to say what it is based on or indicates.</EmptyState>
            </Panel>

            <section aria-labelledby="h-cites">
                <div class="section-title mt-0"><h2 id="h-cites">Citations</h2></div>
                <DataTable v-if="page.detail.citations.length > 0" :caption="`Citations of ${i.code}`">
                    <template #head>
                        <tr>
                            <th scope="col">Evidence</th><th scope="col">Stance</th><th scope="col">Locator and excerpt</th><th scope="col" class="num">SHA-256</th>
                            <th v-if="page.can_write" scope="col"><span class="sr">Actions</span></th>
                        </tr>
                    </template>
                    <tr v-for="c in page.detail.citations" :key="c.id">
                        <td><Code :code="c.evidence" :incident="code" /><span class="sub">{{ c.evidence_title }}</span></td>
                        <td><StateBadge :table="states.stance" :state="c.stance" square /></td>
                        <td class="wrap">
                            <template v-if="c.restricted">Restricted Evidence</template>
                            <template v-else>{{ c.locator }}<Excerpt v-if="c.excerpt" :text="c.excerpt" /></template>
                        </td>
                        <td class="num"><Hash :value="c.sha256" copy /></td>
                        <td v-if="page.can_write" class="num"><Btn size="sm" variant="ghost" @click="withdraw(c)">Withdraw</Btn></td>
                    </tr>
                </DataTable>
                <div v-else class="panel">
                    <EmptyState title="No Evidence cited" icon="evidence" :level="3">An Indicator needs Evidence behind it to be Supported.</EmptyState>
                </div>
            </section>
        </div>

        <template #aside>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Review State</dt><dd><StateBadge :table="states.reviewState" :state="i.review_state" /></dd>
                    <dt>Support</dt><dd><StateBadge :table="states.supportState" :state="i.support" /></dd>
                    <dt>Valid from</dt><dd><Time :at="i.valid_from" suffix /></dd>
                    <dt>Valid until</dt><dd><template v-if="i.valid_until"><Time :at="i.valid_until" suffix /> <Badge v-if="i.expired" tone="warn" icon="clock">Expired</Badge></template><span v-else class="muted">No end</span></dd>
                    <dt>Indicator types</dt><dd><template v-if="i.indicator_types.length > 0">{{ i.indicator_types.map((t) => typeLabel[t]).join(', ') }}</template><span v-else class="muted">None</span></dd>
                    <dt>Kill chain</dt><dd><template v-if="i.kill_chain_phases.length > 0">{{ i.kill_chain_phases.map((t) => tacticLabel[t]).join(', ') }}</template><span v-else class="muted">None</span></dd>
                    <dt>Confidence</dt><dd>{{ i.confidence ?? 'None' }}</dd>
                    <dt>Markings</dt><dd><MarkingGroup :tlp="i.tlp" :pap="i.pap" /></dd>
                    <dt>Author</dt><dd><Author :username="i.author" /></dd>
                    <dt>Recorded</dt><dd><Time :at="i.recorded_at" suffix /></dd>
                    <template v-if="page.detail.cited_by.length > 0">
                        <dt>Cited by</dt><dd><Code v-for="f in page.detail.cited_by" :key="f" :code="f" :incident="code" /></dd>
                    </template>
                    <dt>Version</dt><dd class="mono">{{ i.version }}</dd>
                </dl>
            </Panel>
        </template>

        <ActionCitationDialog :open="citing" :incident="code" :action="i.code" section="indicators" @close="citing = false" @saved="cited" />
        <ConfirmDialog :open="removing" :title="`Remove ${i.code}?`" :confirm="`Remove ${i.code}`" :busy="busy" @confirm="remove" @close="removing = false">
            <p>The Indicator, its links and Citations stay in the audit history. A Finding that cites it blocks removal.</p>
        </ConfirmDialog>
    </RecordView>
</template>

<style scoped>
.links { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.links li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 8px; }
.pattern { margin: 12px 0 0; padding: 8px 12px; overflow-x: auto; white-space: pre-wrap; overflow-wrap: anywhere; background: var(--panel-2); border: 1px solid var(--line); border-radius: var(--r-sm); font-family: var(--mono, monospace); font-size: var(--t-sm); }
.pattern-note { margin: 8px 0 0; }
</style>
