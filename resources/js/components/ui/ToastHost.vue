<script setup lang="ts">
import Icon from './Icon.vue';
import { dismiss, toasts } from './toast';
</script>

<template>
    <div style="position: fixed; right: 16px; bottom: 16px; z-index: 40; display: flex; flex-direction: column; gap: 8px" role="status" aria-live="polite">
        <div v-for="message in toasts" :key="message.id" class="toast" style="position: static">
            <Icon :name="message.tone === 'bad' ? 's-refuted' : message.tone === 'ok' ? 'check' : 'info'" />
            <span>{{ message.text }}</span>
            <button class="btn btn--ghost btn--icon btn--sm" type="button" aria-label="Dismiss" @click="dismiss(message.id)"><Icon name="x" size="sm" /></button>
        </div>
    </div>
</template>
