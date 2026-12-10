<script setup lang="ts">
import { ref } from 'vue';
import Btn from './Btn.vue';
import Icon from './Icon.vue';
import type { IconId } from './icons';

/** One line of page guidance; dismissing it is remembered in this browser under `imladris:explainer:<id>`. */
const props = defineProps<{ id: string; icon?: IconId }>();

const key = `imladris:explainer:${props.id}`;

function stored(): boolean {
    try {
        return localStorage.getItem(key) === 'dismissed';
    } catch {
        return false;
    }
}

const dismissed = ref(stored());

function dismiss(): void {
    dismissed.value = true;
    try {
        localStorage.setItem(key, 'dismissed');
    } catch {
        // Blocked storage: hidden until the next visit only.
    }
}
</script>

<template>
    <div v-if="!dismissed" class="alert alert--info explainer" role="note">
        <Icon :name="props.icon ?? 'info'" />
        <p class="grow"><slot /></p>
        <Btn variant="ghost" size="sm" icon="x" icon-only aria-label="Dismiss this note" title="Dismiss" @click="dismiss" />
    </div>
</template>

<style scoped>
.explainer {
    align-items: center;
    padding: 6px 8px 6px 16px;
    margin-bottom: 16px;
}
.explainer > .icon {
    margin-top: 0;
}
.explainer p {
    margin: 0;
    max-width: 70ch;
}
.explainer .btn {
    margin-left: auto;
    color: inherit;
}
</style>
