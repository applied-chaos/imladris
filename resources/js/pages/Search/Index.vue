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
import { statusLabels as actionLabels } from '@/lib/actions';
import { confidenceLabels } from '@/lib/assertions';
import { formatInterval } from '@/lib/format';
import { dispositionLabels, statusLabels as reviewLabels } from '@/lib/reviews';
import { hitHref, hitTitle, kindLabels, kinds, kindTones, matchLabels, searchForm, searchQuery } from '@/lib/search';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ search: App.Data.SearchPageData }>();

const namespaces: App.Entities.IdentifierNamespace[] = ['hostname', 'fqdn', 'ip', 'mac', 'aws_instance_id', 'username', 'email'];
const confidences = Object.keys(confidenceLabels) as App.Assertions.Confidence[];
const dispositions = Object.keys(dispositionLabels) as App.Reviews.Disposition[];
const reviewStatuses = Object.keys(reviewLabels) as App.Reviews.ReviewStatus[];

const form = reactive(searchForm(props.search.query));

function run(): void {
    router.get('/search', searchQuery(form), { preserveState: false });
}

function nextHref(cursor: string): string {
    return `/search?${new URLSearchParams(searchQuery(searchForm(props.search.query), cursor)).toString()}`;
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'Search' }]" title="Search" />
    <div class="stack">
        <Explainer id="search">Type a display reference (OBS-12) or UUID, or words to find in Observation summaries and fields, Assertion statements, Evidence paths and Entity names. Only records you may read are searched. An Observation that cites Restricted Evidence you cannot read is never found by its words.</Explainer>

        <search>
            <form class="row row--wrap row--top" @submit.prevent="run">
                <Field v-slot="{ id }" label="Search for">
                    <input :id="id" v-model="form.q" class="input" type="search" maxlength="200" />
                </Field>
                <Field v-slot="{ id }" label="Identifier type" optional>
                    <select :id="id" v-model="form.namespace" class="select">
                        <option value="">None</option>
                        <option v-for="ns in namespaces" :key="ns" :value="ns">{{ ns }}</option>
                    </select>
                </Field>
                <Field v-slot="{ id }" label="Identifier" optional hint="The Entity that held it, and what links to it">
                    <input :id="id" v-model="form.identifier" class="input" maxlength="255" />
                </Field>
                <Field v-slot="{ id }" label="Identifier held at (UTC)" optional>
                    <input :id="id" v-model="form.at" class="input" placeholder="2026-12-03 07:30" />
                </Field>
                <Field v-slot="{ id }" label="Incident" optional>
                    <input :id="id" v-model="form.incident" class="input" placeholder="INC-1" />
                </Field>
                <Field v-slot="{ id }" label="Entity" optional>
                    <input :id="id" v-model="form.entity" class="input" placeholder="ENT-1" />
                </Field>
                <Field v-slot="{ id }" label="Kind" optional>
                    <select :id="id" v-model="form.kind" class="select">
                        <option value="">All kinds</option>
                        <option v-for="kind in kinds" :key="kind" :value="kind">{{ kindLabels[kind] }}</option>
                    </select>
                </Field>
                <Field v-slot="{ id }" label="Type" optional hint="OCSF class, Assertion type or Action purpose">
                    <input :id="id" v-model="form.type" class="input" maxlength="100" />
                </Field>
                <Field v-slot="{ id }" label="From (UTC)" optional>
                    <input :id="id" v-model="form.from" class="input" placeholder="2026-12-03 07:30" />
                </Field>
                <Field v-slot="{ id }" label="To (UTC)" optional>
                    <input :id="id" v-model="form.to" class="input" placeholder="2026-12-03 09:00" />
                </Field>
                <Field v-slot="{ id }" label="Confidence" optional>
                    <select :id="id" v-model="form.confidence" class="select">
                        <option value="">Any</option>
                        <option v-for="c in confidences" :key="c" :value="c">{{ confidenceLabels[c] }}</option>
                    </select>
                </Field>
                <Field v-slot="{ id }" label="Disposition" optional>
                    <select :id="id" v-model="form.disposition" class="select">
                        <option value="">Any</option>
                        <option v-for="d in dispositions" :key="d" :value="d">{{ dispositionLabels[d] }}</option>
                    </select>
                </Field>
                <Field v-slot="{ id }" label="Review status" optional>
                    <select :id="id" v-model="form.review_status" class="select">
                        <option value="">Any</option>
                        <option v-for="s in reviewStatuses" :key="s" :value="s">{{ reviewLabels[s] }}</option>
                    </select>
                </Field>
                <Btn type="submit">Search</Btn>
            </form>
        </search>

        <template v-if="search.results">
            <div v-if="search.results.truncated" class="alert alert--warn" role="status">Too many candidates: narrow the search.</div>
            <DataTable v-if="search.results.data.length > 0" caption="Search results">
                <template #head>
                    <tr><th scope="col">Result</th><th scope="col">Kind</th><th scope="col">Incident</th><th scope="col">Time</th><th scope="col">State</th><th scope="col">Matched</th></tr>
                </template>
                <tr v-for="hit in search.results.data" :key="hit.id">
                    <td>
                        <Link :href="hitHref(hit)"><span class="mono">{{ hit.reference }}</span> <span :class="{ muted: hit.content_withheld }">{{ hitTitle(hit) }}</span></Link>
                    </td>
                    <td><Badge :tone="kindTones[hit.kind]">{{ kindLabels[hit.kind] }}</Badge> <span v-if="hit.type_label" class="muted">{{ hit.type_label }}</span></td>
                    <td><span class="mono">{{ hit.incident_reference ?? '' }}</span></td>
                    <td>{{ hit.time === null ? '' : formatInterval(hit.time, { unknown: '' }) }}</td>
                    <td>
                        <template v-if="hit.kind === 'assertion'">
                            <Badge v-if="hit.confidence" tone="plain">{{ confidenceLabels[hit.confidence] }}</Badge>
                            <Badge v-if="hit.disposition" tone="plain">{{ dispositionLabels[hit.disposition] }}</Badge>
                            <Badge v-if="hit.review_status" tone="plain">{{ reviewLabels[hit.review_status] }}</Badge>
                        </template>
                        <Badge v-if="hit.status" tone="plain">{{ actionLabels[hit.status] }}</Badge>
                        <Badge v-if="hit.retracted" tone="warn">Retracted</Badge>
                    </td>
                    <td class="muted">{{ matchLabels[hit.matched] }}</td>
                </tr>
            </DataTable>
            <EmptyState v-else title="Nothing found" icon="search">
                <p>Nothing matched among the records you can read.</p>
            </EmptyState>
            <div v-if="search.results.next_cursor" class="row">
                <Link class="btn" :href="nextHref(search.results.next_cursor)">Next page</Link>
            </div>
        </template>
    </div>
</template>
