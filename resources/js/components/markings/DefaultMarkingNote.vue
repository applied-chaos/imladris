<script setup lang="ts">
import { useIncident } from '@/lib/shared';

const incident = useIncident();
</script>

<template>
    <span class="small muted default-note"><span class="mono">TLP:{{ incident.default_tlp }} / PAP:{{ incident.default_pap }}</span> unless marked</span>
</template>

<style scoped>
.default-note {
    margin-inline-start: 8px;
}
</style>
