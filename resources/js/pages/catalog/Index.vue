<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Service catalog', href: '/catalog' }] },
});

type Option = { value: string; label: string };

type CatalogType = {
    id: number;
    kind: string;
    kindLabel: string;
    name: string;
    description: string | null;
    defaultCycle: string | null;
    defaultCycleLabel: string | null;
    defaultUnitAmountCents: number | null;
    defaultUnitAmountFormatted: string | null;
    unitLabel: string | null;
    defaultSupplierId: number | null;
    defaultSupplierName: string | null;
    warrantyMonths: number | null;
    active: boolean;
    legacy: boolean;
    servicesCount: number;
};

type Props = {
    types: CatalogType[];
    kinds: Option[];
    cycles: Option[];
    suppliers: Array<{ id: number; name: string }>;
};

const props = defineProps<Props>();
const page = usePage();
const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';

const groups = computed(() =>
    props.kinds
        .map((kind) => ({
            ...kind,
            types: props.types.filter((type) => type.kind === kind.value),
        }))
        .filter((group) => group.types.length > 0),
);

const dialogOpen = ref(false);
const editing = ref<CatalogType | null>(null);
const form = useForm({
    kind: 'domain',
    name: '',
    description: '',
    default_cycle: null as string | null,
    default_unit_amount_cents: null as number | null,
    unit_label: '',
    default_supplier_id: null as number | null,
    warranty_months: null as number | null,
});

function openCreate(kind = 'domain') {
    editing.value = null;
    form.reset();
    form.clearErrors();
    form.kind = kind;
    dialogOpen.value = true;
}

function openEdit(type: CatalogType) {
    editing.value = type;
    form.clearErrors();
    form.kind = type.kind;
    form.name = type.name;
    form.description = type.description ?? '';
    form.default_cycle = type.defaultCycle;
    form.default_unit_amount_cents = type.defaultUnitAmountCents;
    form.unit_label = type.unitLabel ?? '';
    form.default_supplier_id = type.defaultSupplierId;
    form.warranty_months = type.warrantyMonths;
    dialogOpen.value = true;
}

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => (dialogOpen.value = false),
    };

    if (editing.value) {
        form.transform(({ kind: _kind, ...rest }) => rest).patch(
            `/catalog/${editing.value.id}`,
            options,
        );
        return;
    }

    form.transform((data) => data).post('/catalog', options);
}

function toggle(type: CatalogType) {
    router.patch(
        `/catalog/${type.id}`,
        { name: type.name, active: !type.active },
        { preserveScroll: true },
    );
}

// Deactivating takes a product out of the service form: asked first. Activating is not.
const deactivating = ref<CatalogType | null>(null);
const deactivateOpen = ref(false);
const deactivateProcessing = ref(false);

function askToggle(type: CatalogType) {
    if (!type.active) {
        toggle(type);

        return;
    }

    deactivating.value = type;
    deactivateOpen.value = true;
}

function deactivate() {
    if (!deactivating.value) {
        return;
    }

    deactivateProcessing.value = true;
    router.patch(
        `/catalog/${deactivating.value.id}`,
        { name: deactivating.value.name, active: false },
        {
            preserveScroll: true,
            onFinish: () => {
                deactivateProcessing.value = false;
                deactivateOpen.value = false;
            },
        },
    );
}

function move(type: CatalogType, direction: 'up' | 'down') {
    router.post(
        `/catalog/${type.id}/move`,
        { direction },
        { preserveScroll: true },
    );
}

function defaults(type: CatalogType): string {
    return [
        type.defaultCycleLabel ?? 'One-off',
        type.defaultUnitAmountFormatted
            ? `${type.defaultUnitAmountFormatted}${type.unitLabel ? ` per ${type.unitLabel}` : ''}`
            : type.unitLabel
              ? `priced per ${type.unitLabel}`
              : null,
        type.defaultSupplierName,
        type.warrantyMonths ? `${type.warrantyMonths} months warranty` : null,
    ]
        .filter(Boolean)
        .join(' · ');
}
</script>

<template>
    <Head title="Service catalog" />
    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Service catalog"
            description="What we sell, by kind. A new service starts from one of these, and its billing is prefilled from the defaults. Changing a default never changes existing services."
        >
            <template #actions>
                <Button @click="openCreate()">
                    <Plus class="mr-1 size-4" /> New product
                </Button>
            </template>
        </PageHeader>

        <Card v-for="group in groups" :key="group.value">
            <CardHeader class="flex flex-row items-center justify-between">
                <CardTitle>{{ group.label }}</CardTitle>
                <Button
                    variant="ghost"
                    size="sm"
                    @click="openCreate(group.value)"
                >
                    <Plus class="mr-1 size-4" /> Add
                </Button>
            </CardHeader>
            <CardContent class="p-0">
                <div class="divide-y">
                    <div
                        v-for="(type, index) in group.types"
                        :key="type.id"
                        class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-2">
                                <span class="font-medium">{{ type.name }}</span>
                                <StatusBadge
                                    v-if="!type.active"
                                    status="inactive"
                                />
                                <span
                                    v-if="type.legacy"
                                    class="text-xs text-muted-foreground"
                                    >holds services from old contracts</span
                                >
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ defaults(type) }} ·
                                {{ type.servicesCount }}
                                {{
                                    type.servicesCount === 1
                                        ? 'service'
                                        : 'services'
                                }}
                            </p>
                            <p
                                v-if="type.description"
                                class="mt-1 text-sm text-muted-foreground"
                            >
                                {{ type.description }}
                            </p>
                        </div>
                        <div class="flex shrink-0 items-center gap-1">
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Move ${type.name} up`"
                                :disabled="index === 0"
                                @click="move(type, 'up')"
                            >
                                <ArrowUp class="size-4" />
                            </Button>
                            <Button
                                variant="ghost"
                                size="icon-sm"
                                :aria-label="`Move ${type.name} down`"
                                :disabled="index === group.types.length - 1"
                                @click="move(type, 'down')"
                            >
                                <ArrowDown class="size-4" />
                            </Button>
                            <Button
                                variant="outline"
                                size="sm"
                                @click="openEdit(type)"
                                >Edit</Button
                            >
                            <Button
                                v-if="!type.legacy"
                                variant="ghost"
                                size="sm"
                                @click="askToggle(type)"
                            >
                                {{ type.active ? 'Deactivate' : 'Activate' }}
                            </Button>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>

    <ConfirmDialog
        v-model:open="deactivateOpen"
        :title="`Deactivate ${deactivating?.name ?? 'this product'}?`"
        description="It leaves the form for new services. Services that already use it keep it, and it can be activated again."
        confirm-label="Deactivate"
        :processing="deactivateProcessing"
        @confirm="deactivate"
    />

    <FormDialog
        v-model:open="dialogOpen"
        :title="editing ? `Edit ${editing.name}` : 'New product'"
        description="Defaults prefill new services and their billing. Leave a field empty when it varies."
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['kind', 'name', 'default_unit_amount_cents']"
        @submit="submit"
    >
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="type-kind">Kind</Label>
                <select
                    id="type-kind"
                    v-model="form.kind"
                    :class="selectClass"
                    :disabled="editing !== null"
                >
                    <option
                        v-for="kind in props.kinds"
                        :key="kind.value"
                        :value="kind.value"
                    >
                        {{ kind.label }}
                    </option>
                </select>
                <InputError :message="form.errors.kind" />
            </div>
            <div class="space-y-2">
                <Label for="type-name">Name</Label>
                <Input
                    id="type-name"
                    v-model="form.name"
                    placeholder="Google Workspace"
                    :disabled="editing?.legacy"
                />
                <InputError :message="form.errors.name" />
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="space-y-2">
                <Label for="type-cycle">Billed</Label>
                <select
                    id="type-cycle"
                    v-model="form.default_cycle"
                    :class="selectClass"
                >
                    <option :value="null">One-off, or it varies</option>
                    <option
                        v-for="cycle in props.cycles"
                        :key="cycle.value"
                        :value="cycle.value"
                    >
                        {{ cycle.label }}
                    </option>
                </select>
            </div>
            <div class="space-y-2">
                <Label for="type-supplier">Usual supplier</Label>
                <select
                    id="type-supplier"
                    v-model="form.default_supplier_id"
                    :class="selectClass"
                >
                    <option :value="null">None</option>
                    <option
                        v-for="supplier in props.suppliers"
                        :key="supplier.id"
                        :value="supplier.id"
                    >
                        {{ supplier.name }}
                    </option>
                </select>
            </div>
        </div>
        <div class="grid gap-4 sm:grid-cols-3">
            <div class="space-y-2 sm:col-span-2">
                <Label for="type-price">Unit price</Label>
                <MoneyInput
                    id="type-price"
                    v-model="form.default_unit_amount_cents"
                    :symbol="page.props.settings.currencySymbol"
                />
                <InputError :message="form.errors.default_unit_amount_cents" />
            </div>
            <div class="space-y-2">
                <Label for="type-unit">Per</Label>
                <Input
                    id="type-unit"
                    v-model="form.unit_label"
                    placeholder="mailbox"
                />
            </div>
        </div>
        <div class="space-y-2">
            <Label for="type-warranty">Warranty (months)</Label>
            <Input
                id="type-warranty"
                :model-value="form.warranty_months ?? ''"
                type="number"
                min="0"
                max="60"
                class="w-32"
                @update:model-value="
                    (value: string | number) =>
                        (form.warranty_months =
                            value === '' ? null : Number(value))
                "
            />
            <p class="text-xs text-muted-foreground">
                For delivered work: free fixes for this long after go-live.
            </p>
        </div>
        <div class="space-y-2">
            <Label for="type-description">Description</Label>
            <textarea
                id="type-description"
                v-model="form.description"
                rows="2"
                class="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
    </FormDialog>
</template>
