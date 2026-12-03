<script setup lang="ts">
import { watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import { formatDate } from '@/lib/format';

/**
 * Changes what an open due asks for, with a reason (BIL-04). Used after a contract's lines
 * change: dues generated before keep their amount until someone decides here.
 */
type Props = {
    due: App.Data.DueRowData;
    /** The amount to propose, usually the contract's current amount. */
    suggestedCents?: number | null;
};

const props = withDefaults(defineProps<Props>(), { suggestedCents: null });
const open = defineModel<boolean>('open', { default: false });
const page = usePage();

const form = useForm({ amount_cents: null as number | null, reason: '' });

watch(
    open,
    (value) => {
        if (!value) {
            return;
        }

        form.reset();
        form.clearErrors();
        form.amount_cents = props.suggestedCents ?? props.due.amountDueCents;
        form.reason =
            props.suggestedCents !== null &&
            props.suggestedCents !== props.due.amountDueCents
                ? 'The contract changed after this due was generated.'
                : '';
    },
    { immediate: true },
);

function submit() {
    form.patch(`/dues/${props.due.id}/amount`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Adjust the amount"
        :description="`What the due ${props.due.dueOn ? `of ${formatDate(props.due.dueOn)}` : ''} asks for. Never less than what was already paid on it. The change and its reason appear on the timeline.`"
        submit-label="Adjust"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['amount_cents', 'reason']"
        @submit="submit"
    >
        <div class="space-y-2">
            <Label for="due-adjust-amount">New amount</Label>
            <MoneyInput
                id="due-adjust-amount"
                v-model="form.amount_cents"
                :symbol="page.props.settings.currencySymbol"
            />
            <InputError :message="form.errors.amount_cents" />
        </div>
        <div class="space-y-2">
            <Label for="due-adjust-reason">Why</Label>
            <textarea
                id="due-adjust-reason"
                v-model="form.reason"
                rows="2"
                class="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <InputError :message="form.errors.reason" />
        </div>
    </FormDialog>
</template>
