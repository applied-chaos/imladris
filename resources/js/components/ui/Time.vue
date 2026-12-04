<script setup lang="ts">
import { computed } from 'vue';
import { formatUtc } from '@/lib/format';

const props = defineProps<{ at: string; suffix?: boolean }>();
const text = computed(() => formatUtc(props.at));
</script>

<template>
    <time class="time" :datetime="at">{{ text }}<template v-if="suffix"> UTC</template></time>
</template>
