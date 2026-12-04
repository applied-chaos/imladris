<script setup lang="ts">
import { computed } from 'vue';
import { formatBytes } from '@/lib/format';
import Btn from './Btn.vue';
import Icon from './Icon.vue';
import { stageLabel, type UploadStage, waiting } from './uploadStage';

const props = defineProps<{
    name: string;
    size: number;
    /** Bytes sent so far; values past `size` (form framing) are clamped. */
    loaded?: number;
    stage: UploadStage;
    /** The server's message on failure, or a note on the result. */
    message?: string | undefined;
    /** Only while bytes are still leaving the browser. */
    cancellable?: boolean;
}>();
defineEmits<{ cancel: [] }>();

const sent = computed(() => Math.min(props.loaded ?? 0, props.size));
const percent = computed(() => {
    if (props.stage === 'done') return 100;
    return props.size === 0 ? 0 : Math.floor((sent.value / props.size) * 100);
});
const indeterminate = computed(() => waiting(props.stage));
const showBar = computed(() => props.stage !== 'ready');
const icon = computed(() => (props.stage === 'done' ? 'check' : props.stage === 'failed' ? 'alert' : 'upload'));
</script>

<template>
    <div class="upload" :class="`upload--${stage}`">
        <div class="row row--wrap">
            <Icon :name="icon" />
            <b class="upload-name">{{ name }}</b>
            <span class="muted small">{{ formatBytes(size) }}</span>
            <span class="grow"></span>
            <span class="small upload-stage" role="status" aria-live="polite">{{ stageLabel[stage] }}</span>
            <Btn v-if="cancellable && stage === 'uploading'" size="sm" @click="$emit('cancel')">Cancel</Btn>
        </div>
        <template v-if="showBar">
            <div
                class="progress"
                :class="{ 'progress--busy': indeterminate }"
                role="progressbar"
                :aria-label="`Upload of ${name}`"
                :aria-valuenow="indeterminate ? undefined : percent"
                aria-valuemin="0"
                aria-valuemax="100"
                :aria-valuetext="indeterminate ? stageLabel[stage] : `${percent}%`"
            ><i :style="{ width: indeterminate ? '100%' : `${percent}%` }"></i></div>
            <p v-if="stage === 'uploading' || stage === 'failed'" class="small muted">{{ formatBytes(sent) }} of {{ formatBytes(size) }}, {{ percent }}%</p>
        </template>
        <p v-if="message" class="small" :class="{ 'text-bad': stage === 'failed' }">{{ message }}</p>
    </div>
</template>
