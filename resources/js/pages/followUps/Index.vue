<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import EmptyState from '@/components/kit/EmptyState.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import { formatDate } from '@/lib/format';
import { updateQuery } from '@/lib/query';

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

function complete(followUp: App.Data.InteractionData) {
    router.post(
        `/interactions/${followUp.id}/complete`,
        {},
        { preserveScroll: true },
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
                            @click="complete(followUp)"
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
</template>
