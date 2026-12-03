<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

/**
 * Removing a credential (VLT-15, VLT-16): when it is no longer ours to hold, or once it was
 * handed over to the client. It leaves the list; its access history stays.
 */
type Props = {
    credential: App.Data.CredentialData;
    /** Opened after a handover: the box is ticked. */
    handedOver?: boolean;
};

const props = withDefaults(defineProps<Props>(), { handedOver: false });
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ handover: false, note: '' });

watch(
    open,
    (value) => {
        if (value) {
            form.reset();
            form.clearErrors();
            form.handover = props.handedOver;
        }
    },
    { immediate: true },
);

function submit() {
    form.transform((data) => ({
        handover: data.handover,
        note: data.note.trim() === '' ? null : data.note,
    })).delete(`/credentials/${props.credential.id}`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="`Remove ${props.credential.label}`"
        description="It leaves the vault. Who revealed it and when stays in the access log."
        submit-label="Remove"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['note']"
        @submit="submit"
    >
        <label class="flex items-start gap-2 text-sm">
            <Checkbox v-model="form.handover" class="mt-0.5" />
            <span>
                Handed over to the client
                <span class="block text-xs text-muted-foreground"
                    >Sent through the channel agreed with them. There is no bulk
                    export of secrets.</span
                >
            </span>
        </label>
        <div class="space-y-2">
            <Label for="credential-remove-note">Note</Label>
            <textarea
                id="credential-remove-note"
                v-model="form.note"
                rows="2"
                maxlength="500"
                class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                placeholder="Optional: to whom, how"
            />
            <InputError :message="form.errors.note" />
        </div>
    </FormDialog>
</template>
