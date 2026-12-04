<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import ServiceDetailsFields from '@/components/services/ServiceDetailsFields.vue';
import type {
    ServiceDetailsValues,
    ServiceFormOptions,
} from '@/components/services/types';
import { useClearErrorsOnEdit } from '@/composables/useClearErrorsOnEdit';
import { formatMoney, toCalendarDate } from '@/lib/format';

/**
 * Adding a service to a client (with what pays for it), editing one, or describing the
 * service that replaces it. One form, so the three never drift apart.
 */
type Props = {
    mode: 'create' | 'edit' | 'replace';
    clientId: number;
    options: ServiceFormOptions;
    service?: App.Data.ServiceShowData | null;
    /** A running contract bills the service (edit and replace). */
    billed?: boolean;
    /**
     * The person may change those contracts. Otherwise a replacement or a new mailbox count
     * leaves billing as it is, so the form does not offer to move it.
     */
    canChangeBilling?: boolean;
};

const props = withDefaults(defineProps<Props>(), {
    service: null,
    billed: false,
    canChangeBilling: true,
});
const open = defineModel<boolean>('open', { default: false });
const page = usePage();
const today = toCalendarDate(new Date());

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';

const form = useForm({
    service_type_id: null as number | null,
    name: '',
    hostname: '',
    identifier: '',
    managed_by: 'us',
    supplier_id: null as number | null,
    description: '',
    warranty_until: null as string | null,
    details: {} as ServiceDetailsValues,
    status: 'active',
    since: null as string | null,
    deadlines: {} as Record<string, string | null>,
    sync_billing: true,
    move_billing: true,
    billing: {
        mode: 'none' as 'none' | 'existing' | 'new',
        contract_id: null as number | null,
        quantity: 1,
        unit_amount_cents: null as number | null,
        cycle: null as string | null,
        starts_on: today as string | null,
        auto_renew: true,
    },
});

useClearErrorsOnEdit(form);

const type = computed(
    () =>
        props.options.types.find(
            (entry) => entry.id === form.service_type_id,
        ) ?? null,
);
const kind = computed(
    () =>
        props.options.kinds.find(
            (entry) =>
                entry.value === (type.value?.kind ?? props.service?.kind),
        ) ?? null,
);
const canBill = computed(
    () =>
        props.mode === 'create' &&
        (props.options.contracts.length > 0 || props.options.canCreateContract),
);

// Types offered: in an edit, only those of the same kind (a service keeps its kind).
const groups = computed(() =>
    props.options.kinds
        .filter(
            (entry) =>
                props.mode !== 'edit' || entry.value === props.service?.kind,
        )
        .map((entry) => ({
            label: entry.label,
            types: props.options.types.filter(
                (option) =>
                    option.kind === entry.value &&
                    (option.active ||
                        option.id === props.service?.serviceTypeId),
            ),
        }))
        .filter((group) => group.types.length > 0),
);

const suggestedName = computed(() => {
    if (!kind.value) {
        return 'Name';
    }

    if (kind.value.isApp) {
        return `App name (${kind.value.value === 'android_app' ? 'Android' : 'iOS'})`;
    }

    const host = form.hostname
        .trim()
        .toLowerCase()
        .replace(/^[a-z]+:\/\//, '')
        .replace(/^www\./, '')
        .replace(/[/?#].*$/, '')
        .replace(/\.$/, '');

    return host !== ''
        ? `${kind.value.label} – ${host}`
        : `${type.value?.name ?? kind.value.label}`;
});

const sinceLabel = computed(
    () =>
        ({
            pending: 'Ordered on',
            in_progress: 'Work started on',
            active: 'Live since',
        })[form.status] ?? 'Since',
);

const mailboxChanged = computed(
    () =>
        props.mode === 'edit' &&
        props.service?.kind === 'email' &&
        (props.service.details.mailbox_count ?? null) !==
            (form.details.mailbox_count ?? null),
);

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.reset();
    form.clearErrors();
    form.billing.starts_on = toCalendarDate(new Date());

    const service = props.service;

    if (props.mode === 'edit' && service) {
        form.service_type_id = service.serviceTypeId;
        form.name = service.name;
        form.hostname = service.hostname ?? '';
        form.identifier = service.identifier ?? '';
        form.managed_by = service.managedBy;
        form.supplier_id = service.supplierId;
        form.description = service.description ?? '';
        form.warranty_until = service.warrantyUntil;
        form.details = { ...service.details };
        return;
    }

    if (props.mode === 'replace' && service) {
        form.hostname = service.hostname ?? '';
        form.identifier = service.identifier ?? '';
        form.managed_by = service.managedBy;
        form.supplier_id = service.supplierId;
        form.since = today;
    }
});

// Picking a product prefills what it usually is: supplier, billing cycle and price.
watch(
    () => form.service_type_id,
    (id, previous) => {
        if (props.mode === 'edit' || id === null) {
            return;
        }

        const chosen = props.options.types.find((entry) => entry.id === id);
        const before = props.options.types.find(
            (entry) => entry.id === previous,
        );

        if (!chosen) {
            return;
        }

        if (before?.kind !== chosen.kind && props.mode === 'create') {
            form.details = {};
        }

        if (chosen.defaultSupplierId !== null) {
            form.supplier_id = chosen.defaultSupplierId;
        }

        form.billing.unit_amount_cents = chosen.defaultUnitAmountCents;
        form.billing.cycle =
            chosen.defaultCycle &&
            props.options.cycles.some(
                (cycle) => cycle.value === chosen.defaultCycle,
            )
                ? chosen.defaultCycle
                : null;
    },
);

// "Quantity follows the service": the mailboxes are what is billed.
watch(
    () => form.details.mailbox_count,
    (count) => {
        if (kind.value?.value === 'email' && typeof count === 'number') {
            form.billing.quantity = Math.max(1, count);
        }
    },
);

const billingTotal = computed(() =>
    form.billing.unit_amount_cents === null
        ? null
        : form.billing.unit_amount_cents * Math.max(1, form.billing.quantity),
);

function money(cents: number): string {
    return formatMoney(cents, page.props.settings.currencySymbol);
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    };

    form.transform((data) => {
        const base = {
            service_type_id: data.service_type_id,
            name: data.name,
            hostname: kind.value?.usesHostname ? data.hostname : null,
            identifier: kind.value?.identifierLabel ? data.identifier : null,
            managed_by: data.managed_by,
            supplier_id: data.supplier_id,
            description: data.description,
            details: data.details,
        };

        if (props.mode === 'edit') {
            return {
                ...base,
                warranty_until: data.warranty_until,
                sync_billing: data.sync_billing,
            };
        }

        const fresh = {
            ...base,
            status: data.status,
            since: data.since,
            deadlines: data.status === 'active' ? data.deadlines : {},
        };

        if (props.mode === 'replace') {
            return { ...fresh, move_billing: data.move_billing };
        }

        const billing = data.billing;

        return {
            ...fresh,
            billing:
                billing.mode === 'none'
                    ? { mode: 'none' }
                    : billing.mode === 'existing'
                      ? {
                            mode: 'existing',
                            contract_id: billing.contract_id,
                            quantity: billing.quantity,
                            unit_amount_cents: billing.unit_amount_cents,
                        }
                      : billing,
        };
    });

    if (props.mode === 'edit' && props.service) {
        form.patch(`/services/${props.service.id}`, options);
    } else if (props.mode === 'replace' && props.service) {
        form.post(`/services/${props.service.id}/replace`, options);
    } else {
        form.post(`/clients/${props.clientId}/services`, options);
    }
}

const title = computed(() =>
    props.mode === 'edit'
        ? `Edit ${props.service?.name ?? 'service'}`
        : props.mode === 'replace'
          ? `Replace ${props.service?.name ?? 'service'}`
          : 'Add a service',
);

const replaceDescription = computed(() => {
    const ends =
        'Describe the service that takes over. The current one ends with the reason "Replaced"';

    if (!props.billed) {
        return `${ends}.`;
    }

    return props.canChangeBilling
        ? `${ends}, and its billing moves to the new one at the same price.`
        : `${ends}. Its contract keeps billing it until finance moves the line to the new one.`;
});

const description = computed(() =>
    props.mode === 'edit'
        ? 'Changes to the name, domain, plan, mailboxes, supplier or who manages it appear on the timeline.'
        : props.mode === 'replace'
          ? replaceDescription.value
          : 'What we run for this client, and what pays for it.',
);
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="title"
        :description="description"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="[
            'service_type_id',
            'name',
            'hostname',
            'identifier',
            'status',
            'since',
            'billing.contract_id',
            'billing.unit_amount_cents',
            'billing.cycle',
            'billing.starts_on',
        ]"
        :submit-label="mode === 'replace' ? 'Replace' : 'Save'"
        wide
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="service-type">Product</Label>
                <select
                    id="service-type"
                    :class="selectClass"
                    :value="form.service_type_id ?? ''"
                    @change="
                        form.service_type_id =
                            Number(
                                ($event.target as HTMLSelectElement).value,
                            ) || null
                    "
                >
                    <option value="" disabled>Choose from the catalog</option>
                    <optgroup
                        v-for="group in groups"
                        :key="group.label"
                        :label="group.label"
                    >
                        <option
                            v-for="option in group.types"
                            :key="option.id"
                            :value="option.id"
                        >
                            {{ option.name }}
                        </option>
                    </optgroup>
                </select>
                <InputError :message="form.errors.service_type_id" />
            </div>

            <div class="space-y-2">
                <Label for="service-name">Name</Label>
                <Input
                    id="service-name"
                    v-model="form.name"
                    :placeholder="suggestedName"
                />
                <p v-if="mode !== 'edit'" class="text-xs text-muted-foreground">
                    Left empty, it is named "{{ suggestedName }}".
                </p>
                <InputError :message="form.errors.name" />
            </div>
        </div>

        <div v-if="kind" class="grid gap-4 sm:grid-cols-2">
            <div v-if="kind.usesHostname" class="space-y-2">
                <Label for="service-hostname">Domain</Label>
                <Input
                    id="service-hostname"
                    v-model="form.hostname"
                    placeholder="example.dz"
                    autocapitalize="off"
                    spellcheck="false"
                />
                <p class="text-xs text-muted-foreground">
                    Services on the same domain are shown together.
                </p>
                <InputError :message="form.errors.hostname" />
            </div>
            <div v-if="kind.identifierLabel" class="space-y-2">
                <Label for="service-identifier">{{
                    kind.identifierLabel
                }}</Label>
                <Input
                    id="service-identifier"
                    v-model="form.identifier"
                    :placeholder="
                        kind.value === 'android_app'
                            ? 'com.example.app'
                            : kind.value === 'ios_app'
                              ? 'com.example.app'
                              : undefined
                    "
                    autocapitalize="off"
                    spellcheck="false"
                    class="font-mono"
                />
                <InputError :message="form.errors.identifier" />
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="service-managed-by">Managed by</Label>
                <select
                    id="service-managed-by"
                    v-model="form.managed_by"
                    :class="selectClass"
                >
                    <option
                        v-for="option in options.managedBy"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="service-supplier">Supplier</Label>
                <select
                    id="service-supplier"
                    v-model="form.supplier_id"
                    :class="selectClass"
                >
                    <option :value="null">None</option>
                    <option
                        v-for="supplier in options.suppliers"
                        :key="supplier.id"
                        :value="supplier.id"
                    >
                        {{ supplier.name }}
                    </option>
                </select>
                <InputError :message="form.errors.supplier_id" />
            </div>
        </div>

        <div v-if="mode !== 'edit'" class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="service-status">Where it stands</Label>
                <select
                    id="service-status"
                    v-model="form.status"
                    :class="selectClass"
                >
                    <option
                        v-for="option in options.statuses"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>
                <InputError :message="form.errors.status" />
            </div>
            <div class="space-y-2">
                <Label for="service-since">{{ sinceLabel }}</Label>
                <DateInput
                    id="service-since"
                    v-model="form.since"
                    placeholder="Today"
                    :max="today"
                />
                <InputError :message="form.errors.since" />
            </div>
        </div>

        <div
            v-if="
                mode !== 'edit' &&
                form.status === 'active' &&
                kind &&
                kind.deadlinePrompts.length > 0
            "
            class="grid gap-4 sm:grid-cols-2"
        >
            <div
                v-for="prompt in kind.deadlinePrompts"
                :key="prompt.kind"
                class="space-y-2"
            >
                <Label :for="`service-deadline-${prompt.kind}`">
                    {{ prompt.label }}
                    <span class="font-normal text-muted-foreground"
                        >(if known)</span
                    >
                </Label>
                <DateInput
                    :id="`service-deadline-${prompt.kind}`"
                    v-model="form.deadlines[prompt.kind]"
                />
                <InputError
                    :message="
                        (form.errors as Record<string, string>)[
                            `deadlines.${prompt.kind}`
                        ]
                    "
                />
            </div>
        </div>

        <div v-if="mode === 'edit'" class="space-y-2">
            <Label for="service-warranty">Under warranty until</Label>
            <DateInput
                id="service-warranty"
                v-model="form.warranty_until"
                placeholder="No warranty"
                class="sm:w-1/2"
            />
            <InputError :message="form.errors.warranty_until" />
        </div>

        <div v-if="kind && kind.fields.length > 0" class="space-y-3">
            <p class="text-sm font-medium">{{ kind.label }} details</p>
            <ServiceDetailsFields
                v-model="form.details"
                :fields="kind.fields"
                :errors="form.errors"
                :services="
                    options.hostingServices.filter(
                        (hosting) => hosting.id !== service?.id,
                    )
                "
            />
        </div>

        <div
            v-if="mailboxChanged && billed && canChangeBilling"
            class="flex items-start gap-2 rounded-lg border bg-muted/30 p-3"
        >
            <Checkbox
                id="service-sync-billing"
                v-model="form.sync_billing"
                class="mt-0.5"
            />
            <div>
                <Label for="service-sync-billing"
                    >Bill the new number of mailboxes</Label
                >
                <p class="text-xs text-muted-foreground">
                    The contract line follows the count, so dues generated from
                    now on use it. Dues already generated keep their amount.
                </p>
            </div>
        </div>

        <p
            v-if="mailboxChanged && billed && !canChangeBilling"
            class="rounded-lg border bg-muted/30 p-3 text-xs text-muted-foreground"
        >
            Billing is not changed: its contract keeps the old number of
            mailboxes until finance changes it.
        </p>

        <div
            v-if="mode === 'replace' && billed && canChangeBilling"
            class="flex items-start gap-2 rounded-lg border bg-muted/30 p-3"
        >
            <Checkbox
                id="service-move-billing"
                v-model="form.move_billing"
                class="mt-0.5"
            />
            <div>
                <Label for="service-move-billing"
                    >Move its billing to the new service</Label
                >
                <p class="text-xs text-muted-foreground">
                    The contract lines point to the new service, same quantity
                    and price. Unchecked, they stay on the ended service until
                    someone changes the contract.
                </p>
            </div>
        </div>

        <div class="space-y-2">
            <Label for="service-description">Notes</Label>
            <textarea
                id="service-description"
                v-model="form.description"
                rows="2"
                class="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
            <p class="text-xs text-muted-foreground">
                What it is for. How it is set up goes in a runbook note on its
                page.
            </p>
        </div>

        <fieldset
            v-if="canBill"
            class="space-y-3 rounded-lg border p-3"
            aria-label="Billing"
        >
            <legend class="px-1 text-sm font-medium">What pays for it</legend>
            <div class="flex flex-col gap-2 text-sm sm:flex-row sm:gap-4">
                <label class="flex items-center gap-2">
                    <input
                        v-model="form.billing.mode"
                        type="radio"
                        value="none"
                    />
                    Not billed
                </label>
                <label
                    v-if="options.contracts.length > 0"
                    class="flex items-center gap-2"
                >
                    <input
                        v-model="form.billing.mode"
                        type="radio"
                        value="existing"
                    />
                    Add to a contract of this client
                </label>
                <label
                    v-if="options.canCreateContract"
                    class="flex items-center gap-2"
                >
                    <input
                        v-model="form.billing.mode"
                        type="radio"
                        value="new"
                    />
                    New contract
                </label>
            </div>
            <p
                v-if="form.billing.mode === 'none'"
                class="text-xs text-muted-foreground"
            >
                Included in something else, under warranty, or internal. It can
                be added to a contract later, from the contract.
            </p>

            <div v-if="form.billing.mode === 'existing'" class="space-y-2">
                <Label for="service-contract">Contract</Label>
                <select
                    id="service-contract"
                    v-model="form.billing.contract_id"
                    :class="selectClass"
                >
                    <option :value="null" disabled>Choose a contract</option>
                    <option
                        v-for="contract in options.contracts"
                        :key="contract.id"
                        :value="contract.id"
                    >
                        {{ contract.name }} · {{ contract.cycleLabel }} ·
                        {{ contract.amountFormatted }}
                    </option>
                </select>
                <p class="text-xs text-muted-foreground">
                    A line is added: the contract amount goes up from the next
                    due generated.
                </p>
                <InputError :message="form.errors['billing.contract_id']" />
            </div>

            <div
                v-if="form.billing.mode !== 'none'"
                class="grid gap-4 sm:grid-cols-3"
            >
                <div class="space-y-2">
                    <Label for="service-quantity">{{
                        type?.unitLabel ? `${type.unitLabel}s` : 'Quantity'
                    }}</Label>
                    <Input
                        id="service-quantity"
                        v-model.number="form.billing.quantity"
                        type="number"
                        min="1"
                    />
                    <InputError :message="form.errors['billing.quantity']" />
                </div>
                <div class="space-y-2 sm:col-span-2">
                    <Label for="service-unit-price"
                        >Price{{
                            type?.unitLabel ? ` per ${type.unitLabel}` : ''
                        }}</Label
                    >
                    <MoneyInput
                        id="service-unit-price"
                        v-model="form.billing.unit_amount_cents"
                        :symbol="page.props.settings.currencySymbol"
                    />
                    <p
                        v-if="
                            billingTotal !== null && form.billing.quantity > 1
                        "
                        class="text-xs text-muted-foreground"
                    >
                        {{ money(billingTotal) }} in total
                    </p>
                    <InputError
                        :message="form.errors['billing.unit_amount_cents']"
                    />
                </div>
            </div>

            <div
                v-if="form.billing.mode === 'new'"
                class="grid gap-4 sm:grid-cols-2"
            >
                <div class="space-y-2">
                    <Label for="service-cycle">Billed</Label>
                    <select
                        id="service-cycle"
                        v-model="form.billing.cycle"
                        :class="selectClass"
                    >
                        <option :value="null" disabled>Choose a cycle</option>
                        <option
                            v-for="cycle in options.cycles"
                            :key="cycle.value"
                            :value="cycle.value"
                        >
                            {{ cycle.label }}
                        </option>
                    </select>
                    <InputError :message="form.errors['billing.cycle']" />
                </div>
                <div class="space-y-2">
                    <Label for="service-billing-start"
                        >First period starts</Label
                    >
                    <DateInput
                        id="service-billing-start"
                        v-model="form.billing.starts_on"
                    />
                    <InputError :message="form.errors['billing.starts_on']" />
                </div>
                <div class="flex items-center gap-2 sm:col-span-2">
                    <Checkbox
                        id="service-auto-renew"
                        v-model="form.billing.auto_renew"
                    />
                    <Label for="service-auto-renew">Auto-renew</Label>
                </div>
            </div>
        </fieldset>
    </FormDialog>
</template>
