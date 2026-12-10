<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Icon from '@/components/ui/Icon.vue';
import Menu from '@/components/ui/Menu.vue';
import ShortcutHelp from '@/components/ui/ShortcutHelp.vue';
import ToastHost from '@/components/ui/ToastHost.vue';
import UserMenu from '@/components/ui/UserMenu.vue';
import { topNav } from '@/lib/nav';
import { useShared } from '@/lib/shared';
import { ignored, pageKeys } from '@/lib/shortcuts';

/** The shell: skip link, top bar, optional `side` slot and `<main>`. `global` drops the side column. */
const props = defineProps<{ global?: boolean; narrow?: boolean; split?: boolean }>();

const page = useShared();
const user = computed(() => page.props.auth.user);
const items = computed(() =>
    topNav.filter(
        (item) =>
            (!item.adminOnly || user.value?.is_admin === true) &&
            (item.capability === undefined || page.props.auth.capabilities.includes(item.capability)),
    ),
);
const roleLabel = computed(() => (user.value?.is_admin ? 'Admin' : ''));

function current(href: string, also: string[] = []): boolean {
    const path = page.url.split('?')[0] ?? '';
    return [href, ...also].some((base) => path === base || (base !== '/' && path.startsWith(`${base}/`)));
}

const menuItems = computed(() => items.value.map((item) => ({ label: item.label, href: item.href, current: current(item.href, item.alsoPaths) })));

const help = ref(false);
function onKey(event: KeyboardEvent): void {
    if (event.defaultPrevented || ignored(event)) {
        return;
    }
    if (event.key === '/') {
        event.preventDefault();
        pageKeys.value?.focusFilter?.();
    } else if (event.key === '?') {
        event.preventDefault();
        help.value = true;
    }
}
// Only navigations dim the page; background reloads and polling keep state and must not flicker.
const busy = ref(false);
const removers = [
    router.on('start', (event) => {
        busy.value = event.detail.visit.preserveState !== true;
    }),
    router.on('finish', () => {
        busy.value = false;
    }),
];
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    for (const remove of removers) {
        remove();
    }
});
</script>

<template>
    <div class="app" :class="{ 'app--global': props.global }">
        <a class="skip-link" href="#main">Skip to main content</a>
        <header class="topbar">
            <Link class="brand" href="/"><span class="brand-mark"><svg aria-hidden="true"><use href="/icons.svg#brand" /></svg></span>imladris</Link>
            <nav class="topnav" aria-label="Main">
                <Link
                    v-for="item in items"
                    :key="item.id"
                    :href="item.href"
                    :aria-current="current(item.href, item.alsoPaths) ? 'page' : undefined"
                >{{ item.label }}</Link>
            </nav>
            <Menu class="top-menu" :items="menuItems" label="Main menu" trigger-class="top-btn top-menu-btn">
                <template #trigger>Menu<Icon name="chevron-down" size="sm" /></template>
            </Menu>
            <UserMenu v-if="user" :user="user" :role-label="roleLabel" />
        </header>
        <slot name="side" />
        <main id="main" class="main" :class="{ 'main--narrow': props.narrow, 'main--split': props.split }" tabindex="-1" :aria-busy="busy">
            <slot />
        </main>
        <ToastHost />
        <ShortcutHelp :open="help" @close="help = false" />
    </div>
</template>
