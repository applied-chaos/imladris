<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ChipSelect from '@/components/claims/ChipSelect.vue';
import { kindLabel, reviewKinds } from '@/components/claims/claims';
import ReviewDecision from '@/components/claims/ReviewDecision.vue';
import LiveBanner from '@/components/live/LiveBanner.vue';
import TagChips from '@/components/tags/TagChips.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import Icon from '@/components/ui/Icon.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api, conflictCodes } from '@/lib/api';
import { errorMessage, plural } from '@/lib/format';
import { mayWrite, useIncident } from '@/lib/shared';
import * as states from '@/lib/states';
import { highlightClass } from '@/lib/tags';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ queue: App.Data.ReviewQueueData; filter: string; filter_error: string | null }>();

const incident = useIncident();
const code = computed(() => incident.value.code);
const canDecide = computed(() => mayWrite(incident.value));
const base = computed(() => `/api/incidents/${code.value}/review`);

const query = new URLSearchParams(window.location.search);
const draft = ref(props.filter);
const kind = ref('');
const agent = ref('');
const importCode = ref(query.get('import') ?? '');
const active = ref<string | null>(query.get('select'));
const picked = ref<string[]>([]);
const refusal = ref<{ message: string; fix: string | null } | null>(null);
const busy = ref(false);

const kindOptions = computed(() => reviewKinds.map((k) => ({ value: k, label: `${kindLabel[k]} ${props.queue.counts[k]}` })));
const agentOptions = computed(() => props.queue.agents.map((a) => ({ value: a.name, label: `${a.name} ${a.count}` })));
const importOptions = computed(() => props.queue.imports.map((i) => ({ value: i.import_code, label: `${i.import_code} (${i.count})` })));

const rows = computed(() =>
    props.queue.items.filter(
        (c) => (kind.value === '' || c.kind === kind.value) && (agent.value === '' || c.author === agent.value) && (importCode.value === '' || c.import_code === importCode.value),
    ),
);
const byAgent = computed(() => props.queue.agents.map((a) => `${a.count} from ${a.name}`).join(', '));
const selected = computed(() => picked.value.filter((c) => rows.value.some((r) => r.code === c)));
const allPicked = computed(() => rows.value.length > 0 && rows.value.every((r) => picked.value.includes(r.code)));

function search(): void {
    const text = draft.value.trim();
    router.get(`/incidents/${code.value}/review`, text === '' ? {} : { filter: text }, { preserveScroll: true, preserveState: true, only: ['queue', 'filter', 'filter_error'] });
}

function toggle(claim: string): void {
    picked.value = picked.value.includes(claim) ? picked.value.filter((c) => c !== claim) : [...picked.value, claim];
}

function toggleAll(): void {
    picked.value = allPicked.value ? [] : rows.value.map((r) => r.code);
}

function reload(): void {
    router.reload({ only: ['queue', 'incident'] });
}

async function acceptSelected(): Promise<void> {
    refusal.value = null;
    busy.value = true;
    const codes = [...selected.value];
    try {
        await api.post(`${base.value}/accept`, { codes });
        toast(`${plural(codes.length, 'claim')} accepted.`);
        picked.value = [];
        reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 409) {
            refusal.value = { message: error.message, fix: await blocker(conflictCodes(error)) };
        } else {
            toast(errorMessage(error), 'bad');
        }
    } finally {
        busy.value = false;
    }
}

/** The proposed claim, still in the queue, that holds the first weak claim back; accepting it first is the fix. */
async function blocker(codes: string[]): Promise<string | null> {
    const weak = codes[0];
    if (weak === undefined) {
        return null;
    }
    try {
        const detail = await api.get<App.Data.ReviewDetailData>(`${base.value}/${weak}`);
        const inQueue = new Set(props.queue.items.map((c) => c.code));
        for (const problem of detail.support_detail?.problems ?? []) {
            const last = problem.path[problem.path.length - 1];
            if (problem.kind === 'proposed' && last !== undefined && inQueue.has(last)) {
                return last;
            }
        }
    } catch {
        return null;
    }
    return null;
}

function selectFix(fix: string): void {
    if (!picked.value.includes(fix)) {
        picked.value = [...picked.value, fix];
    }
    active.value = fix;
}

function decided(claim: string): void {
    picked.value = picked.value.filter((c) => c !== claim);
    reload();
}
</script>

<template>
    <div class="main--split">
        <div>
            <PageHeader title="Review queue">
                <template #meta>
                    <span>{{ incident.code }} {{ incident.title }}</span>
                    <span>{{ plural(queue.counts.all, 'proposed claim') }}<template v-if="byAgent">, {{ byAgent }}</template></span>
                </template>
            </PageHeader>

        <LiveBanner />

            <Alert v-if="refusal" tone="bad" icon="s-refuted" role="alert" class="mb-16">
                <p><b>Nothing was accepted.</b> {{ refusal.message }} Accepting is all or none, so the rest are still proposed.</p>
                <template v-if="refusal.fix" #action><Btn size="sm" @click="selectFix(refusal.fix)">Select {{ refusal.fix }}</Btn></template>
            </Alert>

            <form class="toolbar" @submit.prevent="search">
                <label class="input-icon search">
                    <Icon name="search" />
                    <input v-model="draft" class="input" type="search" placeholder="Search, or field:value (kind:finding, agent:agent, tag:x, import:IM-001)" aria-label="Filter the review queue" />
                </label>
                <Btn size="sm" type="submit">Filter</Btn>
            </form>
            <p v-if="filter_error" class="small mb-12" role="alert" style="color: var(--danger, #b42318)">{{ filter_error }}</p>
            <div class="toolbar" role="toolbar" aria-label="Filter the queue">
                <ChipSelect v-model="kind" label="Kind" :options="kindOptions" any-label="any" />
                <ChipSelect v-model="agent" label="Agent" :options="agentOptions" any-label="any" />
                <FilterChip v-if="importCode !== ''" :label="`Import: ${importCode}`" @remove="importCode = ''" />
                <ChipSelect v-else-if="importOptions.length > 0" v-model="importCode" label="Import" :options="importOptions" any-label="any" />
            </div>

            <div class="table-wrap">
                <div v-if="selected.length > 0" class="row review-selected">
                    <span class="grow small"><b>{{ selected.length }} selected</b> · <button class="link-btn" type="button" @click="picked = []">Clear selection</button></span>
                    <Btn variant="primary" icon="check" :disabled="busy" @click="acceptSelected">Accept {{ plural(selected.length, 'claim') }}</Btn>
                </div>
                <table class="table">
                    <caption class="sr">Proposed claims in {{ incident.code }}</caption>
                    <thead>
                        <tr>
                            <th v-if="canDecide" scope="col" class="check"><input type="checkbox" aria-label="Select all claims" :checked="allPicked" @change="toggleAll" /></th>
                            <th scope="col">Claim</th><th scope="col">Summary</th><th scope="col">Author</th><th scope="col">Support</th><th scope="col" class="num">Decision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in rows" :key="c.code" :class="[highlightClass(c.tags), { 'is-selected': active === c.code }]" :aria-current="active === c.code ? 'true' : undefined">
                            <td v-if="canDecide" class="check"><input type="checkbox" :aria-label="`Select ${c.code}`" :checked="picked.includes(c.code)" @change="toggle(c.code)" /></td>
                            <td><Code :code="c.code" :incident="code" /><span class="sub">{{ kindLabel[c.kind] }}</span></td>
                            <td class="wrap">{{ c.claim }}<span v-if="c.import_code" class="sub">Import {{ c.import_code }}</span><TagChips :tags="c.tags" /></td>
                            <td><Author :username="c.author" /></td>
                            <td><StateBadge :table="states.supportState" v-if="c.support !== null" :state="c.support" /><span v-else class="muted small">Not needed</span></td>
                            <td class="num"><Btn size="sm" :aria-label="`Review ${c.code}`" @click="active = c.code">Review</Btn></td>
                        </tr>
                        <tr v-if="rows.length === 0">
                            <td :colspan="canDecide ? 6 : 5"><EmptyState title="Nothing to review" icon="review">Claims Agents propose, and Imports that need a person, wait here.</EmptyState></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="small muted mt-12">Agents' claims start Proposed. Accepting needs the claim Supported (Observations excepted); Reviewers are Analysts and Leads who are people.</p>
        </div>

        <ReviewDecision :incident="code" :claim="active" :can-decide="canDecide" @decided="decided" />
    </div>
</template>
