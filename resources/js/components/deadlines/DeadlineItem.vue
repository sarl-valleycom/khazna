<script setup lang="ts">
import { ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AddDeadlineDialog from '@/components/deadlines/AddDeadlineDialog.vue';
import DismissDeadlineDialog from '@/components/deadlines/DismissDeadlineDialog.vue';
import HandleDeadlineDialog from '@/components/deadlines/HandleDeadlineDialog.vue';
import { formatDate } from '@/lib/format';

type Props = {
    deadline: App.Data.ServiceDeadlineData;
    /** On a service's own page the service and client are already known. */
    showService?: boolean;
    /** Who may handle it, for correcting the deadline. */
    users?: Array<{ id: number; name: string }>;
};

const props = withDefaults(defineProps<Props>(), {
    showService: true,
    users: () => [],
});
const handling = ref(false);
const dismissing = ref(false);
const editing = ref(false);

function when(days: number): string {
    if (days === 0) {
        return 'today';
    }

    if (days < 0) {
        return `${-days} day${days === -1 ? '' : 's'} late`;
    }

    return `in ${days} day${days === 1 ? '' : 's'}`;
}
</script>

<template>
    <div
        class="flex flex-col gap-2 p-4 text-sm sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="min-w-0 space-y-1">
            <p class="font-medium">
                {{ props.deadline.label }}
                <template v-if="props.showService">
                    ·
                    <Link
                        :href="`/services/${props.deadline.serviceId}`"
                        class="hover:underline"
                        >{{ props.deadline.serviceName }}</Link
                    >
                    <Link
                        :href="`/clients/${props.deadline.clientId}`"
                        class="font-normal text-muted-foreground hover:underline"
                    >
                        · {{ props.deadline.clientName }}</Link
                    >
                </template>
            </p>
            <p
                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
            >
                <span
                    :class="
                        props.deadline.daysLeft < 0
                            ? 'font-medium text-destructive'
                            : props.deadline.daysLeft <= 7
                              ? 'font-medium text-amber-600 dark:text-amber-400'
                              : ''
                    "
                >
                    {{ formatDate(props.deadline.dueOn) }}
                    <template
                        v-if="
                            props.deadline.status === 'open' ||
                            props.deadline.status === 'missed'
                        "
                    >
                        ({{ when(props.deadline.daysLeft) }})</template
                    >
                </span>
                <span v-if="props.deadline.responsibleName">
                    · {{ props.deadline.responsibleName }}</span
                >
                <span v-if="props.deadline.recurs === 'yearly'">· yearly</span>
                <span v-if="props.deadline.source === 'monitor'"
                    >· from the monitor</span
                >
                <Badge
                    v-if="props.deadline.status !== 'open'"
                    :variant="
                        props.deadline.status === 'missed'
                            ? 'destructive'
                            : 'secondary'
                    "
                >
                    {{ props.deadline.statusLabel }}
                </Badge>
                <Badge v-if="props.deadline.proposedOn" variant="outline">
                    Registry says {{ formatDate(props.deadline.proposedOn) }}
                </Badge>
            </p>
            <p
                v-if="props.deadline.handledNote"
                class="text-xs text-muted-foreground"
            >
                {{ props.deadline.handledNote }}
            </p>
        </div>
        <div v-if="props.deadline.canManage" class="flex gap-2">
            <Button size="sm" variant="outline" @click="handling = true">
                Handled
            </Button>
            <Button size="sm" variant="ghost" @click="editing = true">
                Edit
            </Button>
            <Button size="sm" variant="ghost" @click="dismissing = true">
                Dismiss
            </Button>
            <HandleDeadlineDialog
                v-model:open="handling"
                :deadline="props.deadline"
            />
            <DismissDeadlineDialog
                v-model:open="dismissing"
                :deadline="props.deadline"
            />
            <AddDeadlineDialog
                v-model:open="editing"
                :service-id="props.deadline.serviceId"
                :users="props.users"
                :deadline="props.deadline"
            />
        </div>
    </div>
</template>
