<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';

type Props = {
    serviceId: number;
    kinds: Array<{ value: string; label: string }>;
    users: Array<{ id: number; name: string }>;
    initialKind?: string | null;
};

const props = withDefaults(defineProps<Props>(), { initialKind: null });
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    kind: 'custom',
    label: '',
    due_on: null as string | null,
    recurs: 'yearly',
    assigned_to: null as number | null,
});

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.clearErrors();
    form.kind = props.initialKind ?? 'custom';
    form.recurs = form.kind === 'custom' ? 'none' : 'yearly';
});

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';

function submit() {
    form.post(`/services/${props.serviceId}/deadlines`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Add a deadline"
        description="An expiry at a provider: registry, host, Apple, Google, a licence."
        submit-label="Add"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['kind', 'label', 'due_on', 'recurs', 'assigned_to']"
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="deadline-kind">What</Label>
                <select
                    id="deadline-kind"
                    v-model="form.kind"
                    :class="selectClass"
                >
                    <option
                        v-for="kind in props.kinds"
                        :key="kind.value"
                        :value="kind.value"
                    >
                        {{ kind.label }}
                    </option>
                </select>
                <InputError :message="form.errors.kind" />
            </div>
            <div class="space-y-2">
                <Label for="deadline-label">
                    Label
                    <span
                        v-if="form.kind !== 'custom'"
                        class="font-normal text-muted-foreground"
                        >(optional)</span
                    >
                </Label>
                <Input id="deadline-label" v-model="form.label" />
                <InputError :message="form.errors.label" />
            </div>
            <div class="space-y-2">
                <Label for="deadline-due-on">Date</Label>
                <DateInput id="deadline-due-on" v-model="form.due_on" />
                <InputError :message="form.errors.due_on" />
            </div>
            <div class="space-y-2">
                <Label for="deadline-recurs">Repeats</Label>
                <select
                    id="deadline-recurs"
                    v-model="form.recurs"
                    :class="selectClass"
                >
                    <option value="none">Once</option>
                    <option value="yearly">Every year</option>
                </select>
            </div>
            <div class="space-y-2 sm:col-span-2">
                <Label for="deadline-assigned">Who handles it</Label>
                <select
                    id="deadline-assigned"
                    v-model="form.assigned_to"
                    :class="selectClass"
                >
                    <option :value="null">The service's person</option>
                    <option
                        v-for="user in props.users"
                        :key="user.id"
                        :value="user.id"
                    >
                        {{ user.name }}
                    </option>
                </select>
                <InputError :message="form.errors.assigned_to" />
            </div>
        </div>
    </FormDialog>
</template>
