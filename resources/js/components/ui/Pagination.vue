<script setup lang="ts">
import Btn from './Btn.vue';

defineProps<{ offset: number; limit: number; total: number }>();
defineEmits<{ page: [offset: number] }>();
</script>

<template>
    <nav class="row" aria-label="Pagination">
        <span class="small muted grow">{{ total === 0 ? 0 : offset + 1 }} to {{ Math.min(offset + limit, total) }} of {{ total }}</span>
        <Btn size="sm" icon="arrow-left" :disabled="offset === 0" @click="$emit('page', Math.max(0, offset - limit))">Previous</Btn>
        <Btn size="sm" icon="arrow-right" :disabled="offset + limit >= total" @click="$emit('page', offset + limit)">Next</Btn>
    </nav>
</template>
