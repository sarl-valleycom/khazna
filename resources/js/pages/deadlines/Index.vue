<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { Card, CardContent } from '@/components/ui/card';
import DeadlineItem from '@/components/deadlines/DeadlineItem.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import FilterBar from '@/components/kit/FilterBar.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import type { FilterTab } from '@/components/kit/types';
import { updateQuery } from '@/lib/query';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Deadlines', href: '/deadlines' }] },
});

type MissingRow = {
    serviceId: number;
    serviceName: string;
    clientId: number;
    clientName: string;
    kind: string;
    kindLabel: string;
    dateLabel: string;
};

type Props = {
    tab: string;
    tabs: Array<{ value: string; label: string; count: number }>;
    filters: {
        kind: string | null;
        user: number | null;
        client: number | null;
    };
    rows: App.Data.ServiceDeadlineData[];
    missing: MissingRow[];
    kinds: Array<{ value: string; label: string }>;
    users: Array<{ id: number; name: string }>;
    clients: Array<{ id: number; name: string }>;
    canManage: boolean;
};

const props = defineProps<Props>();

const filterTabs = computed<FilterTab[]>(() =>
    props.tabs.map((tab) => ({
        value: tab.value,
        label: tab.label,
        count: tab.count,
    })),
);

function filter(key: string, event: Event) {
    updateQuery({ [key]: (event.target as HTMLSelectElement).value || null });
}

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-2 text-sm';
</script>

<template>
    <Head title="Deadlines" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Deadlines"
            description="Expiries at registries, hosts, Apple and Google. Mark one handled once it is renewed at the provider."
        />

        <div class="flex flex-wrap gap-2">
            <select
                aria-label="Kind"
                :class="selectClass"
                :value="props.filters.kind ?? ''"
                @change="filter('kind', $event)"
            >
                <option value="">All kinds</option>
                <option
                    v-for="kind in props.kinds"
                    :key="kind.value"
                    :value="kind.value"
                >
                    {{ kind.label }}
                </option>
            </select>
            <select
                aria-label="Person"
                :class="selectClass"
                :value="props.filters.user ?? ''"
                @change="filter('user', $event)"
            >
                <option value="">Everyone</option>
                <option
                    v-for="user in props.users"
                    :key="user.id"
                    :value="user.id"
                >
                    {{ user.name }}
                </option>
            </select>
            <select
                aria-label="Client"
                :class="selectClass"
                :value="props.filters.client ?? ''"
                @change="filter('client', $event)"
            >
                <option value="">All clients</option>
                <option
                    v-for="client in props.clients"
                    :key="client.id"
                    :value="client.id"
                >
                    {{ client.name }}
                </option>
            </select>
        </div>

        <FilterBar
            :tabs="filterTabs"
            :active-tab="props.tab"
            :searchable="false"
        />

        <Card>
            <CardContent class="p-0">
                <template v-if="props.tab === 'missing'">
                    <EmptyState
                        v-if="props.missing.length === 0"
                        title="Every live service has its deadlines."
                        description=""
                    />
                    <div v-else class="divide-y">
                        <div
                            v-for="row in props.missing"
                            :key="`${row.serviceId}-${row.kind}`"
                            class="flex flex-col gap-1 p-4 text-sm sm:flex-row sm:items-center sm:justify-between"
                        >
                            <p>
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
                            </p>
                            <Link
                                :href="`/services/${row.serviceId}?deadline=${row.kind}`"
                                class="text-sm text-primary hover:underline"
                                >Enter the
                                {{ row.dateLabel.toLowerCase() }}</Link
                            >
                        </div>
                    </div>
                </template>
                <template v-else>
                    <EmptyState
                        v-if="props.rows.length === 0"
                        title="Nothing here."
                        description=""
                    />
                    <div v-else class="divide-y">
                        <DeadlineItem
                            v-for="deadline in props.rows"
                            :key="deadline.id"
                            :deadline="deadline"
                            :users="props.users"
                        />
                    </div>
                </template>
            </CardContent>
        </Card>
    </div>
</template>
