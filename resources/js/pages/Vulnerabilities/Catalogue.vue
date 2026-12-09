<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { catalogueQuery, kindLabels, kinds, scoreText, severityTones } from '@/lib/vulnerabilities';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{
    vulnerabilities: App.Data.VulnerabilityData[];
    next_cursor: string | null;
    filters: { kind: App.Vulnerabilities.VulnerabilityKind | null; q: string };
}>();

const form = reactive({ kind: props.filters.kind ?? '', q: props.filters.q });

function search(): void {
    router.get('/vulnerabilities', catalogueQuery(form), { preserveState: true });
}

function nextHref(cursor: string): string {
    return `/vulnerabilities?${new URLSearchParams(catalogueQuery(form, cursor)).toString()}`;
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Vulnerabilities' }]" title="Vulnerabilities" />
    <div class="stack">
        <Explainer id="vulnerabilities">A Vulnerability is a weakness shared by every Incident: a published CVE or CWE, or one found locally. Where it is present on a particular server or application is a Vulnerability Instance, and whether it is exposed, exploited or remediated is a State Assertion on that Instance.</Explainer>

        <search>
        <form class="row row--wrap row--top" @submit.prevent="search">
            <Field v-slot="{ id }" label="Kind">
                <select :id="id" v-model="form.kind" class="select">
                    <option value="">All kinds</option>
                    <option v-for="kind in kinds" :key="kind" :value="kind">{{ kindLabels[kind] }}</option>
                </select>
            </Field>
            <Field v-slot="{ id }" label="Identifier or title">
                <input :id="id" v-model="form.q" class="input" type="search" maxlength="100" />
            </Field>
            <Btn type="submit">Filter</Btn>
        </form>
        </search>

        <DataTable v-if="vulnerabilities.length > 0" caption="Vulnerabilities">
            <template #head>
                <tr><th scope="col">Reference</th><th scope="col">Identifier</th><th scope="col">Title</th><th scope="col">Kind</th><th scope="col">CVSS</th></tr>
            </template>
            <tr v-for="vulnerability in vulnerabilities" :key="vulnerability.id">
                <td class="mono"><Link :href="`/vulnerabilities/${vulnerability.reference}`">{{ vulnerability.reference }}</Link></td>
                <td class="mono">{{ vulnerability.identifier }}</td>
                <td>{{ vulnerability.title }}</td>
                <td><Badge tone="plain">{{ kindLabels[vulnerability.kind] }}</Badge></td>
                <td>
                    <Badge v-if="vulnerability.cvss?.severity" :tone="severityTones[vulnerability.cvss.severity]">{{ scoreText(vulnerability.cvss.base_score, vulnerability.cvss.severity) }}</Badge>
                    <span v-else-if="vulnerability.cvss" class="muted">CVSS {{ vulnerability.cvss.version }}, not scored</span>
                    <span v-else class="muted">None</span>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else title="No Vulnerabilities found" icon="search">
            <p>Nothing matches. Vulnerabilities are registered through the API and CLI: <code>imladris vulnerability register</code>.</p>
        </EmptyState>

        <div v-if="next_cursor" class="row">
            <Link class="btn" :href="nextHref(next_cursor)">Next page</Link>
        </div>
    </div>
</template>
