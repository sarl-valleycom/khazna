<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Plus, Split, X } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import EmptyState from '@/components/kit/EmptyState.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import { formatDate, formatMoney } from '@/lib/format';

/**
 * Each old contract became one "Legacy subscription" service. Here the owner says what each
 * really is (LEG-02), or splits it into the services it covers (LEG-03). Rows without a
 * product are left for later.
 */
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Services', href: '/services' },
            { title: 'Classify', href: '/services/classify' },
        ],
    },
});

type Row = {
    id: number;
    reference: string | null;
    name: string;
    statusLabel: string;
    clientId: number;
    clientName: string;
    amountCents: number | null;
    amountFormatted: string | null;
    cycleLabel: string | null;
    anchorOn: string | null;
    contractId: number | null;
    splittable: boolean;
};

type Part = {
    service_type_id: number | null;
    name: string;
    target: string;
    amount_cents: number | null;
};

type Props = {
    rows: Row[];
    types: App.Data.ServiceTypeOptionData[];
    kinds: App.Data.ServiceKindData[];
};

const props = defineProps<Props>();
const page = usePage();

const blank = (): Part => ({
    service_type_id: null,
    name: '',
    target: '',
    amount_cents: null,
});

const parts = reactive<Record<number, Part[]>>(
    Object.fromEntries(props.rows.map((row) => [row.id, [blank()]])),
);
const errors = ref<Record<string, string>>({});
const submitted = ref<number[]>([]);
const processing = ref(false);

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';

const groups = computed(() =>
    props.kinds
        .map((kind) => ({
            label: kind.label,
            types: props.types.filter((type) => type.kind === kind.value),
        }))
        .filter((group) => group.types.length > 0),
);

function kindOf(part: Part): App.Data.ServiceKindData | null {
    const type = props.types.find((entry) => entry.id === part.service_type_id);

    return props.kinds.find((kind) => kind.value === type?.kind) ?? null;
}

function targetLabel(part: Part): string | null {
    const kind = kindOf(part);

    if (!kind) {
        return null;
    }

    return kind.usesHostname ? 'Domain' : kind.identifierLabel;
}

function placeholder(row: Row, part: Part): string {
    const type = props.types.find((entry) => entry.id === part.service_type_id);
    const kind = kindOf(part);

    if (!type || !kind) {
        return 'Name';
    }

    const host = part.target
        .trim()
        .toLowerCase()
        .replace(/^www\./, '');

    return kind.usesHostname && host !== ''
        ? `${kind.label} – ${host}`
        : `${type.name} – ${row.clientName}`;
}

function split(row: Row) {
    const list = parts[row.id];

    if (list.length === 1) {
        list[0].amount_cents = row.amountCents;
    }

    list.push(blank());
}

function unsplit(row: Row, index: number) {
    parts[row.id].splice(index, 1);

    if (parts[row.id].length === 1) {
        parts[row.id][0].amount_cents = null;
    }
}

function remaining(row: Row): number | null {
    if (row.amountCents === null || parts[row.id].length < 2) {
        return null;
    }

    return (
        row.amountCents -
        parts[row.id].reduce((sum, part) => sum + (part.amount_cents ?? 0), 0)
    );
}

const ready = computed(() =>
    props.rows.filter((row) => parts[row.id]?.[0]?.service_type_id !== null),
);

function rowErrors(row: Row): string[] {
    const index = submitted.value.indexOf(row.id);

    if (index === -1) {
        return [];
    }

    return Object.entries(errors.value)
        .filter(
            ([key]) =>
                key === `rows.${index}` || key.startsWith(`rows.${index}.`),
        )
        .map(([, message]) => message);
}

function money(cents: number): string {
    return formatMoney(cents, page.props.settings.currencySymbol);
}

function save() {
    const rows = ready.value;
    submitted.value = rows.map((row) => row.id);
    processing.value = true;

    router.post(
        '/services/classify',
        {
            rows: rows.map((row) => ({
                service_id: row.id,
                parts: parts[row.id].map((part) => ({
                    service_type_id: part.service_type_id,
                    name: part.name.trim() === '' ? null : part.name,
                    target: part.target.trim() === '' ? null : part.target,
                    amount_cents:
                        parts[row.id].length > 1 ? part.amount_cents : null,
                })),
            })),
        },
        {
            preserveScroll: true,
            onError: (messages) => (errors.value = messages),
            onSuccess: () => {
                errors.value = {};
                submitted.value = [];
            },
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Head title="Classify services from old contracts" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Classify services from old contracts"
            description='Each old contract became a "Legacy subscription". Say what it really is. If one contract pays for several things, split it: the parts must add up to its amount. Rows left empty wait for later.'
        >
            <template #actions>
                <Button
                    :disabled="ready.length === 0 || processing"
                    @click="save"
                >
                    Save {{ ready.length > 0 ? ready.length : '' }}
                    {{ ready.length === 1 ? 'row' : 'rows' }}
                </Button>
            </template>
        </PageHeader>

        <p
            v-if="errors.rows"
            class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive"
        >
            {{ errors.rows }}
        </p>

        <EmptyState
            v-if="props.rows.length === 0"
            title="Nothing left to classify"
            description="Every service brought over from the old contracts says what it is."
        />

        <div
            v-for="row in props.rows"
            :key="row.id"
            class="space-y-3 rounded-lg border p-4"
            :class="rowErrors(row).length > 0 ? 'border-destructive' : ''"
        >
            <div
                class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between"
            >
                <div>
                    <p class="font-medium">
                        <Link
                            :href="`/clients/${row.clientId}?tab=services`"
                            class="hover:underline"
                            >{{ row.clientName }}</Link
                        >
                        <span class="ml-2 text-xs text-muted-foreground">{{
                            row.reference
                        }}</span>
                    </p>
                    <p class="text-sm text-muted-foreground">
                        <template v-if="row.amountFormatted">
                            {{ row.amountFormatted }} ·
                            {{ row.cycleLabel }}</template
                        >
                        <template v-else>No running line</template>
                        <template v-if="row.anchorOn">
                            · since {{ formatDate(row.anchorOn) }}</template
                        >
                        · {{ row.statusLabel }}
                        <Link
                            v-if="row.contractId"
                            :href="`/contracts/${row.contractId}`"
                            class="ml-1 hover:underline"
                            >contract</Link
                        >
                    </p>
                </div>
                <Button
                    v-if="row.splittable"
                    variant="ghost"
                    size="sm"
                    :disabled="parts[row.id].length >= 10"
                    @click="split(row)"
                >
                    <component
                        :is="parts[row.id].length > 1 ? Plus : Split"
                        class="mr-1 size-4"
                    />
                    {{
                        parts[row.id].length > 1
                            ? 'Add a part'
                            : 'It covers several services'
                    }}
                </Button>
            </div>

            <div
                v-for="(part, index) in parts[row.id]"
                :key="index"
                class="grid gap-2 sm:grid-cols-12 sm:items-center"
            >
                <select
                    :class="`${selectClass} sm:col-span-3`"
                    :aria-label="`Product for ${row.clientName}`"
                    :value="part.service_type_id ?? ''"
                    @change="
                        part.service_type_id =
                            Number(
                                ($event.target as HTMLSelectElement).value,
                            ) || null
                    "
                >
                    <option value="">
                        {{ index === 0 ? 'Not yet' : 'Choose a product' }}
                    </option>
                    <optgroup
                        v-for="group in groups"
                        :key="group.label"
                        :label="group.label"
                    >
                        <option
                            v-for="type in group.types"
                            :key="type.id"
                            :value="type.id"
                        >
                            {{ type.name }}
                        </option>
                    </optgroup>
                </select>
                <Input
                    v-model="part.name"
                    :placeholder="placeholder(row, part)"
                    :aria-label="`Name for ${row.clientName}`"
                    class="sm:col-span-4"
                />
                <Input
                    v-model="part.target"
                    :placeholder="
                        targetLabel(part) ?? 'No domain or identifier'
                    "
                    :disabled="targetLabel(part) === null"
                    :aria-label="targetLabel(part) ?? 'Domain or identifier'"
                    autocapitalize="off"
                    spellcheck="false"
                    class="font-mono sm:col-span-3"
                    :class="parts[row.id].length > 1 ? '' : 'sm:col-span-5'"
                />
                <template v-if="parts[row.id].length > 1">
                    <MoneyInput
                        v-model="part.amount_cents"
                        :symbol="page.props.settings.currencySymbol"
                        :aria-label="`Amount of part ${index + 1}`"
                        class="sm:col-span-1"
                    />
                    <Button
                        variant="ghost"
                        size="icon-sm"
                        :aria-label="`Remove part ${index + 1}`"
                        @click="unsplit(row, index)"
                    >
                        <X class="size-4" />
                    </Button>
                </template>
            </div>

            <p
                v-if="remaining(row) !== null"
                class="text-xs"
                :class="
                    remaining(row) === 0
                        ? 'text-emerald-700 dark:text-emerald-400'
                        : 'text-amber-700 dark:text-amber-400'
                "
            >
                {{
                    remaining(row) === 0
                        ? 'The parts add up to the contract amount.'
                        : `${money(Math.abs(remaining(row) ?? 0))} ${(remaining(row) ?? 0) > 0 ? 'left to give to a part' : 'too much'}.`
                }}
            </p>

            <p
                v-for="message in rowErrors(row)"
                :key="message"
                class="text-sm text-destructive"
            >
                {{ message }}
            </p>
        </div>
    </div>
</template>
