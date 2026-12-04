<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

type Props = {
    clientId: number;
    contact?: App.Data.ContactData | null;
    languages: Array<{ value: string; label: string }>;
};

const props = withDefaults(defineProps<Props>(), { contact: null });
const open = defineModel<boolean>('open', { default: false });

// Inertia keeps the last saved values as defaults: always start from a blank form.
const blank = () => ({
    name: '',
    job_title: '',
    phone: '',
    phone_is_whatsapp: true,
    email: '',
    preferred_language: '' as string,
    is_primary: false,
    is_billing: false,
    is_technical: false,
    is_decision_maker: false,
    notes: '',
});
const form = useForm(blank());

const editing = computed(() => props.contact !== null);

// A number that could not be read is shown as it was typed (a valid one is shown
// formatted). The server keeps it as it is while it is sent back unchanged.
const oldPhone = computed(() => {
    const contact = props.contact;

    return contact?.phone && contact.phoneDisplay === contact.phone
        ? contact.phone
        : null;
});

// A landline (021…, 031…, 041…: 8 digits after the 0) is never on WhatsApp.
const landline = computed(() => {
    let digits = form.phone.replace(/\D/g, '');

    if (digits.startsWith('00')) {
        digits = digits.slice(2);
    }

    if (digits.startsWith('213')) {
        digits = digits.slice(3);
    }

    return /^0?[234]\d{7}$/.test(digits);
});

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.defaults(blank());
    form.reset();
    form.clearErrors();
    const contact = props.contact;

    if (!contact) {
        return;
    }

    form.name = contact.name;
    form.job_title = contact.jobTitle ?? '';
    form.phone = contact.phoneDisplay ?? '';
    form.phone_is_whatsapp = contact.phoneIsWhatsapp;
    form.email = contact.email ?? '';
    form.preferred_language = contact.preferredLanguage ?? '';
    form.is_primary = contact.isPrimary;
    form.is_billing = contact.isBilling;
    form.is_technical = contact.isTechnical;
    form.is_decision_maker = contact.isDecisionMaker;
    form.notes = contact.notes ?? '';
});

const roles = [
    { key: 'is_primary', label: 'Main contact' },
    { key: 'is_billing', label: 'Billing (gets payment reminders)' },
    { key: 'is_technical', label: 'Technical' },
    { key: 'is_decision_maker', label: 'Decides' },
] as const;

function submit() {
    form.transform((data) => ({
        ...data,
        preferred_language: data.preferred_language || null,
    }));

    if (props.contact) {
        form.patch(`/clients/${props.clientId}/contacts/${props.contact.id}`, {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });
        return;
    }

    form.post(`/clients/${props.clientId}/contacts`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="editing ? 'Edit contact' : 'New contact'"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['name', 'phone', 'email']"
        wide
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="contact-name">Name</Label>
                <Input
                    id="contact-name"
                    v-model="form.name"
                    autocomplete="off"
                />
                <InputError :message="form.errors.name" />
            </div>
            <div class="space-y-2">
                <Label for="contact-job">Job title (optional)</Label>
                <Input
                    id="contact-job"
                    v-model="form.job_title"
                    placeholder="Manager, accountant…"
                />
            </div>
            <div class="space-y-2">
                <Label for="contact-phone">Phone (optional)</Label>
                <Input
                    id="contact-phone"
                    v-model="form.phone"
                    inputmode="tel"
                    placeholder="0550 12 34 56"
                />
                <p
                    v-if="oldPhone && form.phone === oldPhone"
                    class="text-xs text-amber-700 dark:text-amber-400"
                >
                    Saved before numbers were checked. It is kept as it is until
                    you change it.
                </p>
                <InputError :message="form.errors.phone" />
                <div v-if="!landline" class="flex items-center gap-2">
                    <Checkbox
                        id="contact-whatsapp"
                        v-model="form.phone_is_whatsapp"
                    />
                    <Label for="contact-whatsapp" class="text-xs font-normal"
                        >On WhatsApp</Label
                    >
                </div>
            </div>
            <div class="space-y-2">
                <Label for="contact-email">Email (optional)</Label>
                <Input id="contact-email" v-model="form.email" type="email" />
                <InputError :message="form.errors.email" />
            </div>
            <div class="space-y-2">
                <Label for="contact-language">Language (optional)</Label>
                <select
                    id="contact-language"
                    v-model="form.preferred_language"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <option value="">Same as the client</option>
                    <option
                        v-for="language in props.languages"
                        :key="language.value"
                        :value="language.value"
                    >
                        {{ language.label }}
                    </option>
                </select>
            </div>
        </div>
        <fieldset class="space-y-2">
            <legend class="text-sm font-medium">Role</legend>
            <div class="grid gap-2 sm:grid-cols-2">
                <div
                    v-for="role in roles"
                    :key="role.key"
                    class="flex items-center gap-2"
                >
                    <Checkbox
                        :id="`contact-${role.key}`"
                        v-model="form[role.key]"
                    />
                    <Label :for="`contact-${role.key}`" class="font-normal">{{
                        role.label
                    }}</Label>
                </div>
            </div>
        </fieldset>
        <div class="space-y-2">
            <Label for="contact-notes">Notes (optional)</Label>
            <textarea
                id="contact-notes"
                v-model="form.notes"
                rows="2"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
    </FormDialog>
</template>
