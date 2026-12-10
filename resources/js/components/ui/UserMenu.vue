<script setup lang="ts">
import { computed } from 'vue';
import { signOut } from '@/lib/session';
import { theme, toggleTheme } from '@/lib/theme';
import Avatar from './Avatar.vue';
import Menu from './Menu.vue';

defineProps<{ user: App.Data.PrincipalData; roleLabel?: string }>();

const items = computed(() => [
    { label: 'User settings', href: '/account' },
    { label: theme.value === 'dark' ? 'Switch to light theme' : 'Switch to dark theme', onSelect: toggleTheme },
    { label: 'Sign out', onSelect: () => void signOut() },
]);
</script>

<template>
    <Menu class="top-user-menu" :items="items" :label="`${[user.display_name, roleLabel].filter(Boolean).join(' ')}, account menu`" trigger-class="top-user" align="end">
        <template #trigger>
            <Avatar :username="user.username" :src="user.avatar_url" />
            <span>{{ user.display_name }}<small v-if="roleLabel">{{ roleLabel }}</small></span>
        </template>
        <template #header>
            <strong>{{ user.display_name }}</strong>
            <span v-if="user.display_name !== user.username">{{ user.username }}</span>
        </template>
    </Menu>
</template>
