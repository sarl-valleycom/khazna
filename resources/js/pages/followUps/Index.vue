<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import { formatDate } from '@/lib/format';
import { updateQuery } from '@/lib/query';
import { toastOnFailure } from '@/lib/visits';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Follow-ups', href: '/follow-ups' }] },
});

type Props = {
    overdue: App.Data.InteractionData[];
    today: App.Data.InteractionData[];
    upcoming: App.Data.InteractionData[];
    selectedUser: string;
    users: Array<{ id: number; name: string }>;
};

const props = defineProps<Props>();

const sections = [
    { key: 'overdue', title: 'Overdue', empty: 'Nothing overdue.' },
    { key: 'today', title: 'Today', empty: 'Nothing planned for today.' },
    { key: 'upcoming', title: 'Coming up', empty: 'Nothing planned yet.' },
] as const;

// "Done" cannot be undone: ask first, then wait for the answer.
const completing = ref<App.Data.InteractionData | null>(null);
const confirmOpen = ref(false);
const processing = ref(false);

function ask(followUp: App.Data.InteractionData) {
    completing.value = followUp;
    confirmOpen.value = true;
}

function complete() {
    if (!completing.value || processing.value) {
        return;
    }

    processing.value = true;

    router.post(
        `/interactions/${completing.value.id}/complete`,
        {},
        {
            preserveScroll: true,
            ...toastOnFailure(),
            onFinish: () => {
                processing.value = false;
                confirmOpen.value = false;
            },
        },
    );
}
</script>

<template>
    <Head title="Follow-ups" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Follow-ups"
            description="What was promised to clients and when. Log a call or a message with a follow-up date to add one."
        >
            <template v-if="props.users.length > 0" #actions>
                <select
                    aria-label="Whose follow-ups"
                    class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    :value="props.selectedUser"
                    @change="
                        updateQuery({
                            user: ($event.target as HTMLSelectElement).value,
                        })
                    "
                >
                    <option value="all">Everyone</option>
                    <option
                        v-for="user in props.users"
                        :key="user.id"
                        :value="String(user.id)"
                    >
                        {{ user.name }}
                    </option>
                </select>
            </template>
        </PageHeader>

        <Card v-for="section in sections" :key="section.key">
            <CardHeader>
                <CardTitle
                    :class="
                        section.key === 'overdue' && props.overdue.length > 0
                            ? 'text-destructive'
                            : ''
                    "
                >
                    {{ section.title }} ({{ props[section.key].length }})
                </CardTitle>
            </CardHeader>
            <CardContent v-if="props[section.key].length > 0" class="p-0">
                <div class="divide-y">
                    <div
                        v-for="followUp in props[section.key]"
                        :key="followUp.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0 text-sm">
                            <p class="font-medium">
                                <Link
                                    :href="`/clients/${followUp.clientId}`"
                                    class="hover:underline"
                                    >{{ followUp.clientName }}</Link
                                >
                                <span
                                    v-if="followUp.contactName"
                                    class="font-normal text-muted-foreground"
                                >
                                    · {{ followUp.contactName }}</span
                                >
                            </p>
                            <p class="text-muted-foreground">
                                {{ followUp.channelLabel }}:
                                {{ followUp.summary }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                Due
                                {{
                                    followUp.followUpOn
                                        ? formatDate(followUp.followUpOn)
                                        : ''
                                }}
                                <template v-if="props.selectedUser === 'all'">
                                    · {{ followUp.followUpUserName }}</template
                                >
                                · logged {{ formatDate(followUp.occurredAt) }}
                            </p>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="ask(followUp)"
                            >Done</Button
                        >
                    </div>
                </div>
            </CardContent>
            <CardContent v-else class="p-0">
                <EmptyState :title="section.empty" description="" />
            </CardContent>
        </Card>
    </div>

    <ConfirmDialog
        v-model:open="confirmOpen"
        title="Mark this follow-up as done?"
        :description="`“${completing?.summary ?? ''}” for ${completing?.clientName ?? 'this client'} leaves the follow-up lists. This cannot be undone.`"
        confirm-label="Mark as done"
        :processing="processing"
        @confirm="complete"
    />
</template>
