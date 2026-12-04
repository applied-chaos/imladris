<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ChipSelect from '@/components/claims/ChipSelect.vue';
import { codesIn, kindLabel } from '@/components/claims/claims';
import ReviewDecision from '@/components/claims/ReviewDecision.vue';
import LiveSlot from '@/components/incidents/LiveSlot.vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import FilterChip from '@/components/ui/FilterChip.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { toast } from '@/components/ui/toast';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { plural } from '@/lib/format';
import * as states from '@/lib/states';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ queue: App.Data.ReviewQueueData }>();

const shell = usePage();
const incident = computed(() => (shell.props.incident as App.Data.IncidentContextData).incident);
const code = computed(() => incident.value.code);
const canDecide = computed(() => incident.value.your_role !== 'viewer');
const base = computed(() => `/api/incidents/${code.value}/review`);

const query = new URLSearchParams(window.location.search);
const kind = ref('');
const agent = ref('');
const importCode = ref(query.get('import') ?? '');
const active = ref<string | null>(query.get('select'));
const picked = ref<string[]>([]);
const refusal = ref<{ message: string; fix: string | null } | null>(null);
const busy = ref(false);

const kinds: { value: App.Review.ReviewKind; label: string; key: keyof App.Data.ReviewCountsData }[] = [
    { value: 'finding', label: 'Finding', key: 'finding' },
    { value: 'relationship', label: 'Relationship', key: 'relationship' },
    { value: 'verdict', label: 'Verdict', key: 'verdict' },
    { value: 'reference_link', label: 'Reference Link', key: 'reference_link' },
    { value: 'observation', label: 'Observation', key: 'observation' },
    { value: 'event', label: 'Event', key: 'event' },
    { value: 'clock_skew', label: 'Clock Skew', key: 'clock_skew' },
];
const kindOptions = computed(() => kinds.map((k) => ({ value: k.value, label: `${k.label} ${props.queue.counts[k.key]}` })));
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
            refusal.value = { message: error.message, fix: await blocker(error.message) };
        } else {
            toast(error instanceof Error ? error.message : 'Nothing was accepted.', 'bad');
        }
    } finally {
        busy.value = false;
    }
}

/** The proposed claim, still in the queue, that holds the first weak claim back; accepting it first is the fix. */
async function blocker(message: string): Promise<string | null> {
    const weak = codesIn(message)[0];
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

        <LiveSlot />

            <Alert v-if="refusal" tone="bad" icon="s-refuted" role="alert" style="margin-bottom: 16px">
                <p><b>Nothing was accepted.</b> {{ refusal.message }} Accepting is all or none, so the rest are still proposed.</p>
                <template v-if="refusal.fix" #action><Btn size="sm" @click="selectFix(refusal.fix)">Select {{ refusal.fix }}</Btn></template>
            </Alert>

            <div class="toolbar" role="toolbar" aria-label="Filter the queue">
                <ChipSelect v-model="kind" label="Kind" :options="kindOptions" any-label="any" />
                <ChipSelect v-model="agent" label="Agent" :options="agentOptions" any-label="any" />
                <FilterChip v-if="importCode !== ''" :label="`Import: ${importCode}`" @remove="importCode = ''" />
                <ChipSelect v-else-if="importOptions.length > 0" v-model="importCode" label="Import" :options="importOptions" any-label="any" />
            </div>

            <div class="table-wrap">
                <div v-if="selected.length > 0" class="row" style="padding: 10px 12px; border-bottom: 1px solid var(--line); background: var(--accent-soft)">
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
                        <tr v-for="c in rows" :key="c.code" :class="{ 'is-selected': active === c.code }">
                            <td v-if="canDecide" class="check"><input type="checkbox" :aria-label="`Select ${c.code}`" :checked="picked.includes(c.code)" @change="toggle(c.code)" /></td>
                            <td><Code :code="c.code" :incident="code" /><span class="sub">{{ kindLabel[c.kind] }}</span></td>
                            <td class="wrap">{{ c.claim }}<span v-if="c.import_code" class="sub">Import {{ c.import_code }}</span></td>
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
            <p class="small muted" style="margin-top: 12px">Agents' claims start Proposed. Accepting needs the claim Supported (Observations excepted); Reviewers are Analysts and Leads who are people.</p>
        </div>

        <ReviewDecision :incident="code" :claim="active" :can-decide="canDecide" @decided="decided" />
    </div>
</template>
