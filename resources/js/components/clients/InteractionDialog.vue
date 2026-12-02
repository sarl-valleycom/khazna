<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import { toCalendarDate, toDateTimeInput } from '@/lib/format';

type Option = { value: string; label: string };

type Props = {
    clientId: number;
    contacts: App.Data.ContactData[];
    channels: Option[];
    outcomes: Option[];
    users: Array<{ id: number; name: string }>;
    initialChannel?: string;
};

const props = withDefaults(defineProps<Props>(), { initialChannel: 'call' });
const open = defineModel<boolean>('open', { default: false });
const page = usePage();

// Inertia keeps the last saved values as defaults: always start from a blank form.
const blank = () => ({
    channel: 'call',
    direction: 'outbound',
    contact_id: '' as string,
    occurred_at: toDateTimeInput(new Date()),
    summary: '',
    details: '',
    outcome: '' as string,
    follow_up_on: null as string | null,
    follow_up_user_id: '' as string,
});
const form = useForm(blank());

const current = computed(() =>
    props.contacts.filter((contact) => contact.leftOn === null),
);

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.defaults(blank());
    form.reset();
    form.clearErrors();
    form.channel = props.initialChannel;
    form.occurred_at = toDateTimeInput(new Date());
    form.follow_up_user_id = String(page.props.auth.user?.id ?? '');
    const primary = current.value.find((contact) => contact.isPrimary);
    form.contact_id = primary ? String(primary.id) : '';
});

function submit() {
    form.transform((data) => ({
        ...data,
        contact_id: data.contact_id || null,
        outcome: data.outcome || null,
        details: data.details || null,
        follow_up_user_id: data.follow_up_on
            ? data.follow_up_user_id || null
            : null,
    })).post(`/clients/${props.clientId}/interactions`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Log an interaction"
        description="A call, a WhatsApp exchange, a meeting or a visit: what was said, and what happens next."
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="[
            'summary',
            'occurred_at',
            'follow_up_on',
            'contact_id',
        ]"
        wide
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="space-y-2">
                <Label for="interaction-channel">How</Label>
                <select
                    id="interaction-channel"
                    v-model="form.channel"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <option
                        v-for="channel in props.channels"
                        :key="channel.value"
                        :value="channel.value"
                    >
                        {{ channel.label }}
                    </option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="interaction-direction">Who started it</Label>
                <select
                    id="interaction-direction"
                    v-model="form.direction"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <option value="outbound">We did</option>
                    <option value="inbound">They did</option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="interaction-at">When</Label>
                <Input
                    id="interaction-at"
                    v-model="form.occurred_at"
                    type="datetime-local"
                />
                <InputError :message="form.errors.occurred_at" />
            </div>
        </div>
        <div class="space-y-2">
            <Label for="interaction-contact">With</Label>
            <select
                id="interaction-contact"
                v-model="form.contact_id"
                class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <option value="">Nobody in particular</option>
                <option
                    v-for="contact in current"
                    :key="contact.id"
                    :value="String(contact.id)"
                >
                    {{ contact.name
                    }}<template v-if="contact.jobTitle">
                        ({{ contact.jobTitle }})</template
                    >
                </option>
            </select>
            <InputError :message="form.errors.contact_id" />
        </div>
        <div class="space-y-2">
            <Label for="interaction-summary">In one line</Label>
            <Input
                id="interaction-summary"
                v-model="form.summary"
                maxlength="255"
                placeholder="Agreed to renew in January, wants the invoice by email"
            />
            <InputError :message="form.errors.summary" />
        </div>
        <div class="space-y-2">
            <Label for="interaction-details">Details (optional)</Label>
            <textarea
                id="interaction-details"
                v-model="form.details"
                rows="3"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="space-y-2">
                <Label for="interaction-outcome">Outcome (optional)</Label>
                <select
                    id="interaction-outcome"
                    v-model="form.outcome"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <option value="">—</option>
                    <option
                        v-for="outcome in props.outcomes"
                        :key="outcome.value"
                        :value="outcome.value"
                    >
                        {{ outcome.label }}
                    </option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="interaction-follow-up"
                    >Follow up on (optional)</Label
                >
                <DateInput
                    id="interaction-follow-up"
                    v-model="form.follow_up_on"
                    placeholder="No follow-up"
                    :min="toCalendarDate(new Date())"
                />
                <InputError :message="form.errors.follow_up_on" />
            </div>
            <div v-if="form.follow_up_on" class="space-y-2">
                <Label for="interaction-follow-up-user">Who follows up</Label>
                <select
                    id="interaction-follow-up-user"
                    v-model="form.follow_up_user_id"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <option
                        v-for="user in props.users"
                        :key="user.id"
                        :value="String(user.id)"
                    >
                        {{ user.name }}
                    </option>
                </select>
            </div>
        </div>
    </FormDialog>
</template>
