<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import DeadlineItem from '@/components/deadlines/DeadlineItem.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import RenewalActions from '@/components/renewals/RenewalActions.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import { toastOnFailure } from '@/lib/visits';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Today', href: '/' }] },
});

type Section<T> = { count: number; rows: T[] };

type VaultRow = {
    id: number;
    label: string;
    clientId: number;
    clientName: string;
    serviceId: number | null;
    serviceName: string | null;
    dueOn: string | null;
    url: string;
};

type MonitorRow = {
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
};

type Props = {
    sections: {
        followUps?: Section<App.Data.InteractionData>;
        renewals?: Section<App.Data.RenewalRowData>;
        deadlines?: Section<App.Data.ServiceDeadlineData>;
        monitors?: Section<MonitorRow>;
        mismatches?: Section<{
            serviceId: number;
            serviceName: string;
            clientName: string;
            message: string;
        }>;
        overdue?: Section<{
            id: number;
            clientId: number;
            clientName: string;
            dueOn: string | null;
            daysLate: number;
            remainingCents: number;
        }>;
        suspensions?: Section<{
            serviceId: number;
            serviceName: string;
            clientName: string;
            dueOn: string | null;
            days: number;
            canSuspend: boolean;
        }>;
        rotations?: Section<VaultRow>;
        handovers?: Section<VaultRow>;
    };
    declineReasons: Array<{ value: string; label: string }>;
    today: string;
    userName: string;
};

const props = defineProps<Props>();
const page = usePage();

const greeting = computed(() => {
    const hour = new Date().getHours();

    return hour < 12
        ? 'Good morning'
        : hour < 18
          ? 'Good afternoon'
          : 'Good evening';
});

const nothing = computed(() =>
    Object.values(props.sections).every((section) => section.count === 0),
);

const monitorStatus: Record<string, string> = {
    down: 'overdue',
    warning: 'warning',
};

// "Done" cannot be undone: ask first, then wait for the answer.
const completing = ref<App.Data.InteractionData | null>(null);
const confirmOpen = ref(false);
const processing = ref(false);

function ask(followUp: App.Data.InteractionData) {
    completing.value = followUp;
    confirmOpen.value = true;
}

function done() {
    if (!completing.value || processing.value) {
        return;
    }

    processing.value = true;

    router.post(
        `/interactions/${completing.value.id}/complete`,
        {},
        {
            preserveScroll: true,
            ...toastOnFailure(),
            onFinish: () => {
                processing.value = false;
                confirmOpen.value = false;
            },
        },
    );
}

// A section shows its first rows only. With no page listing them all, at least say so.
function shown(section: Section<unknown>): string | null {
    return section.count > section.rows.length
        ? `Showing ${section.rows.length} of ${section.count}.`
        : null;
}

const longDate = computed(() =>
    new Intl.DateTimeFormat('en-GB', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date(`${props.today}T12:00:00`)),
);
</script>

<template>
    <Head title="Today" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            :title="`${greeting}, ${props.userName.split(' ')[0]}`"
            :description="longDate"
        />

        <Card v-if="nothing">
            <CardContent class="p-6 text-sm text-muted-foreground">
                Nothing waiting for you today.
            </CardContent>
        </Card>

        <div class="grid gap-4 xl:grid-cols-2">
            <Card
                v-if="
                    props.sections.followUps &&
                    props.sections.followUps.count > 0
                "
            >
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle
                        >Follow-ups ({{
                            props.sections.followUps.count
                        }})</CardTitle
                    >
                    <Link
                        href="/follow-ups"
                        class="text-sm text-primary hover:underline"
                        >See all</Link
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="followUp in props.sections.followUps.rows"
                        :key="followUp.id"
                        class="flex items-center justify-between gap-2 px-4 py-3 text-sm"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/clients/${followUp.clientId}`"
                                class="font-medium hover:underline"
                                >{{ followUp.clientName }}</Link
                            >
                            <p class="truncate text-muted-foreground">
                                {{ followUp.summary }}
                            </p>
                            <p
                                class="text-xs"
                                :class="
                                    followUp.followUpOn &&
                                    followUp.followUpOn < props.today
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                "
                            >
                                Due
                                {{
                                    followUp.followUpOn
                                        ? formatDate(followUp.followUpOn)
                                        : ''
                                }}
                            </p>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="ask(followUp)"
                            >Done</Button
                        >
                    </div>
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.renewals && props.sections.renewals.count > 0
                "
            >
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle
                        >Renewals to contact ({{
                            props.sections.renewals.count
                        }})</CardTitle
                    >
                    <Link
                        href="/renewals?contact=1"
                        class="text-sm text-primary hover:underline"
                        >See all</Link
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="renewal in props.sections.renewals.rows"
                        :key="`${renewal.contractId}-${renewal.renewalOn}`"
                        class="flex flex-col gap-2 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/clients/${renewal.clientId}`"
                                class="font-medium hover:underline"
                                >{{ renewal.clientName }}</Link
                            >
                            <p class="text-muted-foreground">
                                {{ renewal.contractName }} · renews
                                {{ formatDate(renewal.renewalOn) }}
                                ({{ renewal.timingLabel }}) ·
                                <MoneyText
                                    :cents="renewal.amountCents"
                                    :symbol="page.props.settings.currencySymbol"
                                />
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ renewal.stepLabel }}
                            </p>
                        </div>
                        <RenewalActions
                            :renewal="renewal"
                            :reasons="props.declineReasons"
                            :reload-only="['sections']"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.deadlines &&
                    props.sections.deadlines.count > 0
                "
            >
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle
                        >Deadlines this week ({{
                            props.sections.deadlines.count
                        }})</CardTitle
                    >
                    <Link
                        href="/deadlines?tab=overdue"
                        class="text-sm text-primary hover:underline"
                        >See all</Link
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <DeadlineItem
                        v-for="deadline in props.sections.deadlines.rows"
                        :key="deadline.id"
                        :deadline="deadline"
                    />
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.monitors && props.sections.monitors.count > 0
                "
            >
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle
                        >Monitors not up ({{
                            props.sections.monitors.count
                        }})</CardTitle
                    >
                    <Link
                        href="/monitors"
                        class="text-sm text-primary hover:underline"
                        >See all</Link
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="monitor in props.sections.monitors.rows"
                        :key="monitor.id"
                        class="flex items-center justify-between gap-2 px-4 py-3 text-sm"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/services/${monitor.serviceId}?tab=monitors`"
                                class="font-medium hover:underline"
                                >{{ monitor.serviceName }}</Link
                            >
                            <span class="text-muted-foreground">
                                · {{ monitor.clientName }}</span
                            >
                            <p class="text-muted-foreground">
                                {{ monitor.kindLabel
                                }}<template v-if="monitor.detail"
                                    >: {{ monitor.detail }}</template
                                >
                            </p>
                            <p
                                v-if="monitor.since"
                                class="text-xs text-muted-foreground"
                            >
                                Since {{ formatDateTime(monitor.since) }}
                            </p>
                        </div>
                        <StatusBadge
                            :status="monitorStatus[monitor.status] ?? 'pending'"
                            :labels="{
                                [monitorStatus[monitor.status] ?? 'pending']:
                                    monitor.statusLabel,
                            }"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.mismatches &&
                    props.sections.mismatches.count > 0
                "
            >
                <CardHeader>
                    <CardTitle
                        >Paid longer than the provider runs ({{
                            props.sections.mismatches.count
                        }})</CardTitle
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="mismatch in props.sections.mismatches.rows"
                        :key="`${mismatch.serviceId}-${mismatch.message}`"
                        class="px-4 py-3 text-sm"
                    >
                        <Link
                            :href="`/services/${mismatch.serviceId}`"
                            class="font-medium hover:underline"
                            >{{ mismatch.serviceName }}</Link
                        >
                        <span class="text-muted-foreground">
                            · {{ mismatch.clientName }}</span
                        >
                        <p class="text-destructive">{{ mismatch.message }}</p>
                    </div>
                    <p
                        v-if="shown(props.sections.mismatches)"
                        class="px-4 py-3 text-xs text-muted-foreground"
                    >
                        {{ shown(props.sections.mismatches) }} Each service's
                        page shows its own.
                    </p>
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.overdue && props.sections.overdue.count > 0
                "
            >
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle
                        >Overdue dues ({{
                            props.sections.overdue.count
                        }})</CardTitle
                    >
                    <Link
                        href="/dues?tab=overdue"
                        class="text-sm text-primary hover:underline"
                        >See all</Link
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="due in props.sections.overdue.rows"
                        :key="due.id"
                        class="flex items-center justify-between gap-2 px-4 py-3 text-sm"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/clients/${due.clientId}`"
                                class="font-medium hover:underline"
                                >{{ due.clientName }}</Link
                            >
                            <p class="text-xs text-destructive">
                                Due
                                {{ due.dueOn ? formatDate(due.dueOn) : '' }},
                                {{ due.daysLate }} days late
                            </p>
                        </div>
                        <MoneyText
                            :cents="due.remainingCents"
                            :symbol="page.props.settings.currencySymbol"
                            class="font-medium"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.suspensions &&
                    props.sections.suspensions.count > 0
                "
            >
                <CardHeader
                    class="flex flex-row items-center justify-between space-y-0"
                >
                    <CardTitle
                        >Could be suspended ({{
                            props.sections.suspensions.count
                        }})</CardTitle
                    >
                    <Link
                        href="/services/non-payment"
                        class="text-sm text-primary hover:underline"
                        >See all</Link
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="row in props.sections.suspensions.rows"
                        :key="row.serviceId"
                        class="flex items-center justify-between gap-2 px-4 py-3 text-sm"
                    >
                        <div class="min-w-0">
                            <Link
                                :href="`/services/${row.serviceId}`"
                                class="font-medium hover:underline"
                                >{{ row.serviceName }}</Link
                            >
                            <span class="text-muted-foreground">
                                · {{ row.clientName }}</span
                            >
                            <p class="text-xs text-muted-foreground">
                                Due
                                {{ row.dueOn ? formatDate(row.dueOn) : '' }},
                                {{ row.days }} days unpaid
                            </p>
                        </div>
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
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.rotations &&
                    props.sections.rotations.count > 0
                "
            >
                <CardHeader>
                    <CardTitle
                        >Secrets to change ({{
                            props.sections.rotations.count
                        }})</CardTitle
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="row in props.sections.rotations.rows"
                        :key="row.id"
                        class="px-4 py-3 text-sm"
                    >
                        <Link
                            :href="row.url"
                            class="font-medium hover:underline"
                            >{{ row.label }}</Link
                        >
                        <span class="text-muted-foreground">
                            · {{ row.clientName
                            }}{{
                                row.serviceName ? `, ${row.serviceName}` : ''
                            }}</span
                        >
                        <p class="text-xs text-destructive">
                            Due {{ row.dueOn ? formatDate(row.dueOn) : '' }}
                        </p>
                    </div>
                    <p
                        v-if="shown(props.sections.rotations)"
                        class="px-4 py-3 text-xs text-muted-foreground"
                    >
                        {{ shown(props.sections.rotations) }} The most overdue
                        come first; each client's Credentials tab shows its own.
                    </p>
                </CardContent>
            </Card>

            <Card
                v-if="
                    props.sections.handovers &&
                    props.sections.handovers.count > 0
                "
            >
                <CardHeader>
                    <CardTitle
                        >Credentials of ended services ({{
                            props.sections.handovers.count
                        }})</CardTitle
                    >
                </CardHeader>
                <CardContent class="divide-y p-0">
                    <div
                        v-for="row in props.sections.handovers.rows"
                        :key="row.id"
                        class="px-4 py-3 text-sm"
                    >
                        <Link
                            :href="row.url"
                            class="font-medium hover:underline"
                            >{{ row.label }}</Link
                        >
                        <span class="text-muted-foreground">
                            · {{ row.clientName
                            }}{{
                                row.serviceName ? `, ${row.serviceName}` : ''
                            }}</span
                        >
                        <p class="text-xs text-muted-foreground">
                            Hand it over to the client, or remove it.
                        </p>
                    </div>
                    <p
                        v-if="shown(props.sections.handovers)"
                        class="px-4 py-3 text-xs text-muted-foreground"
                    >
                        {{ shown(props.sections.handovers) }} Each client's
                        Credentials tab shows its own.
                    </p>
                </CardContent>
            </Card>
        </div>
    </div>

    <ConfirmDialog
        v-model:open="confirmOpen"
        title="Mark this follow-up as done?"
        :description="`“${completing?.summary ?? ''}” for ${completing?.clientName ?? 'this client'} leaves the follow-up lists. This cannot be undone.`"
        confirm-label="Mark as done"
        :processing="processing"
        @confirm="done"
    />
</template>
