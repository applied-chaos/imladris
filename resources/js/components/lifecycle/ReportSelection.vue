<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import Panel from '@/components/ui/Panel.vue';
import { api } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { citedWarning, eventsHeading, setSection, toggleItem, unticked } from './selection';

const props = defineProps<{ base: string; ceiling: string; busy: boolean }>();
const emit = defineEmits<{ generate: [body: { ceiling: string; exclude: string[]; events: App.Reports.Selection.EventsMode }]; cancel: [] }>();

const preview = ref<App.Data.ReportSelectionPreviewData | null>(null);
const sections = ref<App.Data.ReportEligibleSectionData[]>([]);
const failure = ref('');
const eventsMode = ref<App.Reports.Selection.EventsMode>('all');

async function load(events?: App.Reports.Selection.EventsMode, keep = false): Promise<void> {
    failure.value = '';
    try {
        const body: Record<string, unknown> = { ceiling: props.ceiling };
        if (keep || events !== undefined) {
            body.exclude = keep ? unticked(sections.value) : [];
        }
        if (events !== undefined) {
            body.events = events;
        }
        const next = await api.post<App.Data.ReportSelectionPreviewData>(`${props.base}/selection`, body);
        preview.value = next;
        sections.value = next.sections;
        eventsMode.value = next.events_mode;
    } catch (error) {
        failure.value = errorMessage(error);
    }
}

async function refreshWarnings(): Promise<void> {
    if (preview.value === null) {
        return;
    }
    try {
        const next = await api.post<App.Data.ReportSelectionPreviewData>(`${props.base}/selection`, {
            ceiling: props.ceiling,
            exclude: unticked(sections.value),
            events: eventsMode.value,
        });
        preview.value = { ...preview.value, cited_but_excluded: next.cited_but_excluded, events_selected: next.events_selected, events_mode: eventsMode.value };
    } catch (error) {
        failure.value = errorMessage(error);
    }
}

function leaveHighlightedDefault(section: App.Reports.Selection.ReportSection): void {
    if (section === 'events') {
        eventsMode.value = 'all';
    }
}

function set(key: App.Reports.Selection.ReportSection, selected: boolean): void {
    leaveHighlightedDefault(key);
    sections.value = setSection(sections.value, key, selected);
    void refreshWarnings();
}

function toggle(section: App.Reports.Selection.ReportSection, code: string): void {
    leaveHighlightedDefault(section);
    sections.value = toggleItem(sections.value, code);
    void refreshWarnings();
}

function submit(): void {
    if (preview.value !== null) {
        emit('generate', { ceiling: props.ceiling, exclude: unticked(sections.value), events: eventsMode.value });
    }
}

onMounted(() => load());
watch(() => props.ceiling, () => load(undefined, true));
</script>

<template>
    <Panel title="Choose what goes in the Report" aria-label="Report selection">
        <Alert v-if="failure" tone="bad" role="alert" class="mb-16"><p>{{ failure }}</p></Alert>
        <template v-if="preview !== null">
            <p class="small muted">Only accepted, Supported items within the ceiling are listed. Unticked items are left out and counted.</p>
            <section v-for="s in sections" :key="s.section" class="mb-16">
                <div class="row row--wrap">
                    <h3>{{ s.section === 'events' ? eventsHeading(preview, eventsMode, s.items.filter((i) => i.selected).length) : `${s.label} (${s.items.filter((i) => i.selected).length} of ${s.items.length})` }}</h3>
                    <Btn size="sm" :disabled="busy" @click="set(s.section, true)">All</Btn>
                    <Btn size="sm" :disabled="busy" @click="set(s.section, false)">None</Btn>
                    <template v-if="s.section === 'events' && preview.events_highlighted > 0">
                        <Btn size="sm" :disabled="busy" @click="load('highlighted')">Highlighted</Btn>
                        <Btn size="sm" :disabled="busy" @click="load('all')">All Events</Btn>
                    </template>
                </div>
                <p v-if="s.items.length === 0" class="small muted">Nothing eligible.</p>
                <label v-for="i in s.items" :key="i.code" class="row"><input type="checkbox" :checked="i.selected" @change="toggle(s.section, i.code)" /><span class="code">{{ i.code }}</span> {{ i.label }}</label>
            </section>
            <Alert v-if="preview.cited_but_excluded.length > 0" tone="warn" role="status" class="mb-16">
                <p v-for="w in preview.cited_but_excluded" :key="w.code">{{ citedWarning(w) }}</p>
            </Alert>
            <div class="row">
                <Btn variant="primary" icon="plus" :disabled="busy" @click="submit">Generate draft</Btn>
                <Btn :disabled="busy" @click="emit('cancel')">Cancel</Btn>
            </div>
        </template>
    </Panel>
</template>
