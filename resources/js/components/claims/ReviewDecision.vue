<script setup lang="ts">
import { ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import Panel from '@/components/ui/Panel.vue';
import ReviewStateBadge from '@/components/ui/ReviewStateBadge.vue';
import StanceBadge from '@/components/ui/StanceBadge.vue';
import SupportBadge from '@/components/ui/SupportBadge.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import { ApiError, api } from '@/lib/api';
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
const base = (): string => `/api/incidents/${props.incident}/review`;

watch(
    () => props.claim,
    async (claim) => {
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
            failure.value = error instanceof Error ? error.message : 'The claim could not be loaded.';
        }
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
                    <ReviewStateBadge :state="detail.review_state" />
                </template>
                <p>{{ detail.claim }}</p>
                <dl class="dl" style="margin-top: 12px">
                    <dt>Support</dt>
                    <dd><SupportBadge v-if="detail.support !== null" :state="detail.support" /><span v-else class="muted">Not needed for Observations</span></dd>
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
                            <StanceBadge :state="c.stance" square />
                            <Code :code="c.code" :incident="incident" />
                        </div>
                        <p class="small muted" style="margin-top: 4px">{{ kindLabel[c.kind] }}: {{ c.label }}<template v-if="c.locator">, {{ c.locator }}</template></p>
                        <p v-if="c.excerpt" class="small mono muted">{{ c.excerpt }}</p>
                    </div>
                    <p v-if="detail.citations.length === 0" class="small muted">No Citations.</p>
                    <Alert v-if="detail.support_detail && !detail.support_detail.supported" tone="warn" icon="s-unsupported">
                        <p v-for="(problem, index) in detail.support_detail.problems" :key="index">{{ problem.detail.charAt(0).toUpperCase() + problem.detail.slice(1) }}.</p>
                        <p v-if="detail.support_detail.problems.length === 0">Not Supported, so {{ detail.code }} cannot be accepted yet.</p>
                    </Alert>
                    <p v-if="detail.relied_on_by.length > 0" class="small">Relied on by {{ detail.relied_on_by.map((r) => r.code).join(', ') }}.</p>
                </div>
            </Panel>
            <Panel v-if="canDecide" title="Decide">
                <div class="field">
                    <label class="label" for="reason">Reason <span class="opt">(required to reject)</span></label>
                    <textarea id="reason" v-model="reason" class="textarea" :aria-invalid="reasonError !== undefined" aria-describedby="reason-d" placeholder="Say what is wrong so the Agent or Author can fix it" />
                    <span v-if="reasonError" id="reason-d" class="error-text">{{ reasonError }}</span>
                    <span v-else id="reason-d" class="hint">Recorded with your name in the audit log.</span>
                </div>
                <p v-if="failure" class="error-text" role="alert" style="margin-top: 8px">{{ failure }}</p>
                <template #foot>
                    <Btn variant="danger-outline" icon="s-rejected" :disabled="busy || detail.review_state === 'rejected'" @click="decide('reject')">Reject claim</Btn>
                    <Btn icon="s-accepted" :disabled="busy || detail.review_state === 'accepted'" @click="decide('accept')">Accept claim</Btn>
                </template>
            </Panel>
        </template>
    </aside>
</template>
