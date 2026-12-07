<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api } from '@/lib/api';
import { capitalise, errorMessage } from '@/lib/format';
import * as states from '@/lib/states';
import ConfidenceBar from './ConfidenceBar.vue';
import { kindLabel } from './claims';

/** The aside of the review queue: one claim with its Citations and the accept or reject controls. */
const props = defineProps<{ incident: string; claim: string | null; canDecide: boolean }>();
const emit = defineEmits<{ decided: [claim: string] }>();

const detail = ref<App.Data.ReviewDetailData | null>(null);
const failure = ref<string | null>(null);
const reason = ref('');
const reasonError = ref<string | undefined>();
const busy = ref(false);
const reasonField = ref<HTMLTextAreaElement | null>(null);
const base = (): string => `/api/incidents/${props.incident}/review`;

async function load(claim: string | null): Promise<void> {
    detail.value = null;
    failure.value = null;
    reason.value = '';
    reasonError.value = undefined;
    if (claim === null) {
        return;
    }
    try {
        detail.value = await api.get<App.Data.ReviewDetailData>(`${base()}/${claim}`);
    } catch (error) {
        failure.value = errorMessage(error);
    }
}
let loading: Promise<void> = Promise.resolve();
watch(
    () => props.claim,
    (claim) => {
        loading = load(claim);
    },
    { immediate: true },
);

async function decide(verb: 'accept' | 'reject'): Promise<void> {
    const current = detail.value;
    if (current === null) {
        return;
    }
    reasonError.value = undefined;
    failure.value = null;
    if (verb === 'reject' && reason.value.trim() === '') {
        reasonError.value = 'A reason is required to reject a claim.';
        return;
    }
    busy.value = true;
    try {
        detail.value = await api.post<App.Data.ReviewDetailData>(`${base()}/${current.code}/${verb}`, { reason: reason.value });
        toast(`${current.code} ${verb === 'accept' ? 'accepted' : 'rejected'}.`);
        emit('decided', current.code);
    } catch (error) {
        failure.value = error instanceof ApiError ? error.message : 'The decision was not recorded.';
    } finally {
        busy.value = false;
    }
}
/** Keyboard `a`: accept once the claim has loaded, as the Accept button would. */
async function accept(): Promise<void> {
    await loading;
    if (props.canDecide && !busy.value && detail.value !== null && detail.value.review_state !== 'accepted') {
        await decide('accept');
    }
}

/** Keyboard `r`: never rejects; it takes you to the reason, which the Reject button requires. */
async function startReject(): Promise<void> {
    await loading;
    await nextTick();
    reasonField.value?.focus();
}

defineExpose({ accept, startReject });
</script>

<template>
    <aside class="aside" aria-label="Selected claim">
        <Panel v-if="detail === null">
            <p v-if="failure" class="error-text" role="alert">{{ failure }}</p>
            <p v-else class="muted small">Choose Review on a claim to see its Citations and decide.</p>
        </Panel>
        <template v-else>
            <Panel>
                <template #head>
                    <h2><Code :code="detail.code" :incident="incident" /> {{ kindLabel[detail.kind] }}</h2>
                    <StateBadge :table="states.reviewState" :state="detail.review_state" />
                </template>
                <p>{{ detail.claim }}</p>
                <dl class="dl mt-12">
                    <dt>Support</dt>
                    <dd><StateBadge :table="states.supportState" v-if="detail.support !== null" :state="detail.support" /><span v-else class="muted">Not needed for Observations</span></dd>
                    <dt>Author</dt>
                    <dd><Author :username="detail.author" /><span v-if="detail.author_issuer" class="small muted"> token by {{ detail.author_issuer }}</span></dd>
                    <dt>Confidence</dt><dd><ConfidenceBar :value="detail.confidence" /></dd>
                    <dt>Import</dt><dd><template v-if="detail.import_code">{{ detail.import_code }}</template><span v-else class="muted">None</span></dd>
                    <dt>Proposed</dt><dd><Time :at="detail.proposed_at" suffix /></dd>
                    <template v-if="detail.reviewed_by">
                        <dt>Last decision</dt>
                        <dd>{{ detail.reviewed_by }} <Time v-if="detail.reviewed_at" :at="detail.reviewed_at" /><span v-if="detail.reason" class="sub">{{ detail.reason }}</span></dd>
                    </template>
                </dl>
            </Panel>
            <Panel title="Citations" :count="detail.citations.length">
                <div class="stack">
                    <div v-for="(c, index) in detail.citations" :key="index">
                        <div class="row">
                            <StateBadge :table="states.stance" :state="c.stance" square />
                            <Code :code="c.code" :incident="incident" />
                        </div>
                        <p class="small muted mt-4">{{ kindLabel[c.kind] }}: {{ c.label }}<template v-if="c.locator">, {{ c.locator }}</template></p>
                        <p v-if="c.excerpt" class="small mono muted">{{ c.excerpt }}</p>
                    </div>
                    <p v-if="detail.citations.length === 0" class="small muted">No Citations.</p>
                    <Alert v-if="detail.support_detail && !detail.support_detail.supported" tone="warn" icon="s-unsupported">
                        <p v-for="(problem, index) in detail.support_detail.problems" :key="index">{{ capitalise(problem.detail) }}.</p>
                        <p v-if="detail.support_detail.problems.length === 0">Not Supported, so {{ detail.code }} cannot be accepted yet.</p>
                    </Alert>
                    <p v-if="detail.relied_on_by.length > 0" class="small">Relied on by {{ detail.relied_on_by.map((r) => r.code).join(', ') }}.</p>
                </div>
            </Panel>
            <Panel v-if="canDecide" title="Decide">
                <div class="field">
                    <label class="label" for="reason">Reason <span class="opt">(required to reject)</span></label>
                    <textarea id="reason" ref="reasonField" v-model="reason" class="textarea" :aria-invalid="reasonError !== undefined" aria-describedby="reason-d" placeholder="Say what is wrong so the Agent or Author can fix it" />
                    <span v-if="reasonError" id="reason-d" class="error-text">{{ reasonError }}</span>
                    <span v-else id="reason-d" class="hint">Recorded with your name in the audit log.</span>
                </div>
                <p v-if="failure" class="error-text mt-8" role="alert">{{ failure }}</p>
                <template #foot>
                    <Btn variant="danger-outline" icon="s-rejected" :disabled="busy || detail.review_state === 'rejected'" @click="decide('reject')">Reject claim</Btn>
                    <Btn icon="s-accepted" :disabled="busy || detail.review_state === 'accepted'" @click="decide('accept')">Accept claim</Btn>
                </template>
            </Panel>
        </template>
    </aside>
</template>
