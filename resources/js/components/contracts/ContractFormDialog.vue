<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import DateInput from '@/components/kit/DateInput.vue';
import FileInput from '@/components/kit/FileInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import ContractLines, {
    type ContractLine,
} from '@/components/contracts/ContractLines.vue';
import MilestoneRows, {
    type MilestoneRow,
} from '@/components/contracts/MilestoneRows.vue';
import { Input } from '@/components/ui/input';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { toCalendarDate } from '@/lib/format';

type Props = {
    clients: App.Data.ContractClientOptionData[];
    cycles: Array<{ value: string; label: string }>;
    types?: Array<{ value: string; label: string }>;
    suppliers?: Array<{ id: number; name: string }>;
    categories?: Array<{ id: number; name: string }>;
    contract?: App.Data.ContractData | null;
    /**
     * The contract's current lines, to edit them. Left out (a list page), an edit changes
     * the amount only, as before lines existed.
     */
    lines?: App.Data.ContractLineData[] | null;
};

const props = withDefaults(defineProps<Props>(), {
    contract: null,
    lines: null,
    types: () => [{ value: 'saas_renewal', label: 'SaaS renewal' }],
    suppliers: () => [],
    categories: () => [],
});

const open = defineModel<boolean>('open', { default: false });
const page = usePage();

const blankLine = (): ContractLine => ({
    id: null,
    service_id: null,
    description: '',
    quantity: 1,
    unit_amount_cents: null,
});

const form = useForm({
    type: 'saas_renewal',
    title: '',
    lines: [blankLine()] as ContractLine[],
    client_id: null as number | null,
    supplier_id: null as number | null,
    category_id: null as number | null,
    amount_cents: null as number | null,
    // No default: a wrong cycle silently bills the wrong dates, so it must be chosen.
    cycle: null as string | null,
    starts_on: toCalendarDate(new Date()),
    ends_on: null as string | null,
    auto_renew: true,
    notes: '',
    attachment: null as File | null,
    milestones: [] as MilestoneRow[],
    // A subscription that existed before Khazna: what happened to its current period.
    existing: false,
    current_period: null as App.Enums.CurrentPeriodStatus | null,
    paid_before_cents: null as number | null,
    paid_before_on: null as string | null,
});

useClearErrorsOnEdit(form);

const editing = computed(() => props.contract !== null);
const isCost = computed(() => form.type === 'recurring_cost');
const isProject = computed(() => form.type === 'custom_project');
// A new project is priced by its amount and milestones; everything else by its lines.
const usesLines = computed(() =>
    editing.value ? props.lines !== null : !isProject.value,
);
const knownServices = computed(() =>
    (props.lines ?? [])
        .filter((line) => line.serviceId !== null)
        .map((line) => ({
            id: Number(line.serviceId),
            name: line.serviceName ?? line.description,
        })),
);

const canRecordHistory = computed(
    () => page.props.auth.user?.abilities['record-history'] === true,
);
const periodOptions = computed(() =>
    [
        { value: 'paid_before_khazna', label: 'Paid before Khazna' },
        { value: 'partly_paid', label: 'Partly paid before Khazna' },
        { value: 'unpaid', label: 'Not paid yet' },
    ].filter((option) => canRecordHistory.value || option.value === 'unpaid'),
);

watch(
    () => form.existing,
    (existing) => {
        form.current_period = existing
            ? canRecordHistory.value
                ? 'paid_before_khazna'
                : 'unpaid'
            : null;
    },
);
const title = computed(() =>
    editing.value ? 'Edit contract' : 'New contract',
);

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.clearErrors();

    if (props.contract) {
        form.type = props.contract.type;
        form.title = props.contract.title ?? '';
        form.lines =
            props.lines && props.lines.length > 0
                ? props.lines.map((line) => ({
                      id: line.id,
                      service_id: line.serviceId,
                      description: line.description,
                      quantity: line.quantity,
                      unit_amount_cents: line.unitAmountCents,
                  }))
                : [
                      {
                          ...blankLine(),
                          description: props.contract.displayName,
                          unit_amount_cents: props.contract.amountCents,
                      },
                  ];
        form.client_id = props.contract.clientId;
        form.supplier_id = props.contract.supplierId;
        form.category_id = props.contract.categoryId;
        form.amount_cents = props.contract.amountCents;
        form.cycle = props.contract.cycle;
        form.starts_on = props.contract.startsOn;
        form.ends_on = props.contract.endsOn;
        form.auto_renew = props.contract.autoRenew;
        form.notes = props.contract.notes ?? '';
        return;
    }

    form.starts_on = toCalendarDate(new Date());
});

function chooseClient(value: unknown) {
    form.client_id = Number(value);
}

watch(
    () => form.type,
    (type) => {
        if (type === 'custom_project' && form.milestones.length === 0) {
            form.milestones = [
                {
                    label: 'Deposit',
                    mode: 'percent',
                    value: 40,
                    trigger: 'date',
                    due_on: toCalendarDate(new Date()),
                },
                {
                    label: 'Delivery',
                    mode: 'percent',
                    value: 60,
                    trigger: 'delivery',
                    due_on: null,
                },
            ];
        }
    },
);

// One plain line is just an amount: sent as such, the contract gets a line named after it.
function linesOrAmount(lines: ContractLine[]): Record<string, unknown> {
    const plain =
        lines.length === 1 &&
        lines[0].service_id === null &&
        lines[0].description.trim() === '';

    if (plain) {
        return {
            amount_cents:
                lines[0].unit_amount_cents === null
                    ? null
                    : lines[0].unit_amount_cents *
                      Math.max(1, lines[0].quantity),
        };
    }

    return {
        lines: lines.map((line) => ({
            ...line,
            quantity: Math.max(1, line.quantity || 1),
        })),
    };
}

function submit() {
    if (props.contract) {
        // An edit leaves out what only a new contract uses. The server refuses milestones
        // and a current period here, and those errors have no field to show next to.
        form.transform(
            ({
                lines,
                amount_cents,
                milestones: _milestones,
                existing: _existing,
                current_period: _period,
                paid_before_cents: _paidCents,
                paid_before_on: _paidOn,
                ...data
            }) => ({
                ...data,
                ...(usesLines.value ? { lines } : { amount_cents }),
            }),
        ).patch(`/contracts/${props.contract.id}`, {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });
        return;
    }

    form.transform((data) => {
        if (data.type === 'custom_project') {
            // A project has no cycle or renewal: its milestones are the schedule.
            const {
                cycle: _cycle,
                auto_renew: _renew,
                existing: _existing,
                current_period: _period,
                paid_before_cents: _paidCents,
                paid_before_on: _paidOn,
                ...project
            } = data;

            const { lines: _lines, ...withoutLines } = project;

            return {
                ...withoutLines,
                milestones: data.milestones.map((row) => ({
                    ...row,
                    due_on: row.trigger === 'date' ? row.due_on : null,
                })),
            };
        }

        const {
            milestones: _milestones,
            existing,
            current_period,
            paid_before_cents,
            paid_before_on,
            lines,
            amount_cents: _amount,
            ...others
        } = data;
        const rest = { ...others, ...linesOrAmount(lines) };

        if (!existing) {
            return rest;
        }

        return {
            ...rest,
            current_period,
            paid_before_cents:
                current_period === 'partly_paid' ? paid_before_cents : null,
            paid_before_on: current_period === 'unpaid' ? null : paid_before_on,
        };
    }).post('/contracts', {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="title"
        :description="
            editing
                ? 'Changing the amount only affects dues generated afterwards.'
                : isCost
                  ? 'A cost the company pays to a supplier on a cycle.'
                  : 'Create a SaaS renewal for a client.'
        "
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="[
            'client_id',
            'supplier_id',
            'category_id',
            'amount_cents',
            'cycle',
            'starts_on',
            'current_period',
            'paid_before_cents',
            'paid_before_on',
        ]"
        wide
        @submit="submit"
    >
        <div v-if="!editing && props.types.length > 1" class="space-y-2">
            <Label>Type</Label>
            <Select v-model="form.type">
                <SelectTrigger aria-label="Contract type">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="type in props.types"
                        :key="type.value"
                        :value="type.value"
                    >
                        {{ type.label }}
                    </SelectItem>
                </SelectContent>
            </Select>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div v-if="!isCost" class="space-y-2">
                <Label for="contract-client">Client</Label>
                <Select
                    :model-value="
                        form.client_id === null
                            ? undefined
                            : String(form.client_id)
                    "
                    :disabled="editing"
                    @update:model-value="chooseClient"
                >
                    <SelectTrigger id="contract-client">
                        <SelectValue placeholder="Choose a client" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="client in props.clients"
                            :key="client.id"
                            :value="String(client.id)"
                        >
                            {{ client.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <p v-if="editing" class="text-xs text-muted-foreground">
                    The client of an existing contract cannot be changed.
                </p>
                <InputError :message="form.errors.client_id" />
            </div>

            <div v-if="isCost" class="space-y-2">
                <Label>Supplier</Label>
                <Select
                    :model-value="
                        form.supplier_id === null
                            ? undefined
                            : String(form.supplier_id)
                    "
                    :disabled="editing"
                    @update:model-value="(v) => (form.supplier_id = Number(v))"
                >
                    <SelectTrigger aria-label="Supplier">
                        <SelectValue placeholder="Choose a supplier" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="supplier in props.suppliers"
                            :key="supplier.id"
                            :value="String(supplier.id)"
                        >
                            {{ supplier.name }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="form.errors.supplier_id" />
            </div>

            <div v-if="!usesLines" class="space-y-2">
                <Label for="contract-amount">Amount</Label>
                <MoneyInput
                    id="contract-amount"
                    v-model="form.amount_cents"
                    :symbol="page.props.settings.currencySymbol"
                />
                <InputError :message="form.errors.amount_cents" />
            </div>
        </div>

        <div v-if="isCost" class="space-y-2">
            <Label>Category</Label>
            <Select
                :model-value="
                    form.category_id === null
                        ? undefined
                        : String(form.category_id)
                "
                @update:model-value="(v) => (form.category_id = Number(v))"
            >
                <SelectTrigger aria-label="Category">
                    <SelectValue placeholder="Choose a category" />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="category in props.categories"
                        :key="category.id"
                        :value="String(category.id)"
                    >
                        {{ category.name }}
                    </SelectItem>
                </SelectContent>
            </Select>
            <p class="text-xs text-muted-foreground">
                Every due and payment of this cost is filed under it.
            </p>
            <InputError :message="form.errors.category_id" />
        </div>

        <div class="space-y-2">
            <Label for="contract-title">Name (optional)</Label>
            <Input
                id="contract-title"
                v-model="form.title"
                :placeholder="
                    props.types.find((type) => type.value === form.type)
                        ?.label ?? 'Contract'
                "
            />
            <p class="text-xs text-muted-foreground">
                How the contract is called on the client's page, for example
                "Website and hosting".
            </p>
            <InputError :message="form.errors.title" />
        </div>

        <ContractLines
            v-if="usesLines"
            v-model="form.lines"
            :client-id="isCost ? null : form.client_id"
            :symbol="page.props.settings.currencySymbol"
            :errors="form.errors"
            :known="knownServices"
        />
        <p
            v-if="usesLines && editing && isProject"
            class="text-xs text-muted-foreground"
        >
            A project's total stays as it is here: lines can be reworded or
            linked to services. Its amount changes by rebalancing the
            milestones.
        </p>

        <div class="grid gap-4 sm:grid-cols-2">
            <div v-if="!isProject" class="space-y-2">
                <Label>Cycle</Label>
                <Select v-model="form.cycle">
                    <SelectTrigger aria-label="Cycle">
                        <SelectValue placeholder="Choose a cycle" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem
                            v-for="cycle in props.cycles"
                            :key="cycle.value"
                            :value="cycle.value"
                        >
                            {{ cycle.label }}
                        </SelectItem>
                    </SelectContent>
                </Select>
                <InputError :message="form.errors.cycle" />
            </div>

            <div class="space-y-2">
                <Label for="contract-starts-on">{{
                    form.existing ? 'Current period started on' : 'Starts on'
                }}</Label>
                <DateInput id="contract-starts-on" v-model="form.starts_on" />
                <p v-if="form.existing" class="text-xs text-muted-foreground">
                    The date the period running today began, usually the last
                    renewal. The next due is one cycle later.
                </p>
                <InputError :message="form.errors.starts_on" />
            </div>
        </div>

        <div
            v-if="!editing && !isProject"
            class="space-y-3 rounded-lg border bg-muted/30 p-3"
        >
            <div class="flex items-start gap-2">
                <Checkbox
                    id="contract-existing"
                    v-model="form.existing"
                    class="mt-0.5"
                />
                <div>
                    <Label for="contract-existing">
                        This subscription already exists
                    </Label>
                    <p class="text-xs text-muted-foreground">
                        It started before Khazna, so its current period may
                        already be paid.
                    </p>
                </div>
            </div>

            <div v-if="form.existing" class="grid gap-4 sm:grid-cols-2">
                <div class="space-y-2">
                    <Label>Is the current period paid?</Label>
                    <Select v-model="form.current_period">
                        <SelectTrigger aria-label="Current period">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem
                                v-for="option in periodOptions"
                                :key="option.value"
                                :value="option.value"
                            >
                                {{ option.label }}
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    <p
                        v-if="!canRecordHistory"
                        class="text-xs text-muted-foreground"
                    >
                        Only the owner or finance can record a payment made
                        before Khazna. The period is created as unpaid.
                    </p>
                    <InputError :message="form.errors.current_period" />
                </div>

                <div
                    v-if="form.current_period === 'partly_paid'"
                    class="space-y-2"
                >
                    <Label for="contract-paid-before">Amount paid</Label>
                    <MoneyInput
                        id="contract-paid-before"
                        v-model="form.paid_before_cents"
                        :symbol="page.props.settings.currencySymbol"
                    />
                    <InputError :message="form.errors.paid_before_cents" />
                </div>

                <div
                    v-if="
                        form.current_period === 'paid_before_khazna' ||
                        form.current_period === 'partly_paid'
                    "
                    class="space-y-2"
                >
                    <Label for="contract-paid-on">Paid on (optional)</Label>
                    <DateInput
                        id="contract-paid-on"
                        v-model="form.paid_before_on"
                        placeholder="Start of the period"
                        :max="toCalendarDate(new Date())"
                    />
                    <InputError :message="form.errors.paid_before_on" />
                </div>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="contract-ends-on">Ends on (optional)</Label>
                <DateInput
                    id="contract-ends-on"
                    v-model="form.ends_on"
                    placeholder="No end date"
                    :min="form.starts_on"
                />
            </div>
        </div>

        <MilestoneRows
            v-if="isProject && !editing"
            v-model="form.milestones"
            :total-cents="form.amount_cents"
            :symbol="page.props.settings.currencySymbol"
            :errors="form.errors"
        />
        <p
            v-else-if="isProject"
            class="rounded-md bg-muted/50 p-3 text-sm text-muted-foreground"
        >
            A project's amount and milestones change from its page, by
            rebalancing the milestones.
        </p>

        <div v-if="!isProject" class="flex items-center gap-2">
            <Checkbox id="contract-auto-renew" v-model="form.auto_renew" />
            <div>
                <Label for="contract-auto-renew">Auto-renew</Label>
                <p class="text-xs text-muted-foreground">
                    Off means it bills until the end date, or for one cycle if
                    there is none.
                </p>
            </div>
        </div>

        <div class="space-y-2">
            <Label for="contract-notes">Notes</Label>
            <textarea
                id="contract-notes"
                v-model="form.notes"
                rows="3"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>

        <div class="space-y-2">
            <Label>Attachment (optional)</Label>
            <FileInput
                v-model="form.attachment"
                accept=".pdf,.jpg,.jpeg,.png,.webp"
                hint="PDF, JPG, PNG or WebP"
                :max-size-mb="10"
            />
            <p
                v-if="props.contract?.attachmentName"
                class="text-xs text-muted-foreground"
            >
                Current: {{ props.contract.attachmentName }}
            </p>
        </div>

        <div
            v-if="editing"
            class="rounded-lg border bg-muted/40 px-3 py-2 text-xs text-muted-foreground"
        >
            Changing the lines only affects dues generated afterwards. Dues
            already generated keep their amount; the contract page offers to
            adjust each open one.
        </div>
    </FormDialog>
</template>
