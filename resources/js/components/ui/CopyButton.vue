<script setup lang="ts">
import { ref } from 'vue';
import Icon from './Icon.vue';

const props = defineProps<{ text: string }>();
const copied = ref(false);

async function copy(): Promise<void> {
    await navigator.clipboard.writeText(props.text);
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 2000);
}
</script>

<template>
    <button class="btn btn--sm" type="button" @click="copy"><Icon name="copy" />{{ copied ? 'Copied' : 'Copy' }}<span class="sr" role="status">{{ copied ? 'Copied to clipboard' : '' }}</span></button>
</template>
