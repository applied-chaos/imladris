<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AvatarCropper from '@/components/account/AvatarCropper.vue';
import Alert from '@/components/ui/Alert.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Btn from '@/components/ui/Btn.vue';
import Field from '@/components/ui/Field.vue';
import PageHeader from '@/components/ui/PageHeader.vue';
import Panel from '@/components/ui/Panel.vue';
import { toast } from '@/components/ui/toast';
import GlobalLayout from '@/layouts/GlobalLayout.vue';
import { ApiError, api } from '@/lib/api';
import { capitalise, errorMessage, formatBytes } from '@/lib/format';
import { upload } from '@/lib/upload';

defineOptions({ layout: GlobalLayout });

const props = defineProps<{ account: App.Data.AccountData }>();

type Choice = App.Accounts.AvatarChoice;
const MAX_PICK_BYTES = 20 * 1024 * 1024;

const account = ref(props.account);
const name = ref(props.account.preferred_name ?? '');
const nameError = ref('');
const saving = ref(false);
const picked = ref<File | null>(null);
const sending = ref(false);
const sent = ref(0);
const avatarError = ref('');
const fileInput = ref<HTMLInputElement | null>(null);

const trimmed = computed(() => name.value.trim());
const dirty = computed(() => trimmed.value !== (account.value.preferred_name ?? ''));
const choices = computed<{ value: Choice; label: string; src: string | null }[]>(() => [
    ...(account.value.provider_avatar_url ? [{ value: 'provider' as const, label: 'Sign-in picture', src: account.value.provider_avatar_url }] : []),
    ...(account.value.upload_avatar_url ? [{ value: 'upload' as const, label: 'Uploaded', src: account.value.upload_avatar_url }] : []),
    { value: 'none', label: 'Initials', src: null },
]);

const providerLabels: Record<string, string> = { oidc: 'OIDC', github: 'GitHub', google: 'Google', dev: 'Development' };
const providerLabel = (provider: string): string => providerLabels[provider] ?? capitalise(provider);

/** The top bar reads the shared `auth.user`; reload just that. */
function adopt(next: App.Data.AccountData): void {
    account.value = next;
    name.value = next.preferred_name ?? '';
    router.reload({ only: ['auth'] });
}

async function saveName(clear: boolean): Promise<void> {
    nameError.value = '';
    saving.value = true;
    try {
        adopt(await api.patch<App.Data.AccountData>('/api/v1/account', { preferred_name: clear ? null : trimmed.value }));
        toast(clear ? 'Now showing your sign-in name.' : 'Display name saved.');
    } catch (error) {
        nameError.value = error instanceof ApiError ? (error.firstError('preferred_name') ?? error.message) : errorMessage(error);
    } finally {
        saving.value = false;
    }
}

async function choose(choice: Choice): Promise<void> {
    avatarError.value = '';
    try {
        adopt(await api.patch<App.Data.AccountData>('/api/v1/account', { avatar_choice: choice }));
    } catch (error) {
        avatarError.value = errorMessage(error);
    }
}

function pick(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0];
    avatarError.value = '';
    if (file === undefined) {
        return;
    }
    if (!file.type.startsWith('image/') || file.type === 'image/svg+xml') {
        avatarError.value = 'Choose a PNG, JPEG, GIF or WebP image.';
    } else if (file.size > MAX_PICK_BYTES) {
        avatarError.value = `That image is over ${formatBytes(MAX_PICK_BYTES)}.`;
    } else {
        picked.value = file;
    }
    (event.target as HTMLInputElement).value = '';
}

async function send(blob: Blob): Promise<void> {
    sending.value = true;
    sent.value = 0;
    avatarError.value = '';
    const body = new FormData();
    body.append('image', blob, 'avatar.png');
    try {
        adopt(await upload<App.Data.AccountData>('POST', '/api/v1/account/avatar', body, { onProgress: (p) => (sent.value = Math.round((p.loaded / p.total) * 100)) }));
        picked.value = null;
        toast('Avatar updated.');
    } catch (error) {
        avatarError.value = error instanceof ApiError ? (error.firstError('image') ?? error.message) : errorMessage(error);
    } finally {
        sending.value = false;
    }
}

async function removeUpload(): Promise<void> {
    avatarError.value = '';
    try {
        adopt(await api.delete<App.Data.AccountData>('/api/v1/account/avatar'));
        toast('Uploaded avatar removed.');
    } catch (error) {
        avatarError.value = errorMessage(error);
    }
}
</script>

<template>
    <div class="measure">
        <PageHeader title="User settings" />
        <div class="stack">
            <Panel title="Profile">
                <form class="stack" @submit.prevent="saveName(false)">
                    <Field label="Display name" :error="nameError || undefined" :hint="`Shown to other people instead of ${account.provider_name}, the name your sign-in provider gives.`">
                        <template #default="{ id, describedBy, invalid }">
                            <input :id="id" v-model="name" class="input input--name" :class="{ 'is-invalid': invalid }" :aria-describedby="describedBy" :aria-invalid="invalid" maxlength="100" autocomplete="name" :placeholder="account.provider_name" />
                        </template>
                    </Field>
                    <p class="muted">Username <code>{{ account.username }}</code> comes from your sign-in and cannot be changed here.</p>
                    <div class="row">
                        <Btn variant="primary" type="submit" :disabled="saving || !dirty || trimmed === ''">Save</Btn>
                        <Btn :disabled="saving || account.preferred_name === null" @click="saveName(true)">Use my sign-in name</Btn>
                    </div>
                </form>
            </Panel>

            <Panel title="Avatar">
                <div class="stack">
                    <Alert v-if="avatarError" tone="bad">{{ avatarError }}</Alert>
                    <template v-if="picked === null">
                        <div class="row">
                            <Avatar :username="account.username" :src="account.avatar_url" xl />
                            <span class="muted">Shown in the top bar and beside your name.</span>
                        </div>
                        <fieldset class="avatar-choices"><legend class="sr">Avatar to show</legend>
                            <button v-for="option in choices" :key="option.value" type="button" class="avatar-choice" :aria-pressed="account.avatar_choice === option.value" @click="choose(option.value)">
                                <Avatar :username="account.username" :src="option.src" xl />
                                {{ option.label }}
                            </button>
                        </fieldset>
                        <div class="row">
                            <input ref="fileInput" class="sr" type="file" accept="image/png,image/jpeg,image/gif,image/webp" aria-label="Choose an image to upload" @change="pick" />
                            <Btn icon="upload" @click="fileInput?.click()">Upload a picture</Btn>
                            <Btn v-if="account.upload_avatar_url" variant="danger-outline" icon="trash" @click="removeUpload">Remove uploaded picture</Btn>
                        </div>
                    </template>
                    <template v-else>
                        <AvatarCropper :file="picked" @cropped="send" @cancel="picked = null" />
                        <p v-if="sending" class="muted" role="status">Uploading, {{ sent }}%</p>
                    </template>
                </div>
            </Panel>

            <Panel title="Sign-in identities">
                <p v-if="account.identities.length === 0" class="muted">No sign-in identities are linked to this account.</p>
                <ul v-else class="identity-list">
                    <li v-for="identity in account.identities" :key="`${identity.provider}:${identity.username}`">
                        <strong>{{ providerLabel(identity.provider) }}</strong> <span class="muted">as</span> <code>{{ identity.username }}</code>
                    </li>
                </ul>
            </Panel>
        </div>
    </div>
</template>
