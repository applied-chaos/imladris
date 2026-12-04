<script setup lang="ts">
import LiveBanner from '@/components/live/LiveBanner.vue';

/** Where a page puts its live-update banner; pass `show` to refresh something other than the page props. */
defineProps<{ show?: (() => void | Promise<void>) | undefined }>();
</script>

<template>
    <LiveBanner :show="show" />
</template>
