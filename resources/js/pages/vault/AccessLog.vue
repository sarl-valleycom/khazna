<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import DataTable from '@/components/kit/DataTable.vue';
import DateInput from '@/components/kit/DateInput.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import type { DataTableColumn } from '@/components/kit/types';
import { formatDateTime } from '@/lib/format';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Vault access log', href: '/vault/access-log' }],
    },
});

/** Who revealed, changed or was refused which secret, and when (VLT-12). */
type Option = { value: string; label: string };
type Row = {
    id: number;
    at: string;
    user: string | null;
    action: string;
    actionLabel: string;
    denial: string | null;
    reason: string | null;
    credentialId: number;
    credential: string | null;
    removed: boolean;
    clientId: number | null;
    client: string | null;
    serviceId: number | null;
    service: string | null;
    ip: string | null;
};
type Props = {
    rows: Row[];
    total: number;
    currentPage: number;
    perPage: number;
    filters: {
        user: number | null;
        credential: number | null;
        client: number | null;
        action: string | null;
        from: string | null;
        to: string | null;
    };
    users: Option[];
    clients: Option[];
    credentials: Option[];
    actions: Option[];
};

const props = defineProps<Props>();
const columns: DataTableColumn[] = [
    { key: 'at', label: 'When' },
    { key: 'user', label: 'Who' },
    { key: 'action', label: 'What' },
    { key: 'credential', label: 'Credential' },
    { key: 'reason', label: 'Reason' },
    { key: 'ip', label: 'IP' },
];

const user = ref(props.filters.user ? String(props.filters.user) : 'all');
const client = ref(props.filters.client ? String(props.filters.client) : 'all');
const credential = ref(
    props.filters.credential ? String(props.filters.credential) : 'all',
);
const action = ref(props.filters.action ?? 'all');
const from = ref(props.filters.from);
const to = ref(props.filters.to);

const tones: Record<string, string> = {
    revealed: 'open',
    denied: 'failed',
    rotated: 'active',
    created: 'active',
    updated: 'draft',
    deleted: 'ended',
};

function apply() {
    router.get(
        '/vault/access-log',
        {
            user: user.value === 'all' ? undefined : user.value,
            client: client.value === 'all' ? undefined : client.value,
            credential:
                credential.value === 'all' ? undefined : credential.value,
            action: action.value === 'all' ? undefined : action.value,
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveScroll: true, preserveState: true, replace: true },
    );
}

function where(row: Row): string {
    return row.serviceId !== null
        ? `/services/${row.serviceId}?tab=credentials`
        : `/clients/${row.clientId}?tab=credentials`;
}
</script>

<template>
    <Head title="Vault access log" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Vault access log"
            description="Every secret revealed, every refused attempt and every change. Rows are never edited or deleted."
        />

        <div
            class="flex flex-col flex-wrap gap-2 rounded-xl border bg-card p-3 sm:flex-row sm:items-end"
        >
            <div class="min-w-44">
                <label class="mb-1 block text-xs text-muted-foreground"
                    >Who</label
                >
                <Select v-model="user">
                    <SelectTrigger><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Everyone</SelectItem>
                        <SelectItem
                            v-for="option in props.users"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="min-w-44">
                <label class="mb-1 block text-xs text-muted-foreground"
                    >Client</label
                >
                <Select v-model="client">
                    <SelectTrigger><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All clients</SelectItem>
                        <SelectItem
                            v-for="option in props.clients"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="min-w-44">
                <label class="mb-1 block text-xs text-muted-foreground"
                    >Credential</label
                >
                <Select v-model="credential">
                    <SelectTrigger><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All credentials</SelectItem>
                        <SelectItem
                            v-for="option in props.credentials"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="min-w-36">
                <label class="mb-1 block text-xs text-muted-foreground"
                    >What</label
                >
                <Select v-model="action">
                    <SelectTrigger><SelectValue /></SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Everything</SelectItem>
                        <SelectItem
                            v-for="option in props.actions"
                            :key="option.value"
                            :value="option.value"
                        >
                            {{ option.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
            </div>
            <div class="w-40">
                <label class="mb-1 block text-xs text-muted-foreground"
                    >From</label
                >
                <DateInput v-model="from" placeholder="From" />
            </div>
            <div class="w-40">
                <label class="mb-1 block text-xs text-muted-foreground"
                    >To</label
                >
                <DateInput v-model="to" placeholder="To" />
            </div>
            <Button type="button" @click="apply">Apply</Button>
        </div>

        <DataTable
            :data="props.rows"
            :columns="columns"
            :total="props.total"
            :page="props.currentPage"
            :per-page="props.perPage"
            empty-title="Nothing in the vault access log yet"
        >
            <template #cell="{ row, column }">
                <template v-if="column.key === 'at'">
                    {{ formatDateTime(String(row.at)) }}
                </template>
                <template v-else-if="column.key === 'user'">
                    {{ row.user ?? '—' }}
                </template>
                <template v-else-if="column.key === 'action'">
                    <StatusBadge
                        :status="tones[String(row.action)] ?? 'draft'"
                        :labels="{
                            [tones[String(row.action)] ?? 'draft']: String(
                                row.actionLabel,
                            ),
                        }"
                    />
                    <span
                        v-if="row.denial"
                        class="mt-1 block text-xs text-muted-foreground"
                        >{{ row.denial }}</span
                    >
                </template>
                <template v-else-if="column.key === 'credential'">
                    <Link
                        v-if="row.credential && !row.removed"
                        :href="where(row as unknown as Row)"
                        class="font-medium hover:underline"
                        >{{ row.credential }}</Link
                    >
                    <span v-else>{{ row.credential ?? '—' }}</span>
                    <span
                        v-if="row.removed"
                        class="ml-1 text-xs text-muted-foreground"
                        >(removed)</span
                    >
                    <span class="block text-xs text-muted-foreground"
                        >{{ row.client ?? '—'
                        }}{{ row.service ? `, ${row.service}` : '' }}</span
                    >
                </template>
                <template v-else-if="column.key === 'reason'">
                    <span class="block max-w-xs truncate">{{
                        row.reason ?? '—'
                    }}</span>
                </template>
                <template v-else>{{ row[column.key] ?? '—' }}</template>
            </template>
        </DataTable>
    </div>
</template>
