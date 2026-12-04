<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import InputError from '@/components/InputError.vue';
import { formatDate, toCalendarDate } from '@/lib/format';

type Props = {
    deadline: App.Data.ServiceDeadlineData;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ next_on: string | null; note: string }>({
    next_on: null,
    note: '',
});

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.next_on = props.deadline.proposedOn;
    form.clearErrors();
});

const yearly = computed(() => props.deadline.recurs === 'yearly');

// The new date must come after the one handled (HandleDeadline): the day after is the first.
const firstNewDate = computed(() =>
    toCalendarDate(
        new Date(Date.parse(`${props.deadline.dueOn}T12:00:00Z`) + 86_400_000),
    ),
);

function submit() {
    form.post(`/deadlines/${props.deadline.id}/handle`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="`${props.deadline.label}: handled`"
        :description="`${props.deadline.serviceName}, due ${formatDate(props.deadline.dueOn)}.`"
        submit-label="Mark handled"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['next_on']"
        @submit="submit"
    >
        <div class="space-y-4">
            <div class="space-y-2">
                <Label for="deadline-next-on">
                    New expiry date
                    <span
                        v-if="!yearly"
                        class="font-normal text-muted-foreground"
                        >(optional)</span
                    >
                </Label>
                <DateInput
                    id="deadline-next-on"
                    v-model="form.next_on"
                    :min="firstNewDate"
                />
                <p
                    v-if="props.deadline.proposedOn"
                    class="text-xs text-muted-foreground"
                >
                    The registry gives
                    {{ formatDate(props.deadline.proposedOn) }}.
                </p>
                <p v-else-if="yearly" class="text-xs text-muted-foreground">
                    It becomes the next deadline.
                </p>
                <InputError :message="form.errors.next_on" />
            </div>
            <div class="space-y-2">
                <Label for="deadline-note">
                    Note
                    <span class="font-normal text-muted-foreground"
                        >(optional)</span
                    >
                </Label>
                <textarea
                    id="deadline-note"
                    v-model="form.note"
                    rows="2"
                    class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
            </div>
        </div>
    </FormDialog>
</template>
