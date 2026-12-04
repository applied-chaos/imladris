<script setup lang="ts">
import { computed } from 'vue';
import { initials } from '@/lib/format';
import Icon from './Icon.vue';

/** A person's initials, or the agent glyph for `agent:*` usernames. */
const props = defineProps<{ username: string; large?: boolean }>();
const agent = computed(() => props.username.startsWith('agent:'));
</script>

<template>
    <span class="avatar" :class="{ 'avatar--agent': agent, 'avatar--lg': large }" aria-hidden="true"><Icon v-if="agent" name="agent" /><template v-else>{{ initials(username) }}</template></span>
</template>
