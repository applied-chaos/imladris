<script setup lang="ts">
defineProps<{ title?: string; count?: number; bare?: boolean }>();
</script>

<template>
    <section class="panel">
        <div v-if="title || $slots.head" class="panel-head">
            <h2 v-if="title">{{ title }}</h2>
            <span v-if="count !== undefined" class="count">{{ count }}</span>
            <slot name="head" />
        </div>
        <div v-if="bare" class="panel-flush"><slot /></div>
        <div v-else class="panel-body"><slot /></div>
        <div v-if="$slots.foot" class="panel-foot"><slot name="foot" /></div>
    </section>
</template>
