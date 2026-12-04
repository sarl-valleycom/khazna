<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { MessageCircle } from '@lucide/vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import DeclineRenewalDialog from '@/components/renewals/DeclineRenewalDialog.vue';
import { openWhatsAppMessage } from '@/lib/reminders';

type Props = {
    renewal: App.Data.RenewalRowData;
    reasons: Array<{ value: string; label: string }>;
    /** The page props to refresh once a reminder is sent. */
    reloadOnly?: string[];
};

const props = withDefaults(defineProps<Props>(), {
    reloadOnly: () => ['rows', 'tabs', 'toContactCount'],
});
const declining = ref(false);
const sending = ref(false);
const answering = ref(false);

async function remind() {
    sending.value = true;

    const sent = await openWhatsAppMessage(
        `/renewals/${props.renewal.contractId}/remind`,
        { renewal_on: props.renewal.renewalOn },
    );

    sending.value = false;

    if (sent) {
        router.reload({ only: props.reloadOnly });
    }
}

function answer(state: 'notified' | 'confirmed') {
    // One answer at a time: a double click would record the contact twice.
    if (answering.value) {
        return;
    }

    answering.value = true;

    router.post(
        `/renewals/${props.renewal.contractId}/answer`,
        { renewal_on: props.renewal.renewalOn, state },
        {
            preserveScroll: true,
            // There is no field to show it on (e.g. the renewal changed since the page loaded).
            onError: (errors) => {
                const message = Object.values(errors)[0];

                if (message) {
                    toast.error(message);
                }
            },
            onFinish: () => (answering.value = false),
        },
    );
}
</script>

<template>
    <div class="flex items-center justify-end gap-2">
        <Button
            size="sm"
            variant="outline"
            :disabled="sending"
            :aria-label="`Send a WhatsApp renewal reminder to ${props.renewal.clientName}`"
            @click="remind"
        >
            <MessageCircle class="size-4" />
            Remind
        </Button>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <Button size="sm" variant="ghost" :disabled="answering"
                    >More</Button
                >
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <!-- The client already said yes: going back to "notified" is refused. -->
                <DropdownMenuItem
                    v-if="props.renewal.state !== 'confirmed'"
                    :disabled="answering"
                    @select="answer('notified')"
                >
                    Mark notified
                </DropdownMenuItem>
                <DropdownMenuItem
                    :disabled="answering"
                    @select="answer('confirmed')"
                >
                    Client confirmed
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="props.renewal.canDecline"
                    class="text-destructive"
                    @select="declining = true"
                >
                    Client declined…
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>

        <DeclineRenewalDialog
            v-if="props.renewal.canDecline"
            v-model:open="declining"
            :renewal="props.renewal"
            :reasons="props.reasons"
        />
    </div>
</template>
