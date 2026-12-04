<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, inject } from 'vue';
import Btn from '@/components/ui/Btn.vue';
import { liveKey, summarise } from '@/lib/live';

/**
 * The "N changes since you opened this page" banner (SCR-INC-OVERVIEW, SCR-TIMELINE). Renders nothing when there are
 * no pending changes or no IncidentLayout above it. `show` replaces the default of reloading the page's props.
 */
const props = defineProps<{ show?: (() => void | Promise<void>) | undefined }>();

const feed = inject(liveKey, null);
const entries = computed(() => feed?.pending.value ?? []);

async function refresh(): Promise<void> {
    if (props.show !== undefined) {
        await props.show();
    } else {
        await new Promise<void>((resolve) => router.reload({ onFinish: () => resolve() }));
    }
    feed?.acknowledge();
}
</script>

<template>
    <div v-if="entries.length > 0" class="live-banner" role="status">
        <span class="live-dot"></span>
        <span class="grow">{{ summarise(entries) }}</span>
        <Btn size="sm" @click="refresh">Show changes</Btn>
    </div>
</template>
