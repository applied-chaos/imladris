<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AddCitationDialog from '@/components/claims/AddCitationDialog.vue';
import BrokenChains from '@/components/claims/BrokenChains.vue';
import CitationList from '@/components/claims/CitationList.vue';
import ConfidenceBar from '@/components/claims/ConfidenceBar.vue';
import { findingSupportKey } from '@/components/claims/claims';
import FindingFormDialog from '@/components/claims/FindingFormDialog.vue';
import SupportTree from '@/components/claims/SupportTree.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Dialog from '@/components/ui/Dialog.vue';
import MarkingGroup from '@/components/ui/MarkingGroup.vue';
import Menu from '@/components/ui/Menu.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Tabs from '@/components/ui/Tabs.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { errorMessage, plural } from '@/lib/format';
import { mayWrite, useIncident } from '@/lib/shared';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.FindingPageData }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const canWrite = computed(() => mayWrite(incident.value));
const f = computed(() => props.page.finding);
const base = computed(() => `/api/incidents/${code.value}/findings/${f.value.code}`);

const tab = ref('citations');
const editing = ref(false);
const citing = ref(false);
const removing = ref(false);

const tabs = computed(() => [
    { id: 'citations', label: `Citations ${f.value.citations.length}` },
    { id: 'cited_by', label: `Cited by ${f.value.cited_by.length}` },
    { id: 'history', label: `History ${props.page.history.length}` },
]);

const ends = computed(() => Object.fromEntries(f.value.support.tree.children.map((child) => [child.code, child.end])));
const directTargets = computed(() => f.value.citations.map((c) => c.target));
const supportKey = computed(() => findingSupportKey(f.value));
const refuting = computed(() => f.value.support.refuted_by);
const broken = computed(() => f.value.support.problems);

function reload(): void {
    router.reload({ only: ['page', 'incident'] });
}

async function withdrawTarget(target: string): Promise<void> {
    const citation = f.value.citations.find((c) => c.target === target);
    if (citation !== undefined) {
        await withdraw(citation);
    }
}

async function withdraw(citation: App.Data.FindingCitationData): Promise<void> {
    try {
        await api.delete(`${base.value}/citations/${citation.id}?version=${citation.version}`);
        toast(`Citation of ${citation.target} was withdrawn.`);
    } catch (error) {
        toast(errorMessage(error), 'bad');
    }
    reload();
}

async function remove(): Promise<void> {
    try {
        await api.delete(`${base.value}?version=${f.value.version}`);
        toast(`${f.value.code} was removed.`);
        router.visit(`/incidents/${code.value}/findings`);
    } catch (error) {
        removing.value = false;
        toast(error instanceof ApiError ? error.message : 'The Finding was not removed.', 'bad');
    }
}

function saved(): void {
    editing.value = false;
    reload();
}

function cited(): void {
    citing.value = false;
    reload();
}
</script>

<template>
    <div class="main--split">
        <div>
        <PageHeader :crumbs="[{ label: 'Findings', href: `/incidents/${code}/findings` }, { label: f.code }]" :code="f.code" :title="f.statement">
            <template #meta>
                <StateBadge :table="states.supportState" :state="supportKey" />
                <StateBadge :table="states.reviewState" :state="f.review_state" />
                <MarkingGroup :tlp="f.tlp" :pap="f.pap" />
                <Author :username="f.created_by" />
                <span>Updated <Time :at="f.updated_at" suffix /></span>
            </template>
            <template v-if="canWrite" #actions>
                <Btn icon="pencil" @click="editing = true">Edit</Btn>
                <Btn variant="primary" icon="plus" @click="citing = true">Add Citation</Btn>
                <Menu label="More actions" :items="[{ label: 'Remove Finding', onSelect: () => (removing = true) }]">
                    <template #trigger><span class="sr">More actions</span>…</template>
                </Menu>
            </template>
        </PageHeader>

        <LiveBanner />

        <Alert v-if="refuting.length > 0" tone="bad" icon="s-refuted" class="mb-20">
            <p>
                <b>{{ plural(refuting.length, 'Citation') }} refute{{ refuting.length === 1 ? 's' : '' }} this Finding.</b>
                {{ refuting.map((r) => r.code).join(', ') }} {{ refuting.length === 1 ? 'is' : 'are' }} accepted and refute{{ refuting.length === 1 ? 's' : '' }} it.
                <template v-if="f.state === 'refuted'">The Finding is Refuted although its supporting chain may be complete.</template>
                <template v-else>The Finding stays {{ f.state }} because refuting Citations are outweighed; answer the refutation before the Report is approved.</template>
            </p>
            <template #action><Btn size="sm" :href="`#c-${refuting[0]?.code}`">View Citation</Btn></template>
        </Alert>
        <Alert v-if="f.state === 'unsupported' && broken.length > 0" tone="warn" icon="s-unsupported" class="mb-20">
            <p><b>{{ plural(broken.length, 'chain') }} {{ broken.length === 1 ? 'does' : 'do' }} not end in Evidence.</b> A Finding is Supported only when every chain ends in Evidence, with no proposed or rejected link and no cycle. The Report leaves {{ f.code }} out until {{ broken.length === 1 ? 'it is' : 'all are' }} fixed.</p>
            <template #action><Btn size="sm" href="#broken">See broken chains</Btn></template>
        </Alert>

        <div v-if="f.state !== 'supported' && f.state !== 'refuted' && broken.length > 0" class="mb-20">
            <BrokenChains :incident="code" :problems="broken" :can-write="canWrite" :withdrawable="directTargets" @withdraw="withdrawTarget" />
        </div>

        <Panel title="Narrative" class="mb-20">
            <div class="prose"><p v-for="(paragraph, index) in f.narrative.split(/\n{2,}/).filter((p) => p.trim() !== '')" :key="index">{{ paragraph }}</p><p v-if="f.narrative.trim() === ''" class="muted">No narrative yet.</p></div>
        </Panel>

        <Panel title="Tags" class="mb-20">
            <TagEditor :incident="code" :url="`${base}/tags`" :tags="f.tags" :can-write="canWrite" />
        </Panel>

        <Tabs v-model="tab" :tabs="tabs" label="Finding sections" />

        <div v-if="tab === 'citations'" role="tabpanel">
            <CitationList :caption="`Citations of ${f.code}`" :incident="code" :citations="f.citations" :ends="ends" :can-write="canWrite" @withdraw="withdraw" />
        </div>
        <div v-else-if="tab === 'cited_by'" role="tabpanel">
            <DataTable :caption="`Findings that cite ${f.code}`">
                <template #head><tr><th scope="col">Finding</th><th scope="col">Stance</th><th scope="col">Statement</th></tr></template>
                <tr v-for="c in f.cited_by" :key="c.code">
                    <td><Link class="code" :href="`/incidents/${code}/findings/${c.code}`">{{ c.code }}</Link></td>
                    <td><StateBadge :table="states.stance" :state="c.stance" square /></td>
                    <td class="wrap">{{ c.statement }}</td>
                </tr>
                <tr v-if="f.cited_by.length === 0"><td colspan="3" class="muted">No Finding cites {{ f.code }}.</td></tr>
            </DataTable>
        </div>
        <div v-else role="tabpanel">
            <DataTable :caption="`History of ${f.code}`">
                <template #head><tr><th scope="col">Change</th><th scope="col">Author</th><th scope="col" class="num">Time (UTC)</th></tr></template>
                <tr v-for="h in page.history" :key="h.sequence">
                    <td class="wrap">{{ h.summary }}</td>
                    <td><Author :username="h.author" /></td>
                    <td class="num"><Time :at="h.occurred_at" /></td>
                </tr>
            </DataTable>
        </div>

        <Panel v-if="f.cited_by.length > 0 && f.state === 'refuted'" title="If you reject this Finding" class="mt-20">
            <p class="small">Rejecting a Finding flags every Finding that relies on it for review. Nothing is deleted; {{ f.code }} stays in History as Rejected.</p>
            <div v-for="c in f.cited_by" :key="c.code" class="row row--rule">
                <Link class="code" :href="`/incidents/${code}/findings/${c.code}`">{{ c.code }}</Link><span class="grow small">{{ c.statement }}</span>
            </div>
        </Panel>
        </div>

        <aside class="aside" aria-label="Finding details">
            <Panel title="Details">
                <dl class="dl">
                    <dt>Support</dt><dd><StateBadge :table="states.supportState" :state="supportKey" /></dd>
                    <dt>Review State</dt><dd><StateBadge :table="states.reviewState" :state="f.review_state" /></dd>
                    <dt>Confidence</dt><dd><ConfidenceBar :value="f.confidence" /></dd>
                    <dt>Markings</dt><dd><MarkingGroup :tlp="f.tlp" :pap="f.pap" /></dd>
                    <dt>Author</dt><dd><Author :username="f.created_by" /></dd>
                    <dt>Created</dt><dd><Time :at="f.created_at" suffix /></dd>
                    <dt>Version</dt><dd class="mono">{{ f.version }}</dd>
                </dl>
            </Panel>
            <component :is="f.citations.length === 0 ? 'details' : 'div'" class="aside-fold">
            <summary v-if="f.citations.length === 0">Support chain and how Support works</summary>
            <Panel title="Support chain">
                <template #head><StateBadge :table="states.supportState" :state="supportKey" /></template>
                <SupportTree :node="f.support.tree" :refuted-by="refuting" :label="`Support chain of ${f.code}`" />
                <p v-if="f.state === 'refuted'" class="small muted mt-12">A refuting Citation counts only when accepted. This one is, so the Finding is Refuted although its supporting chain may be complete.</p>
            </Panel>
            <Panel v-if="f.state === 'unsupported'" title="How Support works">
                <p class="small">Every supporting chain must end in Evidence. A proposed link is not counted, a rejected link or a cycle breaks the chain, and a missing Evidence citation leaves it open. Refuting Citations are listed apart.</p>
            </Panel>
            </component>
        </aside>
    </div>

    <FindingFormDialog :open="editing" :incident="code" :finding="f" @close="editing = false" @saved="saved" />
    <AddCitationDialog :open="citing" :incident="code" :finding="f.code" @close="citing = false" @saved="cited" />
    <Dialog :open="removing" title="Remove this Finding" @close="removing = false">
        <div class="dialog-body"><p>{{ f.code }} and its Citations stay in the audit log. This is refused while another Finding cites it.</p></div>
        <div class="dialog-foot"><Btn @click="removing = false">Keep it</Btn><Btn variant="danger" @click="remove">Remove {{ f.code }}</Btn></div>
    </Dialog>
</template>

<style scoped>
.aside-fold > * + * { margin-top: 16px; }
.aside-fold > summary { cursor: pointer; font-weight: 500; }
.aside-fold > summary + * { margin-top: 12px; }
</style>
