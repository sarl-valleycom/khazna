<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';
import { formatDate } from '@/lib/format';

type Props = {
    renewal: App.Data.RenewalRowData;
    reasons: Array<{ value: string; label: string }>;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    renewal_on: props.renewal.renewalOn,
    reason: '',
    note: '',
});

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.renewal_on = props.renewal.renewalOn;
    form.clearErrors();
});

const names = computed(() =>
    props.renewal.services.map((service) => service.name).join(', '),
);

function submit() {
    form.post(`/renewals/${props.renewal.contractId}/decline`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Client declined the renewal"
        :description="`${props.renewal.clientName}, renewal of ${formatDate(props.renewal.renewalOn)}.`"
        submit-label="Record the refusal"
        :processing="form.processing"
        :errors="form.errors"
        :submit-disabled="form.reason === ''"
        @submit="submit"
    >
        <div class="space-y-4 text-sm">
            <ul class="list-disc space-y-1 pl-5 text-muted-foreground">
                <li>The due of this renewal is canceled with the reason.</li>
                <li>The contract is canceled: no further dues.</li>
                <li
                    v-if="
                        props.renewal.services.length > 0 &&
                        props.renewal.canEndServices
                    "
                >
                    {{ names }} will end on
                    {{ formatDate(props.renewal.declineEndsOn)
                    }}{{
                        props.renewal.paidThrough &&
                        props.renewal.paidThrough ===
                            props.renewal.declineEndsOn
                            ? ', the last paid day'
                            : ''
                    }}, unless another contract pays for them.
                </li>
                <li
                    v-else-if="props.renewal.services.length > 0"
                    class="text-warning"
                >
                    {{ names }} stay live: ending them needs someone who manages
                    services.
                </li>
            </ul>

            <div class="space-y-2">
                <Label for="renewal-decline-reason">Why</Label>
                <select
                    id="renewal-decline-reason"
                    v-model="form.reason"
                    class="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm"
                >
                    <option value="" disabled>Choose a reason</option>
                    <option
                        v-for="reason in props.reasons"
                        :key="reason.value"
                        :value="reason.value"
                    >
                        {{ reason.label }}
                    </option>
                </select>
            </div>

            <div class="space-y-2">
                <Label for="renewal-decline-note">
                    Note
                    <span class="font-normal text-muted-foreground">{{
                        form.reason === 'other' ? '(required)' : '(optional)'
                    }}</span>
                </Label>
                <textarea
                    id="renewal-decline-note"
                    v-model="form.note"
                    rows="3"
                    class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
            </div>
        </div>
    </FormDialog>
</template>
