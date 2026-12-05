<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '@/lib/format';
import Icon from './Icon.vue';

/** A person's picture when `src` is given, else their initials, or the agent glyph for `agent:*` usernames. */
const props = defineProps<{ username: string; large?: boolean; xl?: boolean; src?: string | null | undefined }>();
const agent = computed(() => props.username.startsWith('agent:'));
const picture = computed(() => (agent.value ? null : (props.src ?? null)));
</script>

<template>
    <span class="avatar" :class="{ 'avatar--agent': agent, 'avatar--lg': large, 'avatar--xl': xl }" aria-hidden="true"><Icon v-if="agent" name="agent" /><img v-else-if="picture" :src="picture" alt="" /><template v-else>{{ initials(username) }}</template></span>
</template>
