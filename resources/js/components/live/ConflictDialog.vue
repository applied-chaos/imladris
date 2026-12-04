<script setup lang="ts" generic="K extends string">
import { computed } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Dialog from '@/components/ui/Dialog.vue';
import { toast } from '@/components/ui/toast';
import {
    type ConflictField,
    type ConflictRow,
    changedByThem,
    changedByYou,
    compare,
    differing,
    reapply,
    show,
    type Values,
} from '@/lib/conflict';
import { formatUtc } from '@/lib/format';

/**
 * SCR-CONFLICT: a save was refused with 409 `{message, current}`. Shows your edit against the stored record and
 * offers: reapply (your changed fields on top of the current version, the caller refills its form and asks for
 * another save), keep current (discard yours) or copy your text. Nothing is saved here.
 */
const props = defineProps<{
    open: boolean;
    /** "Finding", "Member", "Settings": used in the headings. */
    noun: string;
    /** The record's code, shown beside the heading (`FD-009`). */
    code?: string | undefined;
    fields: ConflictField<K>[];
    /** The values as loaded when you started editing (version `baseVersion`). */
    base: Values<K>;
    mine: Values<K>;
    current: Values<K>;
    baseVersion: number;
    currentVersion: number;
    /** Who saved the current version and when, when the 409 body says. */
    currentBy?: string | undefined;
    currentAt?: string | undefined;
}>();

const emit = defineEmits<{
    /** `values` holds your changes laid over the current record; save again with `version`. */
    reapply: [values: Values<K>, version: number];
    /** Take the current record, drop your edit. */
    keep: [];
    close: [];
}>();

const rows = computed<ConflictRow<K>[]>(() => compare(props.fields, props.base, props.mine, props.current));
const shown = computed(() => differing(rows.value));
const label = (row: ConflictRow<K>): string =>
    row.status === 'both' ? 'Both changed' : row.status === 'mine' ? 'Only you changed' : 'Only they changed';
const who = computed(() => props.currentBy ?? 'Someone else');
const when = computed(() => (props.currentAt === undefined ? '' : ` at ${formatUtc(props.currentAt)}`));
const title = computed(() => `${props.code === undefined ? '' : `${props.code} `}${props.noun} save conflict`);

async function copyMine(): Promise<void> {
    const text = rows.value.map((row) => `${row.field.label}: ${show(row, row.mine)}`).join('\n');
    try {
        await navigator.clipboard.writeText(text);
        toast('Your text was copied.');
    } catch {
        toast('Copying was refused by the browser.', 'bad');
    }
}
</script>

<template>
    <Dialog :open="open" :title="title" wide @close="emit('close')">
        <div class="dialog-body">
            <Alert tone="warn" role="alert">
                <p>
                    <b>{{ code ?? `The ${noun}` }} changed while you were editing.</b>
                    {{ who }} saved version {{ currentVersion }}{{ when }}, so your save was refused and nothing of yours
                    was stored. Compare the two, then reapply your changes on top of version {{ currentVersion }} or keep
                    the current values.
                </p>
            </Alert>
            <div class="table-wrap">
                <table class="table compare-table">
                    <caption class="sr">Your edit compared with the current {{ noun }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">Field</th>
                            <th scope="col">Your edit <span class="muted">(based on version {{ baseVersion }})</span></th>
                            <th scope="col">Current <span class="muted">(version {{ currentVersion }}<template v-if="currentBy"> by {{ currentBy }}</template>)</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in shown" :key="row.field.key">
                            <th scope="row">{{ row.field.label }}<br><span class="xs">{{ label(row) }}</span></th>
                            <td :class="{ chg: changedByYou(row) }">
                                <template v-if="changedByYou(row) && row.field.kind !== 'long'">
                                    <del>{{ show(row, row.base) }}</del> <ins>{{ show(row, row.mine) }}</ins>
                                    <span class="xs muted was">(was {{ show(row, row.base) }} in version {{ baseVersion }})</span>
                                </template>
                                <template v-else>{{ show(row, row.mine) }}</template>
                            </td>
                            <td :class="{ chg: changedByThem(row) }">{{ show(row, row.current) }}</td>
                        </tr>
                        <tr>
                            <th scope="row">Version</th>
                            <td class="mono">{{ baseVersion }}</td>
                            <td class="mono">{{ currentVersion }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="shown.length === 0" class="muted small">Your edit and the current version hold the same values.</p>
            <p class="small muted">Reapplying puts your values on version {{ currentVersion }} and still asks you to save, so a second conflict is caught the same way.</p>
        </div>
        <div class="dialog-foot">
            <Btn variant="ghost" icon="copy" @click="copyMine">Copy my text</Btn>
            <Btn @click="emit('keep')">Keep current and discard mine</Btn>
            <Btn variant="primary" icon="undo" @click="emit('reapply', reapply(rows), currentVersion)">Reapply my changes to version {{ currentVersion }}</Btn>
        </div>
    </Dialog>
</template>

<style scoped>
.compare-table th[scope='row'] { color: var(--text-3); background: var(--panel-2); font-weight: 400; width: 160px; }
.compare-table .chg { background: var(--warn-bg); }
.compare-table .was { margin-left: 4px; }
.compare-table del { color: var(--bad-text); text-decoration-thickness: 1px; }
.compare-table ins { color: var(--ok-text); text-decoration: none; font-weight: 500; }
</style>
