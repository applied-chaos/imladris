<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { kindLabel, kinds } from '@/components/observations/kinds';
import { categoryText } from '@/components/timeline/query';
import Alert from '@/components/ui/Alert.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import StateBadge from '@/components/ui/StateBadge.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { groupCategories } from '@/lib/categories';
import { errorMessage } from '@/lib/format';
import { categoryStatus } from '@/lib/states';

defineOptions({ layout: GlobalLayout });

type Category = App.Data.CategoryData;

const props = defineProps<{ settings: App.Data.CategorySettingsData }>();

const groups = computed(() => groupCategories(props.settings.categories));

const form = reactive<{ subject: App.Categories.CategorySubject; kind: App.Observations.Kind; name: string }>({ subject: 'event', kind: 'host', name: '' });
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const stale = ref<Category | null>(null);
const adding = ref(false);
const acting = ref(false);
const retiring = ref<Category | null>(null);

function reset(): void {
    errors.value = {};
    failure.value = '';
    stale.value = null;
}

async function add(): Promise<void> {
    reset();
    adding.value = true;
    const name = form.name.trim();
    try {
        await api.post('/api/settings/categories', {
            subject: form.subject,
            name,
            ...(form.subject === 'observation' ? { kind: form.kind } : {}),
        });
        toast(`${name} added.`);
        form.name = '';
        router.reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            failure.value = `The Category was not added: ${errorMessage(error)}`;
        }
    } finally {
        adding.value = false;
    }
}

async function setRetired(category: Category, retired: boolean): Promise<void> {
    reset();
    acting.value = true;
    try {
        await api.patch(`/api/settings/categories/${category.id}`, { version: category.version, retired });
        toast(`${category.name} ${retired ? 'retired' : 'reinstated'}.`);
        router.reload();
    } catch (error) {
        if (isStale<Category>(error)) {
            stale.value = error.body.current;
            router.reload();
        } else {
            failure.value = `The Category was not changed: ${errorMessage(error)}`;
        }
    } finally {
        acting.value = false;
        retiring.value = null;
    }
}

function toggle(category: Category): void {
    if (category.retired) {
        void setRetired(category, false);
    } else {
        retiring.value = category;
    }
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'System settings', href: '/settings' }, { label: 'Categories' }]" title="Categories" />
    <div class="stack">
        <Alert>
            <p class="prose">Each Event, and each Observation kind, has its own list. A record takes one Category. Retiring a Category stops it being chosen; records that already hold it keep it. Categories are never renamed or deleted.</p>
        </Alert>
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
        <Alert v-if="stale" tone="warn" role="alert">
            <p>Someone else changed {{ stale.name }} first. It is now {{ stale.retired ? 'retired' : 'active' }}. The list has been refreshed; try again if you still want the change.</p>
        </Alert>

        <Panel title="Add Category">
            <form class="stack" @submit.prevent="add">
                <div class="row row--wrap row--top cat-fields">
                    <Field v-slot="{ id }" label="List" :error="errors.subject?.[0]">
                        <select :id="id" v-model="form.subject" class="select">
                            <option value="event">Events</option>
                            <option value="observation">Observations</option>
                        </select>
                    </Field>
                    <Field v-if="form.subject === 'observation'" v-slot="{ id }" label="Kind" :error="errors.kind?.[0]">
                        <select :id="id" v-model="form.kind" class="select"><option v-for="item in kinds" :key="item" :value="item">{{ kindLabel[item] }}</option></select>
                    </Field>
                    <Field v-slot="{ id, describedBy, invalid }" label="Name" hint="Lower-case key, e.g. initial-access; shown as Initial access." :error="errors.name?.[0]">
                        <input :id="id" v-model="form.name" class="input mono" required maxlength="50" pattern="[a-z0-9:\-]+" title="Lower-case letters, digits, hyphens and colons" :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>
                </div>
                <div class="row"><Btn type="submit" variant="primary" icon="plus" :disabled="adding">Add Category</Btn></div>
            </form>
        </Panel>

        <template v-if="groups.length > 0">
            <Panel v-for="group in groups" :key="group.key" :title="group.title">
                <DataTable :caption="`${group.title} Categories`">
                    <template #head>
                        <tr><th scope="col">Name</th><th scope="col">Status</th><th scope="col" class="num">Actions</th></tr>
                    </template>
                    <tr v-for="category in group.items" :key="category.id">
                        <td>{{ categoryText(category.name) }} <span class="mono muted small">{{ category.name }}</span></td>
                        <td><StateBadge :table="categoryStatus" :state="category.retired ? 'retired' : 'active'" /></td>
                        <td class="num">
                            <div class="row justify-end">
                                <Btn size="sm" :disabled="acting" @click="toggle(category)">{{ category.retired ? 'Reinstate' : 'Retire' }}<span class="sr">{{ ` ${categoryText(category.name)}` }}</span></Btn>
                            </div>
                        </td>
                    </tr>
                </DataTable>
            </Panel>
        </template>
        <EmptyState v-else title="No Categories" icon="tag"><p>Add one above.</p></EmptyState>
    </div>

    <ConfirmDialog :open="retiring !== null" :title="retiring ? `Retire ${categoryText(retiring.name)}` : ''" confirm="Retire Category" icon="archive" :busy="acting" @confirm="retiring && setRetired(retiring, true)" @close="retiring = null">
        <p>It can no longer be chosen. Records that hold it keep it, and you can reinstate it later.</p>
    </ConfirmDialog>
</template>

<style scoped>
.cat-fields { gap: 16px; }
.cat-fields > :deep(.field) { flex: 1 1 200px; max-width: 32ch; }
</style>
