<script setup lang="ts">
import { computed } from 'vue';
import { formatDate, formatUtc } from '@/lib/format';

const props = defineProps<{ at: string; suffix?: boolean; date?: boolean }>();
const text = computed(() => (props.date ? formatDate(props.at) : formatUtc(props.at)));
</script>

<template>
    <time class="time" :datetime="at">{{ text }}<template v-if="suffix && !date"> UTC</template></time>
</template>
