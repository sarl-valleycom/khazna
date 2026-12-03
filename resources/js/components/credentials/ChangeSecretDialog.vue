<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import SecretInput from '@/components/credentials/SecretInput.vue';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

/**
 * "Change secret" (VLT-06): the new value replaces the old one, which is not kept. Its date
 * restarts the rotation period and the timeline says the secret changed (never to what).
 */
type Props = {
    credential: App.Data.CredentialData;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ secret: '' });

watch(open, () => {
    form.reset();
    form.clearErrors();
});

function submit() {
    form.put(`/credentials/${props.credential.id}/secret`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
        onFinish: () => form.reset(),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="`Change the secret of ${props.credential.label}`"
        description="Change it at the provider first, then store the new one here."
        submit-label="Change secret"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['secret']"
        @submit="submit"
    >
        <div class="space-y-2">
            <Label for="credential-new-secret">New secret</Label>
            <SecretInput
                id="credential-new-secret"
                v-model="form.secret"
                :multiline="props.credential.multiline"
            />
            <InputError :message="form.errors.secret" />
        </div>
    </FormDialog>
</template>
