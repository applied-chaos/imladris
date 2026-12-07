<script setup lang="ts">
import MarkingBadge from '@/components/ui/MarkingBadge.vue';

/** A record's TLP and PAP: solid when the record carries its own, outlined while it follows the Incident default. `ownOnly` (lists) hides the inherited ones. */
defineProps<{ tlp: string; pap: string; tlpInherited: boolean; papInherited: boolean; incident: string; ownOnly?: boolean }>();
</script>

<template>
    <span class="markings">
        <MarkingBadge v-if="!ownOnly || !tlpInherited" kind="TLP" :value="tlp" :inherited-from="tlpInherited ? incident : undefined" />
        <MarkingBadge v-if="!ownOnly || !papInherited" kind="PAP" :value="pap" :inherited-from="papInherited ? incident : undefined" />
    </span>
</template>
