<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import SecretInput from '@/components/credentials/SecretInput.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';

/**
 * Add or edit a credential (VLT-05, VLT-06). On edit the secret is not there at all: a
 * new one goes through "Change secret". Accounts that would affect many clients stay in
 * the password manager; here a secure note says where (08.6).
 */
type Props = {
    clientId: number;
    vault: App.Data.VaultPanelData;
    credential?: App.Data.CredentialData | null;
    /** On a service page: the credential belongs to that service. */
    serviceId?: number | null;
};

const props = withDefaults(defineProps<Props>(), {
    credential: null,
    serviceId: null,
});
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    label: '',
    kind: 'login',
    service_id: null as number | null,
    url: '',
    username: '',
    owner: 'us',
    sensitivity: 'normal',
    // A string, as typed: empty means never (the server reads "" as null).
    rotate_every_days: '',
    expires_on: null as string | null,
    secret: '',
});

const editing = computed(() => props.credential !== null);
const multiline = computed(
    () =>
        props.vault.kinds.find((kind) => kind.value === form.kind)?.multiline ??
        false,
);

// True while the dialog loads a credential's values: they are not a choice the person made.
let filling = false;

watch(open, (value) => {
    form.clearErrors();

    if (!value) {
        // Never keep a typed secret once the dialog is closed.
        form.secret = '';

        return;
    }

    const credential = props.credential;
    filling = true;
    form.defaults({
        label: credential?.label ?? '',
        kind: credential?.kind ?? 'login',
        service_id: credential?.serviceId ?? props.serviceId,
        url: credential?.url ?? '',
        username: credential?.username ?? '',
        owner: credential?.owner ?? 'us',
        sensitivity: credential?.sensitivity ?? 'normal',
        rotate_every_days: credential?.rotateEveryDays?.toString() ?? '',
        expires_on: credential?.expiresOn ?? null,
        secret: '',
    });
    form.reset();
    filling = false;
});

// Choosing high sensitivity suggests a rotation, unless one is set. Only when the person
// chooses it: opening a high credential saved with "never" must not change it (synchronous,
// so the values loaded above are seen while `filling` is still true).
watch(
    () => form.sensitivity,
    (level) => {
        if (!filling && level === 'high' && form.rotate_every_days === '') {
            form.rotate_every_days = String(props.vault.suggestedRotationDays);
        }
    },
    { flush: 'sync' },
);

// Not inline: a "//" in a template attribute trips vue-tsc.
const urlPlaceholder = 'https://…';

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            form.secret = '';
            open.value = false;
        },
        onFinish: () => {
            if (!open.value) {
                form.secret = '';
            }
        },
    };

    if (props.credential) {
        form.transform((data) => {
            // eslint-disable-next-line @typescript-eslint/no-unused-vars
            const { secret, ...fields } = data;

            return fields;
        }).patch(`/credentials/${props.credential.id}`, options);

        return;
    }

    form.transform((data) => data).post(
        `/clients/${props.clientId}/credentials`,
        options,
    );
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="
            editing ? `Edit ${props.credential?.label}` : 'Add a credential'
        "
        :description="
            editing
                ? 'The secret is not shown or changed here: use Change secret.'
                : 'Admin access we hold for this client. The secret is encrypted before it is stored, and only revealed one at a time.'
        "
        :submit-label="editing ? 'Save' : 'Add'"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="[
            'label',
            'kind',
            'service_id',
            'url',
            'username',
            'owner',
            'sensitivity',
            'rotate_every_days',
            'expires_on',
            'secret',
        ]"
        wide
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="credential-label">Label</Label>
                <Input
                    id="credential-label"
                    v-model="form.label"
                    placeholder="cPanel, WordPress admin, SFTP…"
                />
                <InputError :message="form.errors.label" />
            </div>
            <div class="space-y-2">
                <Label for="credential-kind">Kind</Label>
                <select
                    id="credential-kind"
                    v-model="form.kind"
                    :class="selectClass"
                >
                    <option
                        v-for="kind in props.vault.kinds"
                        :key="kind.value"
                        :value="kind.value"
                    >
                        {{ kind.label }}
                    </option>
                </select>
                <InputError :message="form.errors.kind" />
            </div>
            <div
                v-if="props.serviceId === null && props.vault.services.length"
                class="space-y-2 sm:col-span-2"
            >
                <Label for="credential-service">Service</Label>
                <select
                    id="credential-service"
                    v-model="form.service_id"
                    :class="selectClass"
                >
                    <option :value="null">The client as a whole</option>
                    <option
                        v-for="choice in props.vault.services"
                        :key="choice.id"
                        :value="choice.id"
                    >
                        {{ choice.name }}
                    </option>
                </select>
                <InputError :message="form.errors.service_id" />
            </div>
            <div class="space-y-2">
                <Label for="credential-url">Address</Label>
                <Input
                    id="credential-url"
                    v-model="form.url"
                    :placeholder="urlPlaceholder"
                />
                <InputError :message="form.errors.url" />
            </div>
            <div class="space-y-2">
                <Label for="credential-username">Username</Label>
                <Input
                    id="credential-username"
                    v-model="form.username"
                    autocomplete="off"
                />
                <InputError :message="form.errors.username" />
            </div>
            <div v-if="!editing" class="space-y-2 sm:col-span-2">
                <Label for="credential-secret">{{
                    form.kind === 'secure_note'
                        ? 'Note (where the account is kept, never its password)'
                        : 'Secret'
                }}</Label>
                <SecretInput
                    id="credential-secret"
                    v-model="form.secret"
                    :multiline="multiline"
                />
                <InputError :message="form.errors.secret" />
            </div>
            <div class="space-y-2">
                <Label for="credential-owner">Whose account</Label>
                <select
                    id="credential-owner"
                    v-model="form.owner"
                    :class="selectClass"
                >
                    <option
                        v-for="owner in props.vault.owners"
                        :key="owner.value"
                        :value="owner.value"
                    >
                        {{ owner.label }}
                    </option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="credential-sensitivity">Sensitivity</Label>
                <select
                    id="credential-sensitivity"
                    v-model="form.sensitivity"
                    :class="selectClass"
                >
                    <option
                        v-for="level in props.vault.sensitivities"
                        :key="level.value"
                        :value="level.value"
                    >
                        {{ level.label }}
                    </option>
                </select>
                <p class="text-xs text-muted-foreground">
                    High: a reason is asked each time it is revealed.
                </p>
            </div>
            <div class="space-y-2">
                <Label for="credential-rotate">Change it every (days)</Label>
                <Input
                    id="credential-rotate"
                    v-model="form.rotate_every_days"
                    type="number"
                    min="1"
                    placeholder="Never"
                />
                <InputError :message="form.errors.rotate_every_days" />
            </div>
            <div class="space-y-2">
                <Label for="credential-expires">Expires on</Label>
                <DateInput id="credential-expires" v-model="form.expires_on" />
                <InputError :message="form.errors.expires_on" />
            </div>
        </div>
    </FormDialog>
</template>
