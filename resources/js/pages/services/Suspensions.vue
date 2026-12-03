<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import EmptyState from '@/components/kit/EmptyState.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import { formatDate } from '@/lib/format';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Services', href: '/services' },
            { title: 'Unpaid services', href: '/services/non-payment' },
        ],
    },
});

type Row = {
    serviceId: number;
    serviceName: string;
    clientId: number;
    clientName: string;
    dueId: number;
    dueOn: string | null;
    remainingCents: number;
    days: number;
    canSuspend: boolean;
};

type Props = {
    thresholdDays: number;
    rows: Row[];
};

const props = defineProps<Props>();
</script>

<template>
    <Head title="Unpaid services" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Unpaid services"
            :description="`Active services whose due has been unpaid for more than ${props.thresholdDays} days. Nothing is suspended automatically: a person decides.`"
        />

        <Card>
            <CardContent class="p-0">
                <EmptyState
                    v-if="props.rows.length === 0"
                    title="No service is that late."
                />
                <div v-else class="divide-y">
                    <div
                        v-for="row in props.rows"
                        :key="row.serviceId"
                        class="flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/services/${row.serviceId}`"
                                class="font-medium hover:underline"
                                >{{ row.serviceName }}</Link
                            >
                            <Link
                                :href="`/clients/${row.clientId}`"
                                class="text-muted-foreground hover:underline"
                            >
                                · {{ row.clientName }}</Link
                            >
                            <p class="text-xs text-destructive">
                                Due
                                {{ row.dueOn ? formatDate(row.dueOn) : '' }},
                                {{ row.days }} days unpaid
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <MoneyText
                                :cents="row.remainingCents"
                                class="font-medium"
                            />
                            <Button
                                v-if="row.canSuspend"
                                size="sm"
                                variant="outline"
                                as-child
                            >
                                <Link
                                    :href="`/services/${row.serviceId}?suspend=non_payment`"
                                    >Suspend…</Link
                                >
                            </Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
