<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import ToastHost from '@/components/ui/ToastHost.vue';
import { initials } from '@/lib/format';
import { topNav } from '@/lib/nav';
import { toggleTheme } from '@/lib/theme';

/** The shell: skip link, top bar, optional `side` slot (Incident navigation) and `<main>`. `global` drops the side column. */
const props = defineProps<{ global?: boolean; narrow?: boolean; split?: boolean }>();

const page = usePage();
const user = computed(() => (page.props.auth as { user: App.Data.PrincipalData | null }).user);
const incident = computed(() => page.props.incident as App.Data.IncidentContextData | null);
const items = computed(() => topNav.filter((item) => item.enabled && (!item.adminOnly || user.value?.is_admin === true)));
const roleLabel = computed(() => (incident.value ? roleName(incident.value.incident.your_role) : user.value?.is_admin ? 'Admin' : ''));

function roleName(role: string): string {
    return role.charAt(0).toUpperCase() + role.slice(1);
}

function current(href: string): boolean {
    const path = page.url.split('?')[0] ?? '';
    return path === href || path.startsWith(`${href}/`);
}

if (typeof document !== 'undefined') {
    document.addEventListener('keydown', (event) => {
        const target = event.target;
        const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
        if (event.key === '/' && !typing && !event.metaKey && !event.ctrlKey) {
            event.preventDefault();
            document.querySelector<HTMLInputElement>('.top-search input')?.focus();
        }
    });
}
</script>

<template>
    <div class="app" :class="{ 'app--global': props.global }">
        <a class="skip-link" href="#main">Skip to main content</a>
        <header class="topbar">
            <Link class="brand" href="/incidents"><span class="brand-mark"><svg aria-hidden="true"><use href="/icons.svg#brand" /></svg></span>imladris</Link>
            <nav class="topnav" aria-label="Main">
                <Link
                    v-for="item in items"
                    :key="item.id"
                    :href="item.href"
                    :aria-current="current(item.href) && (props.global || item.id !== 'incidents') ? 'page' : undefined"
                    :class="{ 'is-section': item.id === 'incidents' && !props.global && current(item.href) }"
                >{{ item.label }}</Link>
            </nav>
            <label class="top-search">
                <Icon name="search" />
                <input type="search" placeholder="Search codes, hashes, addresses" aria-label="Search" />
                <kbd aria-hidden="true">/</kbd>
            </label>
            <button class="top-btn" type="button" aria-label="Switch theme" @click="toggleTheme">
                <Icon class="theme-light-only" name="moon" /><Icon class="theme-dark-only" name="sun" />
            </button>
            <div v-if="user" class="top-user">
                <span class="avatar" aria-hidden="true">{{ initials(user.username) }}</span>
                <span>{{ user.username }}<small v-if="roleLabel">{{ roleLabel }}</small></span>
            </div>
        </header>
        <slot name="side" />
        <main id="main" class="main" :class="{ 'main--narrow': props.narrow, 'main--split': props.split }" tabindex="-1">
            <slot />
        </main>
        <ToastHost />
    </div>
</template>
