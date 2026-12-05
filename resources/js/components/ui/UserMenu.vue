<script setup lang="ts">
import { signOut } from '@/lib/session';
import Avatar from './Avatar.vue';
import Menu from './Menu.vue';

/** The top bar's account menu: who you are, User settings, Sign out. */
defineProps<{ user: App.Data.PrincipalData; roleLabel?: string }>();

const items = [
    { label: 'User settings', href: '/account' },
    { label: 'Sign out', onSelect: () => void signOut() },
];
</script>

<template>
    <Menu class="top-user-menu" :items="items" label="User menu" trigger-class="top-user" align="end">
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
