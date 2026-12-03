<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import { formatDate, toCalendarDate } from '@/lib/format';

type Props = {
    due: App.Data.DueRowData;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });
const page = usePage();
const today = computed(() => toCalendarDate(new Date()));

// Inertia keeps the last saved values as defaults: always start from a blank form.
const blank = () => ({
    amount_cents: null as number | null,
    paid_on: null as string | null,
    notes: '',
});
const form = useForm(blank());

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.defaults(blank());
    form.reset();
    form.clearErrors();
    form.amount_cents = props.due.remainingCents;
    // Most old payments were made when the period began; never a future date.
    const start = props.due.period ?? props.due.dueOn;
    form.paid_on = start !== null && start <= today.value ? start : today.value;
});

function submit() {
    form.post(`/dues/${props.due.id}/settle-before-khazna`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Paid before Khazna"
        :description="`Record that ${props.due.partyName} paid this due before Khazna existed${props.due.dueOn ? ` (due ${formatDate(props.due.dueOn)})` : ''}. It counts in the client's history and statement, never in cash balances or reports.`"
        submit-label="Record"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['amount_cents', 'paid_on', 'notes']"
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="settle-amount">Amount paid</Label>
                <MoneyInput
                    id="settle-amount"
                    v-model="form.amount_cents"
                    :symbol="page.props.settings.currencySymbol"
                />
                <InputError :message="form.errors.amount_cents" />
            </div>
            <div class="space-y-2">
                <Label for="settle-paid-on">Paid on</Label>
                <DateInput
                    id="settle-paid-on"
                    v-model="form.paid_on"
                    :max="today"
                />
                <InputError :message="form.errors.paid_on" />
            </div>
        </div>

        <div class="space-y-2">
            <Label for="settle-notes">Note (optional)</Label>
            <textarea
                id="settle-notes"
                v-model="form.notes"
                rows="2"
                placeholder="For example: paid in cash to the Ghardaia office in January"
                class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <InputError :message="form.errors.notes" />
        </div>
    </FormDialog>
</template>
