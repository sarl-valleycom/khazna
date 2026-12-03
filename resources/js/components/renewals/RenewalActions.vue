<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { MessageCircle } from '@lucide/vue';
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
    router.post(
        `/renewals/${props.renewal.contractId}/answer`,
        { renewal_on: props.renewal.renewalOn, state },
        { preserveScroll: true },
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
                <Button size="sm" variant="ghost">More</Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem @select="answer('notified')">
                    Mark notified
                </DropdownMenuItem>
                <DropdownMenuItem @select="answer('confirmed')">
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
