<script setup lang="ts">
import { computed } from 'vue';
import ReportBody from '@/components/reports/ReportBody.vue';
import Alert from '@/components/ui/Alert.vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Panel from '@/components/ui/Panel.vue';
import RecordView from '@/components/ui/RecordView.vue';
import Time from '@/components/ui/Time.vue';
import IncidentLayout from '@/layouts/IncidentLayout.vue';
import { formatUtc } from '@/lib/format';

defineOptions({ layout: IncidentLayout });

const props = defineProps<{ page: App.Data.PublishedReportPageData }>();

const incident = computed(() => props.page.incident.reference);
const published = computed(() => props.page.report);
</script>

<template>
    <RecordView :incident="incident" section="Reports" :list="`/incidents/${incident}/reports`" :code="published.reference" :title="`Report on ${incident} as of ${formatUtc(published.as_of)} UTC`" noun="Published Report">
        <template #meta>
            <Badge tone="ok">Published</Badge>
            <span class="muted">by {{ published.published_by }}, <Time :at="published.published_at" suffix /></span>
        </template>

        <div class="stack">
            <Alert tone="info">This is what was published. It cannot change: the Incident has moved on since, and a new report shows that.</Alert>
            <dl class="dl">
                <dt>As of (UTC)</dt><dd><Time :at="published.as_of" suffix /></dd>
                <dt>Digest</dt><dd class="mono">{{ published.digest }} <CopyButton :text="published.digest" /></dd>
                <dt>Markdown digest</dt><dd class="mono">{{ published.markdown_digest }}</dd>
            </dl>
            <ReportBody :report="published.report" />
            <Panel title="Markdown">
                <details>
                    <summary>Show the published Markdown <CopyButton :text="published.markdown" /></summary>
                    <pre class="mono">{{ published.markdown }}</pre>
                </details>
            </Panel>
        </div>
    </RecordView>
</template>
