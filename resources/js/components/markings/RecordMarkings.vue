<script setup lang="ts">
import MarkingBadge from '@/components/ui/MarkingBadge.vue';

/** A record's TLP and PAP: solid when the record carries its own, outlined while it follows the Incident default. */
defineProps<{ tlp: string; pap: string; tlpInherited: boolean; papInherited: boolean; incident: string }>();
</script>

<template>
    <span class="markings">
        <MarkingBadge kind="TLP" :value="tlp" :inherited-from="tlpInherited ? incident : undefined" />
        <MarkingBadge kind="PAP" :value="pap" :inherited-from="papInherited ? incident : undefined" />
    </span>
</template>
