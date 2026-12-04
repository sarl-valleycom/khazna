<script setup lang="ts">
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

type Props = {
    contractId: number;
    status: App.Enums.ContractStatus;
    /** The live services only this contract bills, offered for ending when it is canceled. */
    services?: { id: number; name: string }[];
};

const props = withDefaults(defineProps<Props>(), {
    services: () => [],
});

const open = ref(false);
const target = ref<'active' | 'paused' | 'canceled'>('paused');
const form = useForm({
    status: 'paused',
    reason: '',
    end_services: true,
});

const asking = computed(() => {
    switch (target.value) {
        case 'active':
            return 'Resume';
        case 'paused':
            return 'Pause';
        default:
            return 'Cancel';
    }
});

const description = computed(() => {
    switch (target.value) {
        case 'active':
            return 'Resuming starts billing again from today, and the upcoming dues the pause canceled come back.';
        case 'paused':
            return 'Pausing stops new dues. Open future dues are canceled; paid dues are unchanged.';
        default:
            return 'Canceling ends the contract. Open future dues are canceled; paid dues are unchanged.';
    }
});

// Resuming regenerates dues, so it is confirmed in the same dialog as pause and
// cancel, which also shows the server's answer when it refuses.
function ask(status: 'active' | 'paused' | 'canceled') {
    target.value = status;
    form.status = status;
    form.reason = '';
    form.end_services = true;
    form.clearErrors();
    open.value = true;
}

function submit() {
    form.transform((data) => ({
        ...data,
        end_services:
            target.value === 'canceled' &&
            props.services.length > 0 &&
            data.end_services,
    })).patch(`/contracts/${props.contractId}/status`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <div class="flex flex-wrap items-center gap-1">
        <Button
            v-if="props.status === 'active'"
            variant="outline"
            size="sm"
            :disabled="form.processing"
            @click="ask('paused')"
        >
            Pause
        </Button>
        <Button
            v-if="props.status === 'paused'"
            variant="outline"
            size="sm"
            :disabled="form.processing"
            @click="ask('active')"
        >
            Resume
        </Button>
        <Button
            v-if="props.status !== 'canceled'"
            variant="ghost"
            size="sm"
            class="text-destructive"
            :disabled="form.processing"
            @click="ask('canceled')"
        >
            Cancel contract
        </Button>
    </div>

    <FormDialog
        v-model:open="open"
        :title="`${asking} contract`"
        :description="description"
        :submit-label="`${asking} contract`"
        :processing="form.processing"
        :errors="form.errors"
        @submit="submit"
    >
        <div v-if="target !== 'active'" class="space-y-2">
            <Label for="contract-status-reason">Reason</Label>
            <textarea
                id="contract-status-reason"
                v-model="form.reason"
                rows="3"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>

        <div
            v-if="asking === 'Cancel' && props.services.length > 0"
            class="flex items-start gap-2 rounded-md border p-3"
        >
            <Checkbox
                id="contract-end-services"
                v-model="form.end_services"
                class="mt-0.5"
            />
            <div>
                <Label for="contract-end-services"
                    >End
                    {{
                        props.services.map((service) => service.name).join(', ')
                    }}
                    too</Label
                >
                <p class="text-xs text-muted-foreground">
                    Only this contract pays for
                    {{ props.services.length === 1 ? 'it' : 'them' }}. They end
                    today as "not renewed".
                </p>
            </div>
        </div>
    </FormDialog>
</template>
