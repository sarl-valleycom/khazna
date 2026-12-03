<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import type { Transition } from '@/components/services/types';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { toCalendarDate } from '@/lib/format';

/**
 * One step in a service's life (SVC-05). Ending it proposes what happens to its billing;
 * a person confirms (architecture.md section 6).
 */
type Props = {
    serviceId: number;
    serviceName: string;
    transition: Transition | null;
    endReasons: Array<{ value: string; label: string }>;
    /** Running contracts on which this service is the only line. */
    soleContracts: Array<{ name: string }>;
    /** Running contracts that bill this service with other things. */
    sharedContracts: Array<{ name: string }>;
    /** Whether the viewer sees billing at all: without it, billing is left as it is. */
    canSeeMoney: boolean;
    /** The provider dates to ask when it goes live (DL-01). */
    deadlinePrompts?: Array<{ kind: string; label: string }>;
    /** A reason to start from, e.g. a suspension for non-payment (SUS-01). */
    initialReason?: string;
    /** Its credentials, counted only for someone with vault access (VLT-15). */
    credentialsCount?: number;
};

const props = withDefaults(defineProps<Props>(), {
    deadlinePrompts: () => [],
    initialReason: '',
    credentialsCount: 0,
});
const open = defineModel<boolean>('open', { default: false });
const today = toCalendarDate(new Date());

const form = useForm({
    transition: '',
    effective_on: today as string | null,
    reason: '',
    end_reason: null as string | null,
    cancel_contract: true,
    deadlines: {} as Record<string, string | null>,
    credentials: 'keep' as 'keep' | 'remove',
});

useClearErrorsOnEdit(form);

watch(open, (value) => {
    if (!value || !props.transition) {
        return;
    }

    form.reset();
    form.clearErrors();
    form.transition = props.transition.value;
    form.effective_on = toCalendarDate(new Date());
    form.reason = props.initialReason;
});

const ending = computed(() => props.transition?.value === 'end');
const goingLive = computed(
    () =>
        props.transition?.value === 'activate' ||
        props.transition?.value === 'reactivate',
);

const verbs: Record<string, string> = {
    start: 'Work started on',
    activate: 'Live since',
    suspend: 'Suspended on',
    resume: 'Back on',
    end: 'Ended on',
    reactivate: 'Back on',
};

const hints: Record<string, string> = {
    start: 'Work on it has begun: set-up, development or transfer.',
    activate:
        'It is delivered and running for the client. A warranty starts today if its product has one.',
    suspend:
        'Stopped for now, for example for non-payment. Say why: it shows on the timeline.',
    resume: 'Running again.',
    end: 'It stops for good. It stays on the client with its history and can be brought back.',
    reactivate:
        'It runs again after it ended. The gap stays visible in its history. Say why.',
};

function submit() {
    form.transform((data) => ({
        transition: data.transition,
        effective_on: data.effective_on,
        reason: data.reason.trim() === '' ? null : data.reason,
        ...(ending.value
            ? {
                  end_reason: data.end_reason,
                  cancel_contract: data.cancel_contract,
                  ...(props.credentialsCount > 0
                      ? { credentials: data.credentials }
                      : {}),
              }
            : {}),
        ...(goingLive.value ? { deadlines: data.deadlines } : {}),
    })).post(`/services/${props.serviceId}/status`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="`${props.transition?.label ?? ''}: ${props.serviceName}`"
        :description="props.transition ? hints[props.transition.value] : ''"
        :submit-label="props.transition?.label ?? 'Save'"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['effective_on', 'reason', 'end_reason']"
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="status-effective-on">{{
                    props.transition ? verbs[props.transition.value] : 'On'
                }}</Label>
                <DateInput
                    id="status-effective-on"
                    v-model="form.effective_on"
                    :max="today"
                />
                <InputError :message="form.errors.effective_on" />
            </div>
            <div v-if="ending" class="space-y-2">
                <Label for="status-end-reason">Why it ends</Label>
                <select
                    id="status-end-reason"
                    v-model="form.end_reason"
                    class="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm"
                >
                    <option :value="null" disabled>Choose a reason</option>
                    <option
                        v-for="reason in props.endReasons"
                        :key="reason.value"
                        :value="reason.value"
                    >
                        {{ reason.label }}
                    </option>
                </select>
                <InputError :message="form.errors.end_reason" />
            </div>
        </div>

        <div
            v-if="goingLive && props.deadlinePrompts.length > 0"
            class="grid gap-4 sm:grid-cols-2"
        >
            <div
                v-for="prompt in props.deadlinePrompts"
                :key="prompt.kind"
                class="space-y-2"
            >
                <Label :for="`status-deadline-${prompt.kind}`">
                    {{ prompt.label }}
                    <span class="font-normal text-muted-foreground"
                        >(if known)</span
                    >
                </Label>
                <DateInput
                    :id="`status-deadline-${prompt.kind}`"
                    v-model="form.deadlines[prompt.kind]"
                />
                <InputError
                    :message="
                        (form.errors as Record<string, string>)[
                            `deadlines.${prompt.kind}`
                        ]
                    "
                />
            </div>
        </div>

        <div class="space-y-2">
            <Label for="status-reason">{{
                props.transition?.needsReason ? 'Why' : 'Note (optional)'
            }}</Label>
            <textarea
                id="status-reason"
                v-model="form.reason"
                rows="2"
                class="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <InputError :message="form.errors.reason" />
        </div>

        <template v-if="ending">
            <div
                v-if="
                    !props.canSeeMoney &&
                    (props.soleContracts.length > 0 ||
                        props.sharedContracts.length > 0)
                "
                class="rounded-lg border bg-muted/40 px-3 py-2 text-sm text-muted-foreground"
            >
                Its billing is left as it is: someone with access to contracts
                decides what to do with it.
            </div>
            <template v-else>
                <div
                    v-if="props.soleContracts.length > 0"
                    class="flex items-start gap-2 rounded-lg border bg-muted/30 p-3"
                >
                    <Checkbox
                        id="status-cancel-contract"
                        v-model="form.cancel_contract"
                        class="mt-0.5"
                    />
                    <div>
                        <Label for="status-cancel-contract"
                            >Cancel
                            {{
                                props.soleContracts
                                    .map((contract) => contract.name)
                                    .join(', ')
                            }}
                            too</Label
                        >
                        <p class="text-xs text-muted-foreground">
                            This service is all it bills. Its unpaid dues
                            falling after today are canceled; dues already due
                            stay to be collected. Unchecked, the contract keeps
                            billing.
                        </p>
                    </div>
                </div>
                <p
                    v-if="props.sharedContracts.length > 0"
                    class="rounded-lg border bg-muted/30 px-3 py-2 text-sm text-muted-foreground"
                >
                    Its line is removed from
                    {{
                        props.sharedContracts
                            .map((contract) => contract.name)
                            .join(', ')
                    }}, which keeps billing the rest. Dues already generated
                    keep their amount and can be adjusted on the contract.
                </p>
            </template>

            <fieldset
                v-if="props.credentialsCount > 0"
                class="space-y-2 rounded-lg border bg-muted/30 p-3"
            >
                <legend class="px-1 text-sm font-medium">
                    {{
                        props.credentialsCount === 1
                            ? 'Its credential'
                            : `Its ${props.credentialsCount} credentials`
                    }}
                </legend>
                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="form.credentials"
                        type="radio"
                        value="keep"
                        class="mt-1"
                    />
                    <span
                        >Keep them to hand over to the client
                        <span class="block text-xs text-muted-foreground"
                            >Each one is revealed for the handover, sent through
                            the channel agreed with the client, then
                            removed.</span
                        ></span
                    >
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input
                        v-model="form.credentials"
                        type="radio"
                        value="remove"
                        class="mt-1"
                    />
                    <span
                        >Remove them now
                        <span class="block text-xs text-muted-foreground"
                            >They leave the vault; who saw them stays in the
                            access log.</span
                        ></span
                    >
                </label>
            </fieldset>
        </template>
    </FormDialog>
</template>
