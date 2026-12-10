<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Alert from '@/components/ui/Alert.vue';
import Author from '@/components/ui/Author.vue';
import Badge from '@/components/ui/Badge.vue';
import Btn from '@/components/ui/Btn.vue';
import ConfirmDialog from '@/components/ui/ConfirmDialog.vue';
import DataTable from '@/components/ui/DataTable.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import Explainer from '@/components/ui/Explainer.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import Segmented from '@/components/ui/Segmented.vue';
import Tabs from '@/components/ui/Tabs.vue';
import Time from '@/components/ui/Time.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api, isStale } from '@/lib/api';
import { errorMessage } from '@/lib/format';
import { settingsTabs } from '@/lib/nav';

defineOptions({ layout: GlobalLayout });

type Entry = App.Data.AllowlistEntryData;
type Kind = App.Auth.Allowlist.AllowlistKind;

const props = defineProps<{ allowlist: App.Data.AllowlistData }>();

const kindOptions = [
    { value: 'email', label: 'Email' },
    { value: 'username', label: 'Username' },
];

const form = reactive<{ kind: Kind; value: string; provider: string; is_admin: boolean }>({ kind: 'email', value: '', provider: '', is_admin: false });
const kind = computed({
    get: (): string => form.kind,
    set: (next: string) => {
        form.kind = next === 'username' ? 'username' : 'email';
    },
});
const errors = ref<Record<string, string[]>>({});
const failure = ref('');
const stale = ref<Entry | null>(null);
const adding = ref(false);
const acting = ref(false);
const removing = ref<Entry | null>(null);

const primaryLabel = computed(() => props.allowlist.primary ?? 'none');

function providerLabel(entry: Entry): string {
    if (entry.kind === 'email') {
        return 'Any provider';
    }
    return entry.provider ?? `Primary: ${primaryLabel.value}`;
}

function fail(error: unknown, what: string): void {
    if (isStale<Entry>(error)) {
        stale.value = error.body.current;
        router.reload();
    } else {
        failure.value = error instanceof ApiError ? error.message : `${what}: ${errorMessage(error)}`;
    }
}

function reset(): void {
    errors.value = {};
    failure.value = '';
    stale.value = null;
}

async function add(): Promise<void> {
    reset();
    adding.value = true;
    try {
        await api.post('/api/v1/settings/allowlist', {
            kind: form.kind,
            value: form.value,
            is_admin: form.is_admin,
            ...(form.kind === 'username' && form.provider !== '' ? { provider: form.provider } : {}),
        });
        toast(`${form.value} added to the allowlist.`);
        form.value = '';
        form.is_admin = false;
        router.reload();
    } catch (error) {
        if (error instanceof ApiError && error.status === 422) {
            errors.value = error.errors;
        } else {
            fail(error, 'The entry was not added');
        }
    } finally {
        adding.value = false;
    }
}

async function setAdmin(entry: Entry): Promise<void> {
    if (entry.id === null || entry.version === null) {
        return;
    }
    reset();
    acting.value = true;
    try {
        await api.patch(`/api/v1/settings/allowlist/${entry.id}`, { version: entry.version, is_admin: !entry.is_admin });
        toast(`${entry.value} is ${entry.is_admin ? 'no longer' : 'now'} an Admin.`);
        router.reload();
    } catch (error) {
        fail(error, 'The entry was not changed');
    } finally {
        acting.value = false;
    }
}

async function remove(): Promise<void> {
    const entry = removing.value;
    if (entry === null || entry.id === null || entry.version === null) {
        return;
    }
    reset();
    acting.value = true;
    try {
        await api.delete(`/api/v1/settings/allowlist/${entry.id}?version=${entry.version}`);
        toast(`${entry.value} removed from the allowlist.`);
        router.reload();
    } catch (error) {
        fail(error, 'The entry was not removed');
    } finally {
        removing.value = null;
        acting.value = false;
    }
}
</script>

<template>
    <PageHeader :crumbs="[{ label: 'System settings', href: '/settings' }, { label: 'Sign-in allowlist' }]" title="Sign-in allowlist" />
    <div class="stack">
        <Tabs model-value="allowlist" :tabs="settingsTabs" label="System settings" />
        <Explainer id="allowlist">Nobody signs in without a matching entry; email entries match only addresses the provider has verified.</Explainer>
        <Alert v-if="failure" tone="bad" role="alert"><p>{{ failure }}</p></Alert>
        <Alert v-if="stale" tone="warn" role="alert">
            <p>Someone else changed {{ stale.value }} first. It is now {{ stale.is_admin ? 'an Admin' : 'not an Admin' }}. The list has been refreshed; try again if you still want the change.</p>
        </Alert>

        <DataTable v-if="allowlist.entries.length > 0" caption="Sign-in allowlist entries">
            <template #head>
                <tr>
                    <th scope="col">Value</th><th scope="col">Kind</th><th scope="col">Provider</th><th scope="col">Admin</th>
                    <th scope="col">Source</th><th scope="col">Added by</th><th scope="col">Added (UTC)</th><th scope="col" class="num">Actions</th>
                </tr>
            </template>
            <tr v-for="entry in allowlist.entries" :key="entry.id ?? `${entry.source}:${entry.kind}:${entry.provider}:${entry.value}`">
                <td class="mono">{{ entry.value }}</td>
                <td>{{ entry.kind === 'email' ? 'Email' : 'Username' }}</td>
                <td>{{ providerLabel(entry) }}</td>
                <td><Badge v-if="entry.is_admin" tone="info" icon="key">Admin</Badge><span v-else class="muted">No</span></td>
                <td>
                    <Badge v-if="entry.source === 'environment'" tone="plain" icon="lock">From environment</Badge>
                    <span v-else>Settings</span>
                </td>
                <td><Author v-if="entry.added_by" :username="entry.added_by" /><span v-else class="muted">Environment</span></td>
                <td class="nowrap"><Time v-if="entry.added_at" :at="entry.added_at" /><span v-else class="muted">Environment</span></td>
                <td class="num">
                    <div v-if="entry.source === 'settings'" class="row justify-end">
                        <Btn size="sm" :disabled="acting" @click="setAdmin(entry)">{{ entry.is_admin ? 'Remove Admin' : 'Make Admin' }}<span class="sr"> for {{ entry.value }}</span></Btn>
                        <Btn size="sm" variant="danger-outline" icon="trash" :disabled="acting" @click="removing = entry">Remove<span class="sr"> {{ entry.value }}</span></Btn>
                    </div>
                </td>
            </tr>
        </DataTable>
        <EmptyState v-else title="Nobody can sign in" icon="lock">
            <p>The allowlist is empty, so every sign-in is refused. Add an entry below.</p>
        </EmptyState>

        <Panel title="Add entry">
            <form class="stack" @submit.prevent="add">
                <Segmented v-model="kind" :options="kindOptions" label="Entry kind" />
                <div class="row row--wrap row--top allow-fields">
                    <Field v-slot="{ id, describedBy, invalid }" :label="form.kind === 'email' ? 'Email address' : 'Username'" :error="errors.value?.[0]">
                        <input :id="id" v-model="form.value" class="input" :type="form.kind === 'email' ? 'email' : 'text'" required :aria-describedby="describedBy" :aria-invalid="invalid" />
                    </Field>
                    <Field
                        v-if="form.kind === 'username'"
                        v-slot="{ id, describedBy, invalid }"
                        label="Provider"
                        :hint="`Leave blank to match the primary provider only (${primaryLabel}).`"
                        :error="errors.provider?.[0]"
                        optional
                    >
                        <select :id="id" v-model="form.provider" class="select" :aria-describedby="describedBy" :aria-invalid="invalid">
                            <option value="">Primary provider</option>
                            <option v-for="provider in allowlist.providers" :key="provider" :value="provider">{{ provider }}</option>
                        </select>
                    </Field>
                </div>
                <p v-if="errors.kind?.[0]" class="error-text">{{ errors.kind[0] }}</p>
                <label class="row gap-8"><input v-model="form.is_admin" type="checkbox" /> <span>Admin <span class="muted">(sees every Incident, and manages sign-in, Agents and Purges)</span></span></label>
                <div class="row">
                    <Btn type="submit" variant="primary" icon="plus" :disabled="adding">Add entry</Btn>
                </div>
            </form>
        </Panel>
    </div>

    <ConfirmDialog :open="removing !== null" :title="removing ? `Remove ${removing.value}` : ''" confirm="Remove entry" :busy="acting" @confirm="remove" @close="removing = null">
        <p v-if="removing">{{ removing.value }} can no longer sign in. Their sessions and tokens end within 15 minutes.</p>
    </ConfirmDialog>
</template>

<style scoped>
.allow-fields { gap: 16px; }
.allow-fields > :deep(.field) { flex: 1 1 240px; max-width: 40ch; }
</style>
