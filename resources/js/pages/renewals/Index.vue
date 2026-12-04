<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import EmptyState from '@/components/kit/EmptyState.vue';
import FilterBar from '@/components/kit/FilterBar.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import type { FilterTab } from '@/components/kit/types';
import RenewalActions from '@/components/renewals/RenewalActions.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import { updateQuery } from '@/lib/query';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Renewals', href: '/renewals' }] },
});

type Option = { value: string; label: string };

type Props = {
    tab: string;
    tabs: Array<{ value: string; label: string; count: number }>;
    contactOnly: boolean;
    toContactCount: number;
    rows: App.Data.RenewalRowData[];
    declined: App.Data.DeclinedRenewalData[];
    declineReasons: Option[];
    today: string;
};

const props = defineProps<Props>();
const page = usePage();

const filterTabs = computed<FilterTab[]>(() =>
    props.tabs.map((tab) => ({
        value: tab.value,
        label: tab.label,
        count: tab.count,
    })),
);

function setContactOnly(value: boolean | 'indeterminate') {
    updateQuery({ contact: value === true ? 1 : null, tab: null });
}
</script>

<template>
    <Head title="Renewals" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Renewals"
            description="Every subscription's next renewal, up to 90 days ahead. Contact clients when the notice ladder says so, and record their answer."
        />

        <div class="flex flex-wrap items-center gap-3">
            <div class="flex items-center gap-2">
                <Checkbox
                    id="renewals-contact-only"
                    :model-value="props.contactOnly"
                    @update:model-value="setContactOnly"
                />
                <Label for="renewals-contact-only">
                    Only those to contact today ({{ props.toContactCount }})
                </Label>
            </div>
        </div>

        <FilterBar
            v-if="!props.contactOnly"
            :tabs="filterTabs"
            :active-tab="props.tab"
            :searchable="false"
        />

        <Card v-if="props.tab === 'declined'">
            <CardContent class="p-0">
                <EmptyState
                    v-if="props.declined.length === 0"
                    title="No declined renewals in the last 12 months."
                    description=""
                />
                <div v-else class="divide-y">
                    <div
                        v-for="row in props.declined"
                        :key="row.dueId"
                        class="flex flex-col gap-1 p-4 text-sm sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p class="font-medium">
                                <Link
                                    :href="`/clients/${row.clientId}`"
                                    class="hover:underline"
                                    >{{ row.clientName }}</Link
                                >
                                <span
                                    v-if="row.contractName"
                                    class="font-normal text-muted-foreground"
                                >
                                    · {{ row.contractName }}</span
                                >
                            </p>
                            <p class="text-muted-foreground">
                                {{ row.reasonLabel ?? 'No reason' }}
                                <template v-if="row.renewalOn">
                                    · renewal of
                                    {{ formatDate(row.renewalOn) }}</template
                                >
                            </p>
                            <p
                                v-if="row.detail"
                                class="text-xs text-muted-foreground"
                            >
                                {{ row.detail }}
                            </p>
                        </div>
                        <div class="text-right text-xs text-muted-foreground">
                            <MoneyText
                                :cents="row.amountCents"
                                :symbol="page.props.settings.currencySymbol"
                            />
                            <p v-if="row.declinedAt">
                                Declined {{ formatDateTime(row.declinedAt) }}
                            </p>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card v-else>
            <CardContent class="p-0">
                <EmptyState
                    v-if="props.rows.length === 0"
                    :title="
                        props.contactOnly
                            ? 'Nobody to contact today.'
                            : 'No renewals here.'
                    "
                    description=""
                />
                <div v-else class="divide-y">
                    <div
                        v-for="row in props.rows"
                        :key="`${row.contractId}-${row.renewalOn}`"
                        class="flex flex-col gap-3 p-4 lg:flex-row lg:items-center lg:justify-between"
                    >
                        <div class="min-w-0 space-y-1 text-sm">
                            <p class="font-medium">
                                <Link
                                    :href="`/clients/${row.clientId}`"
                                    class="hover:underline"
                                    >{{ row.clientName }}</Link
                                >
                                <Link
                                    :href="`/contracts/${row.contractId}`"
                                    class="font-normal text-muted-foreground hover:underline"
                                >
                                    · {{ row.contractName }} ({{
                                        row.cycleLabel.toLowerCase()
                                    }})</Link
                                >
                            </p>
                            <p
                                v-if="row.services.length > 0"
                                class="text-muted-foreground"
                            >
                                <template
                                    v-for="(service, index) in row.services"
                                    :key="service.id"
                                >
                                    <template v-if="index > 0">, </template>
                                    <Link
                                        :href="`/services/${service.id}`"
                                        class="hover:underline"
                                        >{{ service.name }}</Link
                                    >
                                </template>
                            </p>
                            <p
                                class="flex flex-wrap items-center gap-2 text-xs text-muted-foreground"
                            >
                                <span
                                    :class="
                                        row.renewalOn < props.today
                                            ? 'font-medium text-destructive'
                                            : ''
                                    "
                                >
                                    Renews {{ formatDate(row.renewalOn) }} ·
                                    {{ row.timingLabel }}
                                </span>
                                <span v-if="row.paidThrough">
                                    · paid through
                                    {{ formatDate(row.paidThrough) }}</span
                                >
                                <span>
                                    · last contact
                                    {{
                                        row.lastContactAt
                                            ? formatDateTime(row.lastContactAt)
                                            : 'never'
                                    }}</span
                                >
                                <Badge
                                    v-if="row.stateLabel"
                                    variant="secondary"
                                >
                                    {{ row.stateLabel }}
                                </Badge>
                                <Badge v-if="row.toContact" variant="default">
                                    Contact today ·
                                    {{ row.stepLabel?.toLowerCase() }}
                                </Badge>
                            </p>
                        </div>
                        <div
                            class="flex items-center justify-between gap-4 lg:justify-end"
                        >
                            <MoneyText
                                :cents="row.amountCents"
                                :symbol="page.props.settings.currencySymbol"
                                class="font-medium"
                            />
                            <RenewalActions
                                :renewal="row"
                                :reasons="props.declineReasons"
                            />
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
