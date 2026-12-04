<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import Author from '@/components/ui/Author.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import { parseRole, roleLabel } from '@/lib/roles';

/** Edits the whole named list; the server replaces it on save and needs at least one member. */
const props = defineProps<{ members: App.Data.EvidenceMemberData[]; named: string[]; saving: boolean; error?: string | undefined; label: string }>();
const emit = defineEmits<{ save: [names: string[]]; cancel: [] }>();

const draft = ref([...props.named]);
const adding = ref('');
// Keyed by content: a parent re-render passing an equal list must not wipe the edit in progress.
watch(
    () => props.named.join('\n'),
    () => (draft.value = [...props.named]),
);

const addable = computed(() => props.members.filter((m) => !draft.value.includes(m.username)));
const roleOf = (name: string): string => {
    const role = parseRole(props.members.find((m) => m.username === name)?.role ?? '');
    return role === undefined ? '' : roleLabel[role];
};
const changed = computed(() => draft.value.length !== props.named.length || draft.value.some((n) => !props.named.includes(n)));

function add(): void {
    if (adding.value !== '') {
        draft.value.push(adding.value);
        adding.value = '';
    }
}
</script>

<template>
    <div class="stack">
        <DataTable v-if="draft.length > 0" :caption="label">
                <template #head><tr><th scope="col">Member</th><th scope="col">Role</th><th scope="col" class="num">Action</th></tr></template>
                <tr v-for="name in draft" :key="name">
                    <td><Author :username="name" /></td>
                    <td>{{ roleOf(name) }}</td>
                    <td class="num"><Btn size="sm" variant="ghost" icon="x" :aria-label="`Remove ${name}`" :disabled="draft.length === 1" @click="draft = draft.filter((n) => n !== name)">Remove</Btn></td>
                </tr>
        </DataTable>
        <div class="row row--wrap">
            <select v-model="adding" class="select w-auto" aria-label="Add a named member">
                <option value="">Add a named member</option>
                <option v-for="m in addable" :key="m.username" :value="m.username">{{ m.username }} ({{ roleOf(m.username) }})</option>
            </select>
            <Btn icon="plus" :disabled="adding === ''" @click="add">Add</Btn>
        </div>
        <p v-if="error" class="error-text" role="alert">{{ error }}</p>
        <p class="hint">Saving replaces the whole list. It must name at least one member, and only members of this Incident can be named. Agents are never named. A <span class="code">restriction_changed</span> entry is added to the Chain of Custody without names.</p>
        <div class="row justify-end">
            <Btn @click="emit('cancel')">Cancel</Btn>
            <Btn icon="check" :disabled="saving || draft.length === 0 || !changed" @click="emit('save', draft)">Save named members</Btn>
        </div>
    </div>
</template>
