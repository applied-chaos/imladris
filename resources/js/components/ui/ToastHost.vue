<script setup lang="ts">
import Icon from './Icon.vue';
import { dismiss, toasts } from './toast';
</script>

<template>
    <div class="toasts">
        <div v-for="message in toasts" :key="message.id" class="toast">
            <Icon :name="message.tone === 'bad' ? 's-refuted' : message.tone === 'ok' ? 'check' : 'info'" />
            <span>{{ message.text }}</span>
            <button class="btn btn--ghost btn--icon btn--sm" type="button" aria-label="Dismiss" @click="dismiss(message.id)"><Icon name="x" size="sm" /></button>
        </div>
    </div>
</template>
