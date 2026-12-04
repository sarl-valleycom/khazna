<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ClipboardCheck, Plus, Trash2, Upload } from '@lucide/vue';
import ClientFormDialog from '@/components/clients/ClientFormDialog.vue';
import LifecycleBadge from '@/components/clients/LifecycleBadge.vue';
import TagChips from '@/components/clients/TagChips.vue';
import { Button } from '@/components/ui/button';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import DataTable from '@/components/kit/DataTable.vue';
import ExportButton from '@/components/kit/ExportButton.vue';
import FilterBar from '@/components/kit/FilterBar.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import type { DataTableColumn } from '@/components/kit/types';
import { formatDate } from '@/lib/format';
import { updateQuery } from '@/lib/query';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Clients', href: '/clients' }] },
});

type Option = { value: string; label: string };

type Props = {
    clients: App.Data.ClientRowData[];
    total: number;
    page: number;
    perPage: number;
    sort: string;
    direction: 'asc' | 'desc';
    filters: App.Data.ClientFiltersData;
    canImport: boolean;
    canCreate: boolean;
    canSeeMoney: boolean;
    kinds: Option[];
    lifecycles: Option[];
    sources: Option[];
    languages: Option[];
    allTags: App.Data.TagData[];
    wilayas: string[];
    clientOptions: App.Data.ClientOptionData[];
    canEditLegal: boolean;
};

const props = defineProps<Props>();

const columns = computed<DataTableColumn[]>(() => [
    { key: 'name', label: 'Client', sortable: true },
    { key: 'lifecycle', label: 'Status', sortable: true },
    { key: 'phoneDisplay', label: 'Phone' },
    ...(props.canSeeMoney
        ? [
              { key: 'openBalance', label: 'Owes', align: 'right' as const },
              { key: 'nextDueOn', label: 'Next due' },
          ]
        : []),
    { key: 'lastInteractionAt', label: 'Last contact' },
    { key: 'actions', label: '', align: 'right' },
]);

// NIFs are only for those who may read them, like on Data quality; the server ignores this filter for anyone else.
const missingOptions = computed<Option[]>(() => [
    { value: 'phone', label: 'No real phone' },
    { value: 'contacts', label: 'No contact person' },
    ...(props.canEditLegal
        ? [{ value: 'nif', label: 'Company without NIF' }]
        : []),
]);

const createOpen = ref(false);
const deleting = ref<App.Data.ClientRowData | null>(null);
const deleteOpen = ref(false);
const deleteProcessing = ref(false);

function filter(key: string, value: string) {
    updateQuery({ [key]: value || null, page: null });
}

function confirmDelete() {
    if (!deleting.value) {
        return;
    }

    deleteProcessing.value = true;

    router.delete(`/clients/${deleting.value.id}`, {
        preserveScroll: true,
        onSuccess: () => (deleteOpen.value = false),
        onFinish: () => (deleteProcessing.value = false),
    });
}

const selectClass =
    'h-9 rounded-md border border-input bg-transparent px-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';
</script>

<template>
    <Head title="Clients" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Clients"
            description="Everyone we work for, the people there, and where each relationship stands."
        >
            <template #actions>
                <ExportButton href="/clients/export" />
                <Button v-if="props.canCreate" variant="outline" as-child>
                    <Link href="/clients/data-quality">
                        <ClipboardCheck class="mr-1 size-4" /> Data quality
                    </Link>
                </Button>
                <Button v-if="props.canImport" variant="outline" as-child>
                    <Link href="/clients/import">
                        <Upload class="mr-1 size-4" /> Import CSV
                    </Link>
                </Button>
                <Button v-if="props.canCreate" @click="createOpen = true">
                    <Plus class="mr-1 size-4" /> New client
                </Button>
            </template>
        </PageHeader>

        <FilterBar
            :search="props.filters.q"
            :search-placeholder="
                props.canEditLegal
                    ? 'Name, code, NIF, contact or phone'
                    : 'Name, code, contact or phone'
            "
        />

        <div class="flex flex-wrap items-center gap-2">
            <select
                :class="selectClass"
                aria-label="Status"
                :value="props.filters.lifecycle"
                @change="
                    filter(
                        'lifecycle',
                        ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option value="">Any status</option>
                <option
                    v-for="option in props.lifecycles"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <select
                v-if="props.allTags.length > 0"
                :class="selectClass"
                aria-label="Tag"
                :value="props.filters.tag ?? ''"
                @change="
                    filter('tag', ($event.target as HTMLSelectElement).value)
                "
            >
                <option value="">Any tag</option>
                <option
                    v-for="tag in props.allTags"
                    :key="tag.id"
                    :value="String(tag.id)"
                >
                    {{ tag.name }}
                </option>
            </select>
            <select
                v-if="props.wilayas.length > 0"
                :class="selectClass"
                aria-label="Wilaya"
                :value="props.filters.wilaya"
                @change="
                    filter('wilaya', ($event.target as HTMLSelectElement).value)
                "
            >
                <option value="">Any wilaya</option>
                <option
                    v-for="wilaya in props.wilayas"
                    :key="wilaya"
                    :value="wilaya"
                >
                    {{ wilaya }}
                </option>
            </select>
            <select
                :class="selectClass"
                aria-label="Source"
                :value="props.filters.source"
                @change="
                    filter('source', ($event.target as HTMLSelectElement).value)
                "
            >
                <option value="">Any source</option>
                <option
                    v-for="option in props.sources"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
            <select
                :class="selectClass"
                aria-label="Missing data"
                :value="props.filters.missing"
                @change="
                    filter(
                        'missing',
                        ($event.target as HTMLSelectElement).value,
                    )
                "
            >
                <option value="">Complete or not</option>
                <option
                    v-for="option in missingOptions"
                    :key="option.value"
                    :value="option.value"
                >
                    {{ option.label }}
                </option>
            </select>
        </div>

        <DataTable
            :data="props.clients"
            :columns="columns"
            :total="props.total"
            :page="props.page"
            :per-page="props.perPage"
            :sort="props.sort"
            :direction="props.direction"
            empty-title="No clients match"
            empty-description="Change the filters, add a client or import your spreadsheet."
        >
            <template #cell="{ row, column }">
                <template v-if="column.key === 'name'">
                    <Link
                        :href="`/clients/${row.id}`"
                        class="font-medium hover:underline"
                    >
                        {{ row.name }}
                    </Link>
                    <span class="ml-1.5 text-xs text-muted-foreground">{{
                        row.code
                    }}</span>
                    <TagChips
                        :tags="(row as App.Data.ClientRowData).tags"
                        class="mt-1"
                    />
                </template>
                <template v-else-if="column.key === 'lifecycle'">
                    <LifecycleBadge
                        :lifecycle="String(row.lifecycle)"
                        :label="String(row.lifecycleLabel)"
                    />
                </template>
                <template v-else-if="column.key === 'phoneDisplay'">
                    {{ row.phoneDisplay ?? '—' }}
                </template>
                <template v-else-if="column.key === 'openBalance'">
                    <span
                        :class="
                            Number(row.openBalanceCents) > 0
                                ? 'font-medium'
                                : 'text-muted-foreground'
                        "
                    >
                        {{ row.openBalanceFormatted ?? '—' }}
                    </span>
                </template>
                <template v-else-if="column.key === 'nextDueOn'">
                    {{
                        row.nextDueOn ? formatDate(String(row.nextDueOn)) : '—'
                    }}
                </template>
                <template v-else-if="column.key === 'lastInteractionAt'">
                    {{
                        row.lastInteractionAt
                            ? formatDate(String(row.lastInteractionAt))
                            : '—'
                    }}
                </template>
                <template v-else-if="column.key === 'actions'">
                    <div class="flex justify-end gap-1">
                        <Button variant="ghost" size="sm" as-child>
                            <Link :href="`/clients/${row.id}`">Open</Link>
                        </Button>
                        <Button
                            v-if="
                                (row as App.Data.ClientRowData).abilities.delete
                            "
                            variant="ghost"
                            size="icon-sm"
                            class="text-destructive"
                            :aria-label="`Delete ${row.name}`"
                            @click="
                                deleting = row as App.Data.ClientRowData;
                                deleteOpen = true;
                            "
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </div>
                </template>
                <template v-else>{{ row[column.key] }}</template>
            </template>
        </DataTable>
    </div>

    <ClientFormDialog
        v-model:open="createOpen"
        :kinds="props.kinds"
        :sources="props.sources"
        :languages="props.languages"
        :all-tags="props.allTags"
        :wilayas="props.wilayas"
        :client-options="props.clientOptions"
        :can-edit-legal="props.canEditLegal"
    />

    <ConfirmDialog
        v-model:open="deleteOpen"
        title="Delete client"
        :description="`Soft-delete ${deleting?.name ?? 'this client'}? Their history stays.`"
        confirm-label="Delete"
        destructive
        :processing="deleteProcessing"
        @confirm="confirmDelete"
    />
</template>
