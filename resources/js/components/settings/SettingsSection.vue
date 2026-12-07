<script setup lang="ts">
defineProps<{ title: string; id?: string }>();
</script>

<template>
    <section class="settings-section" :aria-labelledby="id === undefined ? undefined : `${id}-title`">
        <div class="settings-section-head">
            <div class="grow">
                <h2 :id="id === undefined ? undefined : `${id}-title`">{{ title }}</h2>
                <p v-if="$slots.summary" class="settings-summary"><slot name="summary" /></p>
            </div>
            <div v-if="$slots.actions" class="row"><slot name="actions" /></div>
        </div>
        <slot />
    </section>
</template>

<style scoped>
.settings-section {
    max-width: var(--settings-w);
}
.settings-section :deep(p) {
    max-width: 70ch;
}
.settings-section + .settings-section {
    margin-top: 40px;
}
.settings-section-head {
    display: flex;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 16px;
}
h2 {
    font-size: var(--t-lg);
    font-weight: 600;
}
.settings-summary {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px 12px;
    margin: 4px 0 0;
    max-width: 70ch;
    font-size: var(--t-sm);
    color: var(--text-2);
}
</style>
