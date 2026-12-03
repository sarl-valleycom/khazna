<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

type Props = {
    deadline: App.Data.ServiceDeadlineData;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ reason: '' });

watch(open, (value) => {
    if (value) {
        form.reset();
        form.clearErrors();
    }
});

function submit() {
    form.post(`/deadlines/${props.deadline.id}/dismiss`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="`Dismiss: ${props.deadline.label}`"
        :description="`${props.deadline.serviceName}. Nobody will be reminded of it again.`"
        submit-label="Dismiss"
        :processing="form.processing"
        :errors="form.errors"
        :submit-disabled="form.reason.trim() === ''"
        @submit="submit"
    >
        <div class="space-y-2">
            <Label for="deadline-dismiss-reason">Why</Label>
            <textarea
                id="deadline-dismiss-reason"
                v-model="form.reason"
                rows="2"
                placeholder="The client renews it himself"
                class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
    </FormDialog>
</template>
