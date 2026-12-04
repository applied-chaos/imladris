<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Icon from './Icon.vue';
import type { IconId } from './icons';

defineProps<{ label: string; value: number | string; note?: string | undefined; icon?: IconId | undefined; href?: string | undefined }>();
</script>

<template>
    <component :is="href ? Link : 'div'" class="stat" :href="href">
        <span class="label"><Icon v-if="icon" :name="icon" />{{ label }}</span>
        <span class="value">{{ value }}</span>
        <span v-if="note" class="note">{{ note }}</span>
    </component>
</template>
