<script setup lang="ts">
import { computed, ref } from 'vue';
import { footnoteRuns } from './footnotes';

const props = defineProps<{ notes: number[] }>();

const SHOWN = 10;
const all = ref(false);
const runs = computed(() => footnoteRuns(props.notes));
const visible = computed(() => (all.value ? runs.value : runs.value.slice(0, SHOWN)));
const hidden = computed(() => runs.value.length - SHOWN);
</script>

<template>
    <span v-if="runs.length > 0" class="fn-refs">
        <sup><template v-for="(run, i) in visible" :key="run.first"><template v-if="i > 0">, </template><a :href="`#fn${run.first}`">{{ run.first === run.last ? run.first : `${run.first}–${run.last}` }}</a></template></sup>
        <button v-if="hidden > 0" type="button" class="link-btn small" @click="all = !all">{{ all ? 'Show fewer' : `+${hidden} more` }}</button>
    </span>
</template>

<style scoped>
.fn-refs { overflow-wrap: anywhere; }
.fn-refs button { margin-left: 4px; }
</style>
