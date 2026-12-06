<script setup lang="ts">
import { emptySelection, pageSelected, type Selection } from '@/lib/bulk';

defineProps<{ selection: Selection; codes: readonly string[] }>();
const emit = defineEmits<{ 'update:selection': [selection: Selection] }>();
</script>

<template>
    <p v-if="pageSelected(selection, codes)" class="small mb-12">
        All {{ codes.length }} selected.
        <button class="link-btn" type="button" @click="emit('update:selection', emptySelection)">Clear selection</button>
    </p>
</template>
