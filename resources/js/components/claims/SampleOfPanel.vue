<script setup lang="ts">
import { onMounted, ref } from 'vue';
import TagEditor from '@/components/tags/TagEditor.vue';
import Btn from '@/components/ui/Btn.vue';
import Code from '@/components/ui/Code.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { api } from '@/lib/api';
import { scrollToCode } from '@/lib/focus';
import { errorMessage } from '@/lib/format';
import * as states from '@/lib/states';

const props = defineProps<{ incident: string; observation: string; canWrite: boolean; focus?: string | null | undefined }>();

const links = ref<App.Data.ReferenceLinkData[] | null>(null);
const failure = ref<string | null>(null);

onMounted(async () => {
    try {
        const all = await api.get<App.Data.ReferenceLinkData[]>(`/api/incidents/${props.incident}/reference-links?source=${props.observation}`);
        links.value = all.filter((link) => link.type === 'sample-of');
        await scrollToCode(props.focus);
    } catch (error) {
        failure.value = errorMessage(error);
    }
});
</script>

<template>
    <section aria-labelledby="h-sample" class="mb-28">
        <div class="section-title mt-0">
            <h2 id="h-sample">Malware and Tools</h2>
            <Btn v-if="canWrite" size="sm" icon="plus" :href="`/incidents/${incident}/observations/${observation}/reference-links/new`">Link to Malware or Tool</Btn>
        </div>
        <p v-if="failure" class="error-text" role="alert">{{ failure }}</p>
        <p v-else-if="links === null" class="muted small" role="status">Loading links</p>
        <DataTable v-else-if="links.length > 0" :caption="`Malware and Tools ${observation} is a sample of`">
            <template #head>
                <tr><th scope="col">Code</th><th scope="col">Sample of</th><th scope="col">Review State</th><th scope="col">Tags</th><th scope="col" class="num">Citations</th></tr>
            </template>
            <tr v-for="link in links" :id="link.code" :key="link.code" :class="{ 'is-focus': focus === link.code }">
                <td><Code :code="link.code" :incident="incident" /></td>
                <td class="wrap"><b>{{ link.reference.name }}</b><span class="sub"><span class="code">{{ link.reference.code }}</span><template v-if="link.reference.external_id"> {{ link.reference.external_id }}</template></span></td>
                <td><StateBadge :table="states.reviewState" :state="link.review_state" /></td>
                <td><TagEditor :incident="incident" :url="`/api/incidents/${incident}/reference-links/${link.code}/tags`" :tags="link.tags" :can-write="canWrite" /></td>
                <td class="num">{{ link.citations.length }}</td>
            </tr>
        </DataTable>
        <div v-else class="panel">
            <EmptyState title="Not linked to any Malware or Tool" icon="reference">A sample-of link says what this File is, and rests on Evidence such as a sandbox report or an AV result.</EmptyState>
        </div>
    </section>
</template>
