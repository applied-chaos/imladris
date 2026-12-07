<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import TopSearch from '@/components/search/TopSearch.vue';
import Icon from '@/components/ui/Icon.vue';
import ToastHost from '@/components/ui/ToastHost.vue';
import UserMenu from '@/components/ui/UserMenu.vue';
import { incidentPath } from '@/lib/codes';
import { capitalise } from '@/lib/format';
import { topNav } from '@/lib/nav';
import { useShared } from '@/lib/shared';
import { toggleTheme } from '@/lib/theme';

/** The shell: skip link, top bar, optional `side` slot (Incident navigation) and `<main>`. `global` drops the side column. */
const props = defineProps<{ global?: boolean; narrow?: boolean; split?: boolean }>();

const page = useShared();
const user = computed(() => page.props.auth.user);
const incident = computed(() => page.props.incident);
const items = computed(() => topNav.filter((item) => !item.adminOnly || user.value?.is_admin === true));
const reviewCount = computed(() => page.props.review_total ?? 0);
// There is no cross-Incident queue page: in an Incident the link opens its queue, elsewhere the Incident list.
const reviewHref = computed(() => (incident.value ? incidentPath(incident.value.incident.code, 'review') : '/incidents'));
const roleLabel = computed(() => {
    const here = incident.value?.incident;
    return here ? `${capitalise(here.your_role)} in ${here.code}` : user.value?.is_admin ? 'Admin' : '';
});

function current(href: string, also: string[] = []): boolean {
    const path = page.url.split('?')[0] ?? '';
    return [href, ...also].some((base) => path === base || path.startsWith(`${base}/`));
}

function focusSearch(event: KeyboardEvent): void {
    const target = event.target;
    const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
    if (event.key === '/' && !typing && !event.metaKey && !event.ctrlKey) {
        event.preventDefault();
        document.querySelector<HTMLInputElement>('.top-search input')?.focus();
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
onMounted(() => document.addEventListener('keydown', focusSearch));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', focusSearch);
    for (const remove of removers) {
        remove();
    }
});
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
                    :aria-current="current(item.href, item.alsoPaths) && (props.global || item.id !== 'incidents') ? 'page' : undefined"
                    :class="{ 'is-section': item.id === 'incidents' && !props.global && current(item.href) }"
                >{{ item.label }}</Link>
                <Link v-if="reviewCount > 0 || incident" :href="reviewHref" :aria-current="incident && current(reviewHref) ? 'page' : undefined">Review queue <span class="count" :aria-label="`${reviewCount} proposed claims`">{{ reviewCount }}</span></Link>
            </nav>
            <TopSearch :incident="incident?.incident.code ?? null" />
            <button class="top-btn" type="button" aria-label="Switch theme" @click="toggleTheme">
                <Icon class="theme-light-only" name="moon" /><Icon class="theme-dark-only" name="sun" />
            </button>
            <UserMenu v-if="user" :user="user" :role-label="roleLabel" />
        </header>
        <slot name="side" />
        <main id="main" class="main" :class="{ 'main--narrow': props.narrow, 'main--split': props.split }" tabindex="-1" :aria-busy="busy">
            <slot />
        </main>
        <ToastHost />
    </div>
</template>
