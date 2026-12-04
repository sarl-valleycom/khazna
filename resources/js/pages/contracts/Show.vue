<script setup lang="ts">
import { computed, ref, watchEffect } from 'vue';
import { Head, Link, usePage, setLayoutProps } from '@inertiajs/vue3';
import { ArrowLeft, FileText, Pencil } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ContractFormDialog from '@/components/contracts/ContractFormDialog.vue';
import ContractStatusActions from '@/components/contracts/ContractStatusActions.vue';
import MilestonesCard from '@/components/contracts/MilestonesCard.vue';
import AdjustDueDialog from '@/components/dues/AdjustDueDialog.vue';
import DueRow from '@/components/dues/DueRow.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import { formatDate, formatDateTime, formatMoney } from '@/lib/format';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Contracts', href: '/contracts' }] },
});

type Props = {
    contract: App.Data.ContractData;
    dues: App.Data.DueRowData[];
    clients: App.Data.ContractClientOptionData[];
    cycles: Array<{ value: string; label: string }>;
    types: Array<{ value: string; label: string }>;
    suppliers: Array<{ id: number; name: string }>;
    categories: Array<{ id: number; name: string }>;
    milestones: App.Data.MilestoneData[];
    lines: App.Data.ContractLineData[];
    cancelServices: { id: number; name: string }[];
};

const props = defineProps<Props>();
const page = usePage();

const dialogOpen = ref(false);
const title = computed(
    () => `${props.contract.displayName} · ${props.contract.partyName}`,
);

// Dues generated before the lines changed keep their old amount: offer to align each (BIL-03).
const differing = computed(() =>
    props.contract.cycle === 'once'
        ? []
        : props.dues.filter(
              (due) =>
                  due.abilities.adjust &&
                  due.amountDueCents !== props.contract.amountCents,
          ),
);
const adjusting = ref<App.Data.DueRowData | null>(null);
const adjustOpen = ref(false);

function adjust(due: App.Data.DueRowData) {
    adjusting.value = due;
    adjustOpen.value = true;
}

const symbol = computed(() => page.props.settings.currencySymbol);

// The static layout breadcrumb only names the section; add the record being viewed.
watchEffect(() =>
    setLayoutProps({
        breadcrumbs: [
            { title: 'Contracts', href: '/contracts' },
            { title: title.value, href: page.url },
        ],
    }),
);
</script>

<template>
    <Head :title="title" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader :title="title" :description="props.contract.directionLabel">
            <template #actions>
                <Button variant="outline" as-child>
                    <Link href="/contracts">
                        <ArrowLeft class="mr-1 size-4" /> All contracts
                    </Link>
                </Button>
                <Button
                    v-if="props.contract.abilities.update"
                    variant="outline"
                    @click="dialogOpen = true"
                >
                    <Pencil class="mr-1 size-4" /> Edit
                </Button>
            </template>
        </PageHeader>

        <div class="grid gap-4 sm:grid-cols-3">
            <Card>
                <CardHeader>
                    <CardTitle class="text-sm text-muted-foreground">
                        Amount
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <MoneyText
                        :cents="props.contract.amountCents"
                        :symbol="page.props.settings.currencySymbol"
                        :direction="props.contract.direction"
                        class="text-2xl"
                    />
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle class="text-sm text-muted-foreground">
                        Cycle
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-2xl font-semibold">
                        {{ props.contract.cycleLabel }}
                    </p>
                </CardContent>
            </Card>
            <Card>
                <CardHeader>
                    <CardTitle class="text-sm text-muted-foreground">
                        Status
                    </CardTitle>
                </CardHeader>
                <CardContent class="flex flex-wrap items-center gap-3">
                    <StatusBadge
                        :status="props.contract.status"
                        :labels="{
                            [props.contract.status]: props.contract.statusLabel,
                        }"
                    />
                    <ContractStatusActions
                        v-if="props.contract.abilities.changeStatus"
                        :contract-id="props.contract.id"
                        :status="props.contract.status"
                        :services="props.cancelServices"
                    />
                </CardContent>
            </Card>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>Contract details</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <p class="text-xs text-muted-foreground">
                            {{
                                props.contract.clientId ? 'Client' : 'Supplier'
                            }}
                        </p>
                        <Link
                            v-if="props.contract.clientId"
                            :href="`/clients/${props.contract.clientId}`"
                            class="font-medium hover:underline"
                        >
                            {{ props.contract.partyName }}
                        </Link>
                        <p v-else class="font-medium">
                            {{ props.contract.partyName }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">
                            Type and direction
                        </p>
                        <p>
                            {{ props.contract.typeLabel }} ·
                            {{ props.contract.directionLabel }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Period</p>
                        <p>
                            {{ formatDate(props.contract.startsOn) }} –
                            {{
                                props.contract.endsOn
                                    ? formatDate(props.contract.endsOn)
                                    : 'ongoing'
                            }}
                        </p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Auto-renew</p>
                        <p>{{ props.contract.autoRenew ? 'Yes' : 'No' }}</p>
                    </div>
                    <div>
                        <p class="text-xs text-muted-foreground">Created</p>
                        <p>
                            {{ formatDateTime(props.contract.createdAt) }}
                        </p>
                    </div>
                    <div v-if="props.contract.notes" class="sm:col-span-2">
                        <p class="text-xs text-muted-foreground">Notes</p>
                        <p class="mt-1 whitespace-pre-line">
                            {{ props.contract.notes }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>Attachment</CardTitle>
                </CardHeader>
                <CardContent>
                    <a
                        v-if="props.contract.attachmentName"
                        :href="`/contracts/${props.contract.id}/attachment`"
                        target="_blank"
                        rel="noopener"
                        class="flex items-center gap-2 text-sm font-medium hover:underline"
                    >
                        <FileText class="size-4" />
                        {{ props.contract.attachmentName }}
                    </a>
                    <p v-else class="text-sm text-muted-foreground">
                        No attachment yet.
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card v-if="props.lines.length > 0">
            <CardHeader>
                <CardTitle>Lines</CardTitle>
            </CardHeader>
            <CardContent class="p-0">
                <div class="divide-y text-sm">
                    <div
                        v-for="line in props.lines"
                        :key="line.id"
                        class="flex items-center justify-between gap-3 px-6 py-2.5"
                    >
                        <div class="min-w-0">
                            <Link
                                v-if="line.serviceId"
                                :href="`/services/${line.serviceId}`"
                                class="font-medium hover:underline"
                                >{{ line.description }}</Link
                            >
                            <p v-else class="font-medium">
                                {{ line.description }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <template v-if="line.serviceId"
                                    >{{ line.serviceReference }} ·
                                </template>
                                <template v-else>No service · </template>
                                {{ line.quantity }} ×
                                {{ formatMoney(line.unitAmountCents, symbol) }}
                            </p>
                        </div>
                        <span
                            class="shrink-0 tabular-nums"
                            :class="
                                line.amountCents < 0
                                    ? 'text-emerald-700 dark:text-emerald-400'
                                    : ''
                            "
                            >{{ formatMoney(line.amountCents, symbol) }}</span
                        >
                    </div>
                    <div
                        class="flex items-center justify-between gap-3 bg-muted/30 px-6 py-2.5 font-medium"
                    >
                        <span>Total</span>
                        <span class="tabular-nums">{{
                            formatMoney(props.contract.amountCents, symbol)
                        }}</span>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card
            v-if="differing.length > 0"
            class="border-amber-300/60 bg-amber-50/40 dark:bg-amber-500/5"
        >
            <CardHeader>
                <CardTitle>Open dues at another amount</CardTitle>
                <p class="text-sm text-muted-foreground">
                    These were generated before the contract changed and still
                    ask for their old amount. Adjust each one that should follow
                    the new amount of
                    {{ formatMoney(props.contract.amountCents, symbol) }}.
                </p>
            </CardHeader>
            <CardContent class="p-0">
                <div class="divide-y text-sm">
                    <div
                        v-for="due in differing"
                        :key="due.id"
                        class="flex items-center justify-between gap-3 px-6 py-2.5"
                    >
                        <span
                            >{{ due.dueOn ? formatDate(due.dueOn) : 'No date' }}
                            ·
                            {{ formatMoney(due.amountDueCents, symbol) }}</span
                        >
                        <Button size="sm" variant="outline" @click="adjust(due)"
                            >Adjust</Button
                        >
                    </div>
                </div>
            </CardContent>
        </Card>

        <MilestonesCard
            v-if="props.milestones.length > 0"
            :contract-id="props.contract.id"
            :milestones="props.milestones"
            :symbol="page.props.settings.currencySymbol"
            :can-manage="props.contract.abilities.update"
        />

        <Card>
            <CardHeader>
                <CardTitle>Dues</CardTitle>
            </CardHeader>
            <CardContent v-if="props.dues.length > 0" class="p-0">
                <div class="divide-y">
                    <DueRow
                        v-for="due in props.dues"
                        :key="due.id"
                        :due="due"
                        :symbol="page.props.settings.currencySymbol"
                    />
                </div>
            </CardContent>
            <CardContent v-else class="p-0">
                <EmptyState
                    title="No dues yet"
                    description="Generated and manual dues will appear here."
                />
            </CardContent>
        </Card>
    </div>

    <ContractFormDialog
        v-model:open="dialogOpen"
        :clients="props.clients"
        :cycles="props.cycles"
        :types="props.types"
        :suppliers="props.suppliers"
        :categories="props.categories"
        :contract="props.contract"
        :lines="props.lines"
    />

    <AdjustDueDialog
        v-if="adjusting"
        v-model:open="adjustOpen"
        :due="adjusting"
        :suggested-cents="props.contract.amountCents"
    />
</template>
