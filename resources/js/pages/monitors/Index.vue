<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Card, CardContent } from '@/components/ui/card';
import EmptyState from '@/components/kit/EmptyState.vue';
import FilterBar from '@/components/kit/FilterBar.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import type { FilterTab } from '@/components/kit/types';
import { formatDateTime } from '@/lib/format';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Monitors', href: '/monitors' }] },
});

type Row = {
    id: number;
    serviceId: number;
    serviceName: string;
    clientId: number;
    clientName: string;
    kindLabel: string;
    status: string;
    statusLabel: string;
    detail: string | null;
    since: string | null;
    target: string;
    enabled: boolean;
};

type Props = {
    monitors: Row[];
    status: string | null;
    counts: Record<string, number>;
};

const props = defineProps<Props>();

const tabs = computed<FilterTab[]>(() => [
    { value: '', label: 'All' },
    { value: 'down', label: 'Down', count: props.counts.down },
    { value: 'warning', label: 'Warning', count: props.counts.warning },
    { value: 'up', label: 'Up', count: props.counts.up },
    { value: 'unknown', label: 'Not checked yet', count: props.counts.unknown },
    { value: 'disabled', label: 'Disabled', count: props.counts.disabled },
]);

const badge: Record<string, string> = {
    up: 'active',
    warning: 'warning',
    down: 'overdue',
    unknown: 'pending',
};
</script>

<template>
    <Head title="Monitors" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Monitors"
            description="Automatic checks on websites, certificates, email and domains. Only a change of status is told on the timeline."
        />

        <FilterBar
            :tabs="tabs"
            :active-tab="props.status ?? ''"
            :searchable="false"
        />

        <Card>
            <CardContent class="p-0">
                <EmptyState
                    v-if="props.monitors.length === 0"
                    title="No monitor here."
                    description=""
                />
                <div v-else class="divide-y">
                    <div
                        v-for="monitor in props.monitors"
                        :key="monitor.id"
                        class="flex items-center justify-between gap-2 px-4 py-3 text-sm"
                        :class="monitor.enabled ? '' : 'opacity-60'"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/services/${monitor.serviceId}?tab=monitors`"
                                class="font-medium hover:underline"
                                >{{ monitor.serviceName }}</Link
                            >
                            <Link
                                :href="`/clients/${monitor.clientId}`"
                                class="text-muted-foreground hover:underline"
                            >
                                · {{ monitor.clientName }}</Link
                            >
                            <p class="text-muted-foreground">
                                {{ monitor.kindLabel }}
                                <span class="font-mono text-xs">{{
                                    monitor.target
                                }}</span>
                                <template v-if="monitor.detail">
                                    · {{ monitor.detail }}</template
                                >
                            </p>
                            <p
                                v-if="monitor.since"
                                class="text-xs text-muted-foreground"
                            >
                                Since {{ formatDateTime(monitor.since) }}
                            </p>
                        </div>
                        <span
                            v-if="!monitor.enabled"
                            class="shrink-0 text-xs text-muted-foreground"
                            >Disabled</span
                        >
                        <StatusBadge
                            v-else
                            :status="badge[monitor.status] ?? 'pending'"
                            :labels="{
                                [badge[monitor.status] ?? 'pending']:
                                    monitor.statusLabel,
                            }"
                        />
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
