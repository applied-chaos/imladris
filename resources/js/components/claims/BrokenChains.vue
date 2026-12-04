<script setup lang="ts">
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import Icon from '@/components/ui/Icon.vue';
import Panel from '@/components/ui/Panel.vue';
import { pathFor } from '@/lib/codes';

/** Why a claim is Unsupported, one row per broken chain, with the next step; the server decides what is broken. */
defineProps<{ incident: string; problems: App.Data.SupportProblemData[]; canWrite: boolean; withdrawable: string[] }>();
const emit = defineEmits<{ withdraw: [target: string] }>();

const look = {
    no_evidence: { tone: 'warn', icon: 's-unsupported', label: 'No Evidence' },
    proposed: { tone: 'proposed', icon: 's-proposed', label: 'Proposed link' },
    rejected: { tone: 'bad', icon: 's-rejected', label: 'Rejected link' },
    cycle: { tone: 'warn', icon: 's-cycle', label: 'Cycle' },
} as const;

function last(problem: App.Data.SupportProblemData): string {
    return problem.path[problem.path.length - 1] ?? '';
}

function sentence(text: string): string {
    return text.charAt(0).toUpperCase() + text.slice(1);
}
</script>

<template>
    <Panel id="broken" title="Broken chains" bare>
        <template #head>
            <Badge tone="warn" icon="s-unsupported">{{ problems.length }} open</Badge>
        </template>
        <ul style="list-style: none; margin: 0; padding: 0">
            <li v-for="(problem, index) in problems" :key="index" class="row" style="align-items: flex-start; padding: 12px 16px; border-top: 1px solid var(--line)">
                <div class="grow">
                    <div class="row row--wrap">
                        <Badge :tone="look[problem.kind].tone" :icon="look[problem.kind].icon">{{ look[problem.kind].label }}</Badge>
                        <span class="code">{{ problem.path.join(' → ') }}</span>
                    </div>
                    <p class="small muted" style="margin-top: 4px">{{ sentence(problem.detail) }}</p>
                </div>
                <Btn v-if="problem.kind === 'proposed'" size="sm" :href="`/incidents/${incident}/review?select=${last(problem)}`">Review {{ last(problem) }}</Btn>
                <Btn v-else-if="problem.kind === 'no_evidence'" size="sm" :href="pathFor(incident, last(problem))">Open {{ last(problem) }}</Btn>
                <Btn v-else-if="problem.kind === 'rejected' && canWrite && withdrawable.includes(problem.path[1] ?? '')" size="sm" @click="emit('withdraw', problem.path[1] ?? '')"><Icon name="undo" />Withdraw Citation</Btn>
                <Btn v-else-if="problem.kind === 'cycle'" size="sm" :href="pathFor(incident, last(problem))">Show {{ last(problem) }}</Btn>
            </li>
        </ul>
    </Panel>
</template>
