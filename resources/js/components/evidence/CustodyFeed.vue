<script setup lang="ts">
import Author from '@/components/ui/Author.vue';
import Icon from '@/components/ui/Icon.vue';
import Time from '@/components/ui/Time.vue';
import { custodyIcons } from './evidence';

defineProps<{ entries: App.Data.CustodyEntryData[]; label: string }>();
</script>

<template>
    <ol class="feed" :aria-label="label">
        <li v-for="entry in entries" :key="entry.number">
            <span class="feed-icon"><Icon :name="custodyIcons[entry.action]" /></span>
            <div class="feed-body">
                <b>{{ entry.action }}</b> <Author v-if="entry.by" :username="entry.by" /><span v-else class="muted">System</span><span class="muted"> No. {{ entry.number }}</span>
                <div v-if="entry.detail">{{ entry.detail }}<template v-if="entry.hash_verified">{{ ' ' }}<span class="code">hash verified</span></template></div>
                <Time :at="entry.occurred_at" suffix />
            </div>
        </li>
    </ol>
</template>
