<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ActionCitationDialog from '@/components/actions/ActionCitationDialog.vue';
import { dueText, relationLabel } from '@/components/actions/actions';
import LiveBanner from '@/components/live/LiveBanner.vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Markdown from '@/components/text/Markdown.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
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

const props = defineProps<{ page: App.Data.ActionPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const a = computed(() => props.page.detail.action);
const base = computed(() => `/api/incidents/${code.value}/actions/${a.value.code}`);
const list = computed(() => `/incidents/${code.value}/actions`);
const citing = ref(false);
const removing = ref(false);
const busy = ref(false);

function reload(): void {
    router.reload({ only: ['page', 'incident'] });
}

async function markDone(): Promise<void> {
    busy.value = true;
    try {
        await api.patch(base.value, { version: a.value.version, status: 'done' });
        toast(`${a.value.code} is done.`);
    } catch (error) {
        toast(errorMessage(error), 'bad');
    } finally {
        busy.value = false;
        reload();
    }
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
        await api.delete(`${base.value}?version=${a.value.version}`);
        toast(`${a.value.code} was removed.`);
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
    <RecordView section="Actions" noun="Action" :list="list" :code="a.code" :title="a.name">
        <template #meta>
            <StateBadge :table="states.actionStatus" :state="a.status" />
            <StateBadge :table="states.reviewState" :state="a.review_state" />
            <StateBadge v-if="a.support" :table="states.supportState" :state="a.support" />
            <MarkingGroup :tlp="a.tlp" :pap="a.pap" />
            <Author :username="a.author" />
            <span>Updated <Time :at="a.updated_at" suffix /></span>
        </template>
        <template v-if="page.can_write" #actions>
            <Btn v-if="a.status !== 'done'" icon="check" :disabled="busy" @click="markDone">Mark done</Btn>
            <Btn icon="pencil" :href="`${list}/${a.code}/edit`">Edit</Btn>
            <Btn variant="primary" icon="plus" @click="citing = true">Cite Evidence</Btn>
            <Menu label="More actions" :items="[{ label: 'Remove action', onSelect: () => (removing = true) }]">
                <template #trigger><span class="sr">More actions</span>…</template>
            </Menu>
        </template>

        <LiveBanner />

        <Alert v-if="a.status === 'done' && a.support === 'unsupported'" tone="warn" icon="s-unsupported" class="mb-20">
            <p><b>{{ a.code }} says it was done but cites no Evidence of the act.</b> It is shown Unsupported and the Report leaves it out until a Citation of Evidence supports it.</p>
            <template v-if="page.can_write" #action><Btn size="sm" @click="citing = true">Cite Evidence</Btn></template>
        </Alert>

        <div class="stack stack--lg">
            <Panel title="Tags">
                <TagEditor :incident="code" :url="`${base}/tags`" :tags="a.tags" :can-write="page.can_write" />
            </Panel>

            <Panel v-if="a.description" title="Description">
                <Markdown :html="a.description_html" />
            </Panel>

            <Panel title="Targets" :count="a.targets.length">
                <ul v-if="a.targets.length > 0" class="targets">
                    <li v-for="t in a.targets" :key="`${t.relation}-${t.code}`">
                        <span class="muted">{{ relationLabel[t.relation] }}</span>
                        <Code :code="t.code" :incident="t.reference ? undefined : code" />
                        <span>{{ t.name }}</span>
                        <span v-if="t.reference" class="muted small">Reference Data</span>
                    </li>
                </ul>
                <EmptyState v-else title="No targets" icon="shield" :level="3">Edit the action to say what it mitigates or remediates.</EmptyState>
            </Panel>

            <section aria-labelledby="h-cites">
                <div class="section-title mt-0"><h2 id="h-cites">Citations</h2></div>
                <DataTable v-if="page.detail.citations.length > 0" :caption="`Citations of ${a.code}`">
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
                    <EmptyState title="No Evidence cited" icon="evidence" :level="3">
                        {{ a.status === 'done' ? 'A Done action needs Evidence of the act to be Supported.' : 'A planned, in-progress or abandoned action needs no Evidence.' }}
                    </EmptyState>
                </div>
            </section>
        </div>

        <template #aside>
            <Panel title="Details">
                <dl class="dl">
                    <dt>Status</dt><dd><StateBadge :table="states.actionStatus" :state="a.status" /></dd>
                    <dt>Review State</dt><dd><StateBadge :table="states.reviewState" :state="a.review_state" /></dd>
                    <template v-if="a.support"><dt>Support</dt><dd><StateBadge :table="states.supportState" :state="a.support" /></dd></template>
                    <dt>Owner</dt><dd><Author v-if="a.owner" :username="a.owner" /><span v-else class="muted">No owner</span></dd>
                    <dt>Due</dt><dd :class="{ 'text-bad': a.overdue }">{{ dueText(a) }}</dd>
                    <template v-if="a.done_at"><dt>Done</dt><dd><Time :at="a.done_at" suffix /></dd></template>
                    <dt>Confidence</dt><dd>{{ a.confidence ?? 'None' }}</dd>
                    <dt>Markings</dt><dd><MarkingGroup :tlp="a.tlp" :pap="a.pap" /></dd>
                    <dt>Author</dt><dd><Author :username="a.author" /></dd>
                    <dt>Recorded</dt><dd><Time :at="a.recorded_at" suffix /></dd>
                    <template v-if="page.detail.cited_by.length > 0">
                        <dt>Cited by</dt><dd><Code v-for="f in page.detail.cited_by" :key="f" :code="f" :incident="code" /></dd>
                    </template>
                    <dt>Version</dt><dd class="mono">{{ a.version }}</dd>
                </dl>
            </Panel>
        </template>

        <ActionCitationDialog :open="citing" :incident="code" :action="a.code" @close="citing = false" @saved="cited" />
        <ConfirmDialog :open="removing" :title="`Remove ${a.code}?`" :confirm="`Remove ${a.code}`" :busy="busy" @confirm="remove" @close="removing = false">
            <p>The action, its targets and Citations stay in the audit history. A Finding that cites it blocks removal.</p>
        </ConfirmDialog>
    </RecordView>
</template>

<style scoped>
.targets { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.targets li { display: flex; flex-wrap: wrap; align-items: baseline; gap: 8px; }
</style>
