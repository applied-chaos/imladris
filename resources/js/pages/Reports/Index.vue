<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ReportBody from '@/components/reports/ReportBody.vue';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import DataTable from '@/components/ui/DataTable.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { ApiError, api } from '@/lib/api';
import { formatUtc } from '@/lib/format';
import { asOfValue, publishedHref, reportsHref } from '@/lib/reports';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.ReportPageData }>();

const incident = computed(() => props.page.incident);
const canPublish = computed(() => incident.value.capabilities.includes('report.publish'));
const crumbs = computed(() => [{ label: 'Incidents', href: '/incidents' }, { label: incident.value.reference, href: `/incidents/${incident.value.reference}` }, { label: 'Reports' }]);
const typed = ref(props.page.as_of === null ? '' : props.page.as_of.replace('T', ' ').slice(0, 16));
const asOfError = ref<string | undefined>(undefined);
const publishError = ref<string | undefined>(undefined);
const sending = ref(false);
const confirmingEmpty = ref(false);

// A Published Report can never be removed, so publishing one that concludes nothing is asked about first.
function requestPublish(): void {
    if (props.page.view.report.conclusions.length === 0) {
        confirmingEmpty.value = true;
        return;
    }
    void publish();
}

function show(): void {
    asOfError.value = undefined;
    const value = asOfValue(typed.value);
    if (value === null) {
        asOfError.value = 'Type a UTC time such as 2026-12-10 09:30, or leave it blank for now.';
        return;
    }
    router.get(reportsHref(incident.value.reference, value));
}

async function publish(): Promise<void> {
    confirmingEmpty.value = false;
    publishError.value = asOfError.value = undefined;
    const value = asOfValue(typed.value);
    if (value === null) {
        asOfError.value = 'Type a UTC time such as 2026-12-10 09:30, or leave it blank for now.';
        return;
    }
    sending.value = true;
    try {
        const published = await api.post<App.Data.PublishedReportData>(`/api/v1/incidents/${incident.value.reference}/reports`, value === '' ? {} : { as_of: value });
        router.visit(publishedHref(incident.value.reference, published.reference));
    } catch (error) {
        if (error instanceof ApiError) {
            asOfError.value = error.firstError('/as_of') ?? error.firstError('as_of');
            publishError.value = asOfError.value === undefined ? error.message : undefined;
        } else {
            publishError.value = 'The report could not be published. Try again.';
        }
    } finally {
        sending.value = false;
    }
}
</script>

<template>
    <PageHeader :crumbs="crumbs" :title="`Reports for ${incident.reference}`" />
    <div class="stack">
        <Explainer id="reports">A report states what the accepted Assertions say as of a time; publishing keeps that exact text for good.</Explainer>

        <Panel :title="`As of ${formatUtc(page.view.report.as_of)} UTC`">
            <form class="row row--wrap row--top" @submit.prevent="show">
                <Field v-slot="{ id }" label="As of (UTC)" :error="asOfError" hint="YYYY-MM-DD HH:MM in UTC. Blank means now.">
                    <input :id="id" v-model="typed" class="input mono" type="text" autocomplete="off">
                </Field>
                <div class="field-actions">
                    <Btn type="submit">Show report</Btn>
                    <Btn v-if="canPublish" variant="primary" :disabled="sending" @click="requestPublish">Publish this report</Btn>
                </div>
            </form>
            <Alert v-if="publishError" tone="bad" role="alert">{{ publishError }}</Alert>
            <ConfirmDialog :open="confirmingEmpty" title="Publish a report with no conclusions?" confirm="Publish anyway" icon="alert" :busy="sending" @confirm="publish" @close="confirmingEmpty = false">
                <p>No Assertion is accepted yet, so this report has no conclusions. A Published Report is kept for good and cannot be removed.</p>
            </ConfirmDialog>
            <p class="mono muted mt-16 mb-0">Digest {{ page.view.digest }}</p>
        </Panel>

        <ReportBody :report="page.view.report" />

        <Panel title="Markdown">
            <details>
                <summary>Show the Markdown <CopyButton :text="page.view.markdown" /></summary>
                <pre class="mono">{{ page.view.markdown }}</pre>
            </details>
        </Panel>

        <Panel title="Published Reports" :count="page.published.length" bare>
            <p v-if="page.published.length === 0" class="muted pad-16">Nothing published yet.</p>
            <DataTable v-else caption="Published Reports, newest first">
                <template #head>
                    <tr><th scope="col">Reference</th><th scope="col">As of (UTC)</th><th scope="col">Published (UTC)</th><th scope="col">By</th><th scope="col" class="num">Conclusions</th><th scope="col" class="num">Limitations</th><th scope="col">Digest</th></tr>
                </template>
                <tr v-for="r in page.published" :key="r.id">
                    <td class="mono nowrap"><Link :href="publishedHref(incident.reference, r.reference)">{{ r.reference }}</Link></td>
                    <td class="nowrap"><Time :at="r.as_of" /></td>
                    <td class="nowrap"><Time :at="r.published_at" /></td>
                    <td>{{ r.published_by }}</td>
                    <td class="num">{{ r.conclusions }}</td>
                    <td class="num">{{ r.limitations }}</td>
                    <td class="mono">{{ r.digest.slice(0, 12) }}</td>
                </tr>
            </DataTable>
        </Panel>
    </div>
</template>
