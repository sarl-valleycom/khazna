<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import DataTable from '@/components/kit/DataTable.vue';
import ExportButton from '@/components/kit/ExportButton.vue';
import FilterBar from '@/components/kit/FilterBar.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import type { DataTableColumn } from '@/components/kit/types';
import { formatDate } from '@/lib/format';
import { updateQuery } from '@/lib/query';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Services', href: '/services' }] },
});

type Option = { value: string; label: string };

type Props = {
    services: App.Data.ServiceRowData[];
    total: number;
    page: number;
    perPage: number;
    filters: App.Data.ServiceFiltersData;
    kinds: Option[];
    statuses: Option[];
    managedBy: Option[];
    users: Array<{ id: number; name: string }>;
    suppliers: Array<{ id: number; name: string }>;
    legacyCount: number;
    canClassify: boolean;
};

const props = defineProps<Props>();

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

const columns: DataTableColumn[] = [
    { key: 'name', label: 'Service', sortable: true },
    { key: 'client', label: 'Client', sortable: true },
    { key: 'kind', label: 'Kind', sortable: true },
    { key: 'status', label: 'Status', sortable: true },
    { key: 'assignee', label: 'Looked after by' },
    { key: 'paidThrough', label: 'Paid through' },
];

function filter(key: string, value: string) {
    updateQuery({ [key]: value || null, page: null });
}

const mine = () => props.filters.assigned === 'me';
</script>

<template>
    <Head title="Services" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Services"
            description="Everything we run for clients: domains, hosting, email, websites and apps, with who looks after each."
        >
            <template #actions>
                <Button
                    :variant="mine() ? 'default' : 'outline'"
                    @click="filter('assigned', mine() ? '' : 'me')"
                >
                    My services
                </Button>
                <ExportButton href="/services/export" />
            </template>
        </PageHeader>

        <div
            v-if="props.legacyCount > 0"
            class="flex flex-col gap-2 rounded-lg border border-amber-300/60 bg-amber-50/60 px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between dark:bg-amber-500/5"
        >
            <p>
                {{ props.legacyCount }}
                {{
                    props.legacyCount === 1
                        ? 'service brought over from an old contract still says'
                        : 'services brought over from old contracts still say'
                }}
                "Legacy subscription".
            </p>
            <Button
                v-if="props.canClassify"
                size="sm"
                variant="outline"
                as-child
            >
                <Link href="/services/classify">Classify them</Link>
            </Button>
            <Button
                v-else
                size="sm"
                variant="ghost"
                @click="filter('legacy', props.filters.legacy ? '' : '1')"
            >
                {{ props.filters.legacy ? 'Show all' : 'Show them' }}
            </Button>
        </div>

        <FilterBar
            :search="props.filters.q"
            search-placeholder="Name, reference, domain, package name or client"
        />

        <div class="flex flex-wrap items-center gap-2">
            <select
                :class="selectClass"
                aria-label="Status"
                :value="props.filters.status || 'all'"
                @change="
                    filter(
                        'status',
                        ($event.target as HTMLSelectElement).value === 'live'
                            ? ''
                            : ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option value="live">Running or on the way</option>
                <option value="all">Any status</option>
                <option
                    v-for="option in props.statuses"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <select
                :class="selectClass"
                aria-label="Kind"
                :value="props.filters.kind"
                @change="
                    filter('kind', ($event.target as HTMLSelectElement).value)
                "
            >
                <option value="">Any kind</option>
                <option
                    v-for="option in props.kinds"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <select
                :class="selectClass"
                aria-label="Looked after by"
                :value="props.filters.assigned"
                @change="
                    filter(
                        'assigned',
                        ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option value="">Anyone</option>
                <option value="me">Me</option>
                <option value="none">Nobody</option>
                <option
                    v-for="user in props.users"
                    :key="user.id"
                    :value="String(user.id)"
                >
                    {{ user.name }}
                </option>
            </select>
            <select
                :class="selectClass"
                aria-label="Managed by"
                :value="props.filters.managedBy"
                @change="
                    filter(
                        'managed_by',
                        ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option value="">Managed by anyone</option>
                <option
                    v-for="option in props.managedBy"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <select
                v-if="props.suppliers.length > 0"
                :class="selectClass"
                aria-label="Supplier"
                :value="props.filters.supplier ?? ''"
                @change="
                    filter(
                        'supplier',
                        ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option value="">Any supplier</option>
                <option
                    v-for="supplier in props.suppliers"
                    :key="supplier.id"
                    :value="String(supplier.id)"
                >
                    {{ supplier.name }}
                </option>
            </select>
            <label class="flex items-center gap-2 text-sm">
                <input
                    type="checkbox"
                    :checked="props.filters.legacy"
                    @change="
                        filter(
                            'legacy',
                            ($event.target as HTMLInputElement).checked
                                ? '1'
                                : '',
                        )
                    "
                />
                From old contracts only
            </label>
        </div>

        <DataTable
            :data="props.services"
            :columns="columns"
            :total="props.total"
            :page="props.page"
            :per-page="props.perPage"
            :sort="props.filters.sort"
            :direction="props.filters.direction === 'desc' ? 'desc' : 'asc'"
            empty-title="No services here"
            empty-description="Services are added from a client's page, in its Services tab."
        >
            <template #cell="{ row, column }">
                <template v-if="column.key === 'name'">
                    <Link
                        :href="`/services/${row.id}`"
                        class="font-medium hover:underline"
                        >{{ row.name }}</Link
                    >
                    <p class="text-xs text-muted-foreground">
                        {{ row.reference }}
                        <template v-if="row.hostname || row.identifier">
                            ·
                            <span class="font-mono">{{
                                row.hostname ?? row.identifier
                            }}</span></template
                        >
                    </p>
                </template>
                <template v-else-if="column.key === 'client'">
                    <Link
                        :href="`/clients/${row.clientId}?tab=services`"
                        class="hover:underline"
                        >{{ row.clientName }}</Link
                    >
                </template>
                <template v-else-if="column.key === 'kind'">
                    {{ row.kindLabel }}
                    <span
                        v-if="row.isLegacy"
                        class="block text-xs text-amber-700 dark:text-amber-400"
                        >to classify</span
                    >
                </template>
                <template v-else-if="column.key === 'status'">
                    <StatusBadge
                        :status="String(row.status)"
                        :labels="{
                            [String(row.status)]: String(row.statusLabel),
                        }"
                    />
                    <span
                        v-if="row.endReasonLabel"
                        class="block text-xs text-muted-foreground"
                        >{{ row.endReasonLabel }}</span
                    >
                </template>
                <template v-else-if="column.key === 'assignee'">
                    <span
                        :class="row.assigneeName ? '' : 'text-muted-foreground'"
                        >{{ row.assigneeName ?? 'Nobody' }}</span
                    >
                </template>
                <template v-else-if="column.key === 'paidThrough'">
                    <span v-if="row.paidThrough">{{
                        formatDate(String(row.paidThrough))
                    }}</span>
                    <span v-else class="text-muted-foreground">–</span>
                </template>
            </template>
        </DataTable>
    </div>
</template>
