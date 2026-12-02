<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';
import { toCalendarDate } from '@/lib/format';

type Props = { clientId: number };

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });
const today = toCalendarDate(new Date());

// Inertia keeps the last saved values as defaults: always start from a blank form.
const blank = () => ({
    title: '',
    description: '',
    date: '',
    precision: 'year',
});
const form = useForm(blank());

watch(open, (value) => {
    if (value) {
        form.defaults(blank());
        form.reset();
        form.clearErrors();
    }
});

function submit() {
    form.transform((data) => ({
        ...data,
        description: data.description || null,
    })).post(`/clients/${props.clientId}/history`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Add a past event"
        description="Something that happened before Khazna, or that nobody recorded at the time. Date it as precisely as you know it."
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['title', 'date', 'precision']"
        @submit="submit"
    >
        <div class="space-y-2">
            <Label for="past-title">What happened</Label>
            <Input
                id="past-title"
                v-model="form.title"
                maxlength="200"
                placeholder="First website delivered"
            />
            <InputError :message="form.errors.title" />
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="past-date">When</Label>
                <!-- Native field: the year can be typed, often years back. -->
                <Input
                    id="past-date"
                    v-model="form.date"
                    type="date"
                    :max="today"
                />
                <InputError :message="form.errors.date" />
            </div>
            <div class="space-y-2">
                <Label for="past-precision">Known to the</Label>
                <select
                    id="past-precision"
                    v-model="form.precision"
                    class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <option value="day">Day</option>
                    <option value="month">Month</option>
                    <option value="year">Year</option>
                </select>
            </div>
        </div>
        <div class="space-y-2">
            <Label for="past-description">Details (optional)</Label>
            <textarea
                id="past-description"
                v-model="form.description"
                rows="3"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
    </FormDialog>
</template>
