<script setup lang="ts">
import { computed, reactive } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Input } from '@/components/ui/input';
import EmptyState from '@/components/kit/EmptyState.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import { formatDate, toCalendarDate } from '@/lib/format';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Contracts', href: '/contracts' },
            {
                title: 'Periods before Khazna',
                href: '/contracts/current-periods',
            },
        ],
    },
});

type Choice = 'leave' | 'paid_before_khazna' | 'unpaid';

type Props = {
    rows: App.Data.CurrentPeriodRowData[];
};

const props = defineProps<Props>();
const page = usePage();
const today = toCalendarDate(new Date());

const choices = reactive<Record<number, { status: Choice; paidOn: string }>>(
    Object.fromEntries(
        props.rows.map((row) => [
            row.contractId,
            { status: 'leave', paidOn: '' },
        ]),
    ),
);

const options: Array<{ value: Choice; label: string }> = [
    { value: 'leave', label: 'Decide later' },
    { value: 'paid_before_khazna', label: 'Paid before Khazna' },
    { value: 'unpaid', label: 'Not paid yet' },
];

const chosen = computed(() =>
    props.rows.filter((row) => choices[row.contractId]?.status !== 'leave'),
);

const form = useForm({
    rows: [] as Array<{
        contract_id: number;
        status: string;
        paid_on: string | null;
    }>,
});

function setAll(status: Choice) {
    for (const row of props.rows) {
        choices[row.contractId].status = status;
    }
}

/** Errors come back by position in the submitted list; find the row they belong to. */
function errorFor(contractId: number): string | undefined {
    const index = form.rows.findIndex((row) => row.contract_id === contractId);

    return index === -1
        ? undefined
        : ((form.errors as Record<string, string>)[`rows.${index}.status`] ??
              (form.errors as Record<string, string>)[`rows.${index}.paid_on`]);
}

function submit() {
    form.rows = chosen.value.map((row) => ({
        contract_id: row.contractId,
        status: choices[row.contractId].status,
        paid_on:
            choices[row.contractId].status === 'paid_before_khazna'
                ? choices[row.contractId].paidOn || null
                : null,
    }));

    form.post('/contracts/current-periods', { preserveScroll: true });
}
</script>

<template>
    <Head title="Periods before Khazna" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Periods before Khazna"
            description="These subscriptions were entered after their current period began, so that period has no due yet. Say whether each one was paid before Khazna or is still owed. Nothing changes until you save."
        >
            <template v-if="props.rows.length > 0" #actions>
                <Button variant="outline" @click="setAll('paid_before_khazna')">
                    All paid before Khazna
                </Button>
                <Button variant="ghost" @click="setAll('leave')">Reset</Button>
            </template>
        </PageHeader>

        <Card v-if="props.rows.length === 0">
            <CardContent class="p-0">
                <EmptyState
                    title="Nothing to record"
                    description="Every active subscription has a due for the period running today."
                />
            </CardContent>
        </Card>

        <Card v-else>
            <CardContent class="p-0">
                <div class="divide-y">
                    <div
                        v-for="row in props.rows"
                        :key="row.contractId"
                        class="grid gap-3 p-4 lg:grid-cols-[1fr_auto_14rem_12rem] lg:items-center"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/contracts/${row.contractId}`"
                                class="font-medium hover:underline"
                            >
                                {{ row.partyName }}
                            </Link>
                            <p class="text-xs text-muted-foreground">
                                {{ row.typeLabel }} · {{ row.cycleLabel }} ·
                                period {{ formatDate(row.periodStart) }} –
                                {{ formatDate(row.periodEnd) }}
                            </p>
                            <p
                                v-if="errorFor(row.contractId)"
                                class="mt-1 text-sm text-destructive"
                            >
                                {{ errorFor(row.contractId) }}
                            </p>
                        </div>
                        <MoneyText
                            :cents="row.amountCents"
                            :symbol="page.props.settings.currencySymbol"
                            :direction="row.direction"
                        />
                        <Select v-model="choices[row.contractId].status">
                            <SelectTrigger
                                :aria-label="`Current period of ${row.partyName}`"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="option in options"
                                    :key="option.value"
                                    :value="option.value"
                                >
                                    {{ option.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Input
                            v-if="
                                choices[row.contractId].status ===
                                'paid_before_khazna'
                            "
                            v-model="choices[row.contractId].paidOn"
                            type="date"
                            :max="today"
                            :aria-label="`Paid on, for ${row.partyName}`"
                        />
                        <span v-else class="hidden lg:block" />
                    </div>
                </div>
            </CardContent>
        </Card>

        <div
            v-if="props.rows.length > 0"
            class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
        >
            <p class="text-sm text-muted-foreground">
                {{ chosen.length }} of {{ props.rows.length }} decided. "Not
                paid yet" creates the period's due, which is then overdue. A
                partly paid period: choose "Not paid yet", then record the part
                already paid from the due.
            </p>
            <Button
                :disabled="chosen.length === 0 || form.processing"
                @click="submit"
            >
                Save {{ chosen.length }}
                {{ chosen.length === 1 ? 'period' : 'periods' }}
            </Button>
        </div>
    </div>
</template>
