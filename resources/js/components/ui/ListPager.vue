<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Pagination from './Pagination.vue';

/** Any list page Data with server paging: `total` matching rows, this page from `offset`, `limit` per page. */
export type ListPage = { total: number; offset: number; limit: number };

defineProps<{ page: ListPage }>();

function open(offset: number): void {
    const query = new URLSearchParams(window.location.search);
    query.delete('offset');
    if (offset > 0) {
        query.set('offset', String(offset));
    }
    router.get(window.location.pathname, Object.fromEntries(query), { preserveState: true });
}
</script>

<template>
    <div class="mt-12">
        <Pagination :offset="page.offset" :limit="page.limit" :total="page.total" @page="open" />
    </div>
</template>
