<script setup lang="ts">
import { Deferred, Head, Link, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    CalendarClock,
    HandCoins,
    Repeat,
    Users,
    Wallet,
} from '@lucide/vue';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import EmptyState from '@/components/kit/EmptyState.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatCard from '@/components/kit/StatCard.vue';
import { formatMoney } from '@/lib/format';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Dashboard', href: '/dashboard' }] },
});

type Kpis = {
    collectedCents: number;
    outstandingCents: number;
    overdueCents: number;
    mrrCents: number;
    renewals: { count: number; cents: number };
    renewalsMonth: {
        paid: number;
        declined: number;
        open: number;
        rate: number | null;
    };
};

type OfficeBalances = {
    officeId: number;
    officeName: string;
    totalCents: number;
    accounts: Array<{
        id: number;
        name: string;
        typeLabel: string;
        balanceCents: number;
        active: boolean;
    }>;
};

type Props = {
    officeId: number | null;
    monthLabel: string;
    kpis?: Kpis;
    balances?: OfficeBalances[];
    salary?: { billCents: number | null };
    ledgerCheck?: {
        checkedAt: string | null;
        total: number;
        problems: string[];
    } | null;
};

const props = defineProps<Props>();
const page = usePage();

function money(cents: number): string {
    return formatMoney(cents, page.props.settings.currencySymbol);
}
</script>

<template>
    <Head title="Dashboard" />
    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Dashboard"
            :description="`${props.monthLabel}${props.officeId ? ' · one office' : ' · all offices'}. The office switcher narrows account balances and money collected; everything else is company-wide.`"
        />

        <div
            v-if="props.ledgerCheck && props.ledgerCheck.total > 0"
            class="rounded-md border border-danger-border bg-danger-soft p-4 text-sm text-danger"
            role="alert"
        >
            <p class="font-medium">
                The daily ledger check found
                {{ props.ledgerCheck.problems.length }}
                {{
                    props.ledgerCheck.problems.length === 1
                        ? 'problem'
                        : 'problems'
                }}.
            </p>
            <ul class="mt-1 list-disc pl-5">
                <li
                    v-for="problem in props.ledgerCheck.problems.slice(0, 5)"
                    :key="problem"
                >
                    {{ problem }}
                </li>
            </ul>
        </div>

        <Deferred data="kpis">
            <template #fallback>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <StatCard
                        v-for="label in [
                            'Collected this month',
                            'Outstanding',
                            'Overdue',
                            'MRR',
                            'Renewals in 30 days',
                        ]"
                        :key="label"
                        :label="label"
                        value="—"
                        loading
                    />
                </div>
            </template>
            <div
                v-if="props.kpis"
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5"
            >
                <StatCard
                    label="Collected this month"
                    :value="money(props.kpis.collectedCents)"
                    :icon="Wallet"
                    tone="success"
                />
                <StatCard
                    label="Outstanding"
                    :value="money(props.kpis.outstandingCents)"
                    :icon="HandCoins"
                    tone="warning"
                />
                <Link
                    href="/dues?tab=overdue"
                    class="block h-full rounded-xl transition-transform hover:-translate-y-0.5 focus-visible:ring-[3px] focus-visible:ring-ring/35 focus-visible:outline-none"
                >
                    <StatCard
                        label="Overdue"
                        :value="money(props.kpis.overdueCents)"
                        :icon="AlertTriangle"
                        :tone="
                            props.kpis.overdueCents > 0 ? 'danger' : 'neutral'
                        "
                    />
                </Link>
                <StatCard
                    label="MRR"
                    :value="money(props.kpis.mrrCents)"
                    :icon="Repeat"
                    tone="info"
                />
                <StatCard
                    label="Renewals in 30 days"
                    :value="props.kpis.renewals.count"
                    :hint="money(props.kpis.renewals.cents) + ' to collect'"
                    :icon="CalendarClock"
                    tone="info"
                />
            </div>
            <Card v-if="props.kpis">
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle>Renewals this month</CardTitle>
                    <Link
                        href="/renewals?tab=this_month"
                        class="text-sm text-primary hover:underline"
                        >Open renewals</Link
                    >
                </CardHeader>
                <CardContent>
                    <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <div>
                            <dt class="text-xs text-muted-foreground">Paid</dt>
                            <dd class="text-2xl font-semibold">
                                {{ props.kpis.renewalsMonth.paid }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Declined
                            </dt>
                            <dd class="text-2xl font-semibold">
                                {{ props.kpis.renewalsMonth.declined }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Still open
                            </dt>
                            <dd class="text-2xl font-semibold">
                                {{ props.kpis.renewalsMonth.open }}
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs text-muted-foreground">
                                Renewal rate
                            </dt>
                            <dd class="text-2xl font-semibold">
                                {{
                                    props.kpis.renewalsMonth.rate === null
                                        ? '—'
                                        : `${props.kpis.renewalsMonth.rate}%`
                                }}
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-3 text-xs text-muted-foreground">
                        The rate counts the paid ones among those that came due:
                        paid, declined, or still open past their date.
                    </p>
                </CardContent>
            </Card>
        </Deferred>

        <Deferred v-if="'salary' in props" data="salary">
            <template #fallback>
                <StatCard label="Salary bill" value="—" loading />
            </template>
            <div
                v-if="props.salary?.billCents != null"
                class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5"
            >
                <StatCard
                    label="Salary bill (per month)"
                    :value="money(props.salary.billCents)"
                    hint="All active salaries"
                    :icon="Users"
                    tone="neutral"
                />
            </div>
        </Deferred>

        <Deferred data="balances">
            <template #fallback>
                <StatCard label="Account balances" value="—" loading />
            </template>
            <template v-if="props.balances && props.balances.length > 0">
                <Card v-for="office in props.balances" :key="office.officeId">
                    <CardHeader
                        class="flex flex-row items-center justify-between"
                    >
                        <CardTitle>{{ office.officeName }}</CardTitle>
                        <MoneyText
                            :cents="office.totalCents"
                            :symbol="page.props.settings.currencySymbol"
                        />
                    </CardHeader>
                    <CardContent class="p-0">
                        <div class="divide-y">
                            <Link
                                v-for="account in office.accounts"
                                :key="account.id"
                                :href="`/accounts/${account.id}`"
                                class="flex items-center justify-between gap-3 p-4 hover:bg-muted/50"
                            >
                                <div>
                                    <p class="font-medium">
                                        {{ account.name }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ account.typeLabel }}
                                    </p>
                                </div>
                                <MoneyText
                                    :cents="account.balanceCents"
                                    :symbol="page.props.settings.currencySymbol"
                                />
                            </Link>
                        </div>
                    </CardContent>
                </Card>
            </template>
            <Card v-else-if="props.balances">
                <CardContent class="p-0">
                    <EmptyState
                        title="No account balances to show"
                        description="Balances are shown to the owner and finance."
                    />
                </CardContent>
            </Card>
        </Deferred>
    </div>
</template>
