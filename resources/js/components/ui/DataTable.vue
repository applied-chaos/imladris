<script setup lang="ts">
/** A table in the mockup's wrapper: `head` is the `<tr>` of headers, the default slot the body rows, `foot` the caption line. */
defineProps<{ caption: string }>();
</script>

<template>
    <div class="table-wrap">
        <table class="table">
            <caption class="sr">{{ caption }}</caption>
            <thead><slot name="head" /></thead>
            <tbody><slot /></tbody>
        </table>
        <div v-if="$slots.foot" class="table-foot"><slot name="foot" /></div>
    </div>
</template>
