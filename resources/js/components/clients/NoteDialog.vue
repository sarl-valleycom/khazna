<script setup lang="ts">
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

type Props = {
    clientId: number;
    kinds: Array<{ value: string; label: string }>;
    initialKind?: string;
    /** Where the note is saved; a service page saves it on the service. */
    action?: string | null;
};

const props = withDefaults(defineProps<Props>(), {
    initialKind: 'note',
    action: null,
});
const open = defineModel<boolean>('open', { default: false });

// Inertia keeps the last saved values as defaults: always start from a blank form.
const blank = () => ({ kind: 'note', body: '', pinned: false });
const form = useForm(blank());

watch(open, (value) => {
    if (value) {
        form.defaults(blank());
        form.reset();
        form.clearErrors();
        form.kind = props.initialKind;
    }
});

const hints: Record<string, string> = {
    note: 'Something worth knowing later. Only the team sees it.',
    decision:
        'Something agreed with the client or decided about them. It becomes a key moment.',
    warning:
        'Shown as a banner at the top of the client page until removed. For example: "Always call the manager, not the accountant".',
    runbook:
        'How this service is set up: where it runs, how to deploy it, what to check when it breaks. Never a password or a key.',
};

function submit() {
    form.post(props.action ?? `/clients/${props.clientId}/notes`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Add a note"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['body']"
        @submit="submit"
    >
        <div class="space-y-2">
            <Label for="note-kind">Kind</Label>
            <select
                id="note-kind"
                v-model="form.kind"
                class="flex h-9 w-full rounded-md border border-input bg-transparent px-3 py-1 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                <option
                    v-for="kind in props.kinds"
                    :key="kind.value"
                    :value="kind.value"
                >
                    {{ kind.label }}
                </option>
            </select>
            <p class="text-xs text-muted-foreground">{{ hints[form.kind] }}</p>
        </div>
        <div class="space-y-2">
            <Label for="note-body">Text</Label>
            <textarea
                id="note-body"
                v-model="form.body"
                rows="4"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <InputError :message="form.errors.body" />
        </div>
        <div v-if="form.kind !== 'warning'" class="flex items-center gap-2">
            <Checkbox id="note-pinned" v-model="form.pinned" />
            <Label for="note-pinned">Pin it on the overview</Label>
        </div>
    </FormDialog>
</template>
