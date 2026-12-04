<script setup lang="ts">
import Icon from '@/components/ui/Icon.vue';
import { kindLabel, nodeLook } from './claims';

/** The server-computed support chain of a claim; never recomputed here. Refuting Citations are listed apart, as in the Support rules. */
defineProps<{
    node: App.Data.SupportNodeData;
    refutedBy?: App.Data.RefutationData[];
    label: string;
    nested?: boolean;
}>();
</script>

<template>
    <ul v-if="!nested" class="tree" :aria-label="label">
        <li>
            <div class="node"><span class="code">{{ node.code }}</span><span class="small muted">this {{ kindLabel[node.kind] }}</span></div>
            <ul>
                <li v-for="child in node.children" :key="child.code + child.kind">
                    <SupportTree :node="child" nested :label="label" />
                </li>
                <li v-for="refutation in refutedBy ?? []" :key="`r-${refutation.code}`">
                    <div class="node">
                        <Icon name="st-refutes" size="sm" style="color: var(--bad-text)" />
                        <span class="code">{{ refutation.code }}</span>
                        <span class="small">Refutes: {{ refutation.label }}</span>
                    </div>
                </li>
            </ul>
        </li>
    </ul>
    <template v-else>
        <div class="node" :class="{ 'is-proposed': nodeLook(node).proposed }">
            <Icon
                :name="nodeLook(node).icon"
                size="sm"
                :class="{ muted: nodeLook(node).tone === 'muted' }"
                :style="nodeLook(node).tone === 'muted' ? undefined : { color: `var(--${nodeLook(node).tone}-text)` }"
            />
            <span class="code">{{ node.code }}</span>
            <span class="small">{{ nodeLook(node).text }}</span>
        </div>
        <ul v-if="node.children.length > 0">
            <li v-for="child in node.children" :key="child.code + child.kind">
                <SupportTree :node="child" nested :label="label" />
            </li>
        </ul>
    </template>
</template>
