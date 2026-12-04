<script setup lang="ts">
import MarkingBadge from './MarkingBadge.vue';

defineProps<{ tlp: string; pap?: string | undefined; inheritedFrom?: string | undefined }>();
</script>

<template>
    <span class="markings">
        <MarkingBadge kind="TLP" :value="tlp" :inherited-from="inheritedFrom" />
        <MarkingBadge v-if="pap !== undefined" kind="PAP" :value="pap" :inherited-from="inheritedFrom" />
    </span>
</template>
