<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';

/**
 * Adding a deadline to a service, or correcting one still to handle: its date, label or who
 * handles it. Its kind and whether it repeats stay as they are.
 */
type Props = {
    serviceId: number;
    kinds?: Array<{ value: string; label: string }>;
    users: Array<{ id: number; name: string }>;
    initialKind?: string | null;
    /** Given, the form corrects this deadline instead of adding one. */
    deadline?: App.Data.ServiceDeadlineData | null;
};

const props = withDefaults(defineProps<Props>(), {
    kinds: () => [],
    initialKind: null,
    deadline: null,
});
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    kind: 'custom',
    label: '',
    due_on: null as string | null,
    recurs: 'yearly',
    assigned_to: null as number | null,
});

const editing = computed(() => props.deadline !== null);

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.clearErrors();

    if (props.deadline) {
        form.kind = props.deadline.kind;
        form.label = props.deadline.label;
        form.due_on = props.deadline.dueOn;
        form.recurs = props.deadline.recurs;
        form.assigned_to = props.deadline.assignedTo;

        return;
    }

    form.kind = props.initialKind ?? 'custom';
    form.recurs = form.kind === 'custom' ? 'none' : 'yearly';
});

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    if (props.deadline) {
        form.transform(({ label, due_on, assigned_to }) => ({
            label,
            due_on,
            assigned_to,
        })).patch(`/deadlines/${props.deadline.id}`, options);

        return;
    }

    form.transform((data) => data).post(
        `/services/${props.serviceId}/deadlines`,
        options,
    );
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="editing ? 'Change the deadline' : 'Add a deadline'"
        :description="
            props.deadline
                ? `${props.deadline.serviceName}: correct its date, its label or who handles it.`
                : 'An expiry at a provider: registry, host, Apple, Google, a licence.'
        "
        :submit-label="editing ? 'Save' : 'Add'"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['kind', 'label', 'due_on', 'recurs', 'assigned_to']"
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="deadline-kind">What</Label>
                <Input
                    v-if="props.deadline"
                    id="deadline-kind"
                    :model-value="props.deadline.kindLabel"
                    disabled
                />
                <select
                    v-else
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
            <div v-if="!editing" class="space-y-2">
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
