<script setup lang="ts">
import EmptyState from '@/components/ui/EmptyState.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { useAuth } from '@/lib/shared';

defineOptions({ layout: GlobalLayout });

const user = useAuth();
</script>

<template>
    <PageHeader title="Home" />
    <EmptyState :title="`Welcome, ${user.display_name}`">There is nothing here yet.</EmptyState>
</template>
