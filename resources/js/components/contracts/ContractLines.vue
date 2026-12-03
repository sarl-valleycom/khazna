<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { Plus, X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import { formatMoney } from '@/lib/format';
import { getJson } from '@/lib/http';

/**
 * A contract's lines (BIL-02): each one a service of the client, or free text such as a
 * set-up fee; a negative line is a discount. The contract amount is their total.
 */
export type ContractLine = {
    id: number | null;
    service_id: number | null;
    description: string;
    quantity: number;
    unit_amount_cents: number | null;
};

type ServiceOption = {
    id: number;
    name: string;
    reference: string | null;
    kind: string;
    clientName: string;
    ended: boolean;
    mailboxCount: number | null;
};

type Props = {
    /** The client whose services are offered; null for a supplier contract (search). */
    clientId: number | null;
    symbol: string;
    errors?: Record<string, string>;
    /** Services already on the lines, so their names show before any search. */
    known?: Array<{ id: number; name: string }>;
};

const props = withDefaults(defineProps<Props>(), {
    errors: () => ({}),
    known: () => [],
});
const lines = defineModel<ContractLine[]>({ required: true });

const options = ref<ServiceOption[]>([]);
const search = ref('');
const unavailable = ref(false);

async function load() {
    const params = new URLSearchParams();

    if (props.clientId) {
        params.set('client_id', String(props.clientId));
    } else if (search.value.trim().length >= 2) {
        params.set('q', search.value.trim());
    } else {
        options.value = [];
        return;
    }

    try {
        const result = await getJson<{ services: ServiceOption[] }>(
            `/services/options?${params.toString()}`,
        );
        options.value = result.services;
        unavailable.value = false;
    } catch {
        // Without access to services, lines are free text: the form still works.
        options.value = [];
        unavailable.value = true;
    }
}

let timer: ReturnType<typeof setTimeout> | undefined;

onMounted(load);
watch(
    () => props.clientId,
    () => load(),
);
watch(search, () => {
    clearTimeout(timer);
    timer = setTimeout(load, 300);
});

// Services picked during this edit, so a later search does not drop them.
const picked = ref(new Map<number, ServiceOption>());

// Selected services stay listed even when a search no longer returns them.
const choices = computed(() => {
    const listed = new Map(options.value.map((option) => [option.id, option]));

    for (const line of lines.value) {
        const kept =
            line.service_id === null
                ? undefined
                : picked.value.get(line.service_id);

        if (kept && !listed.has(kept.id)) {
            listed.set(kept.id, kept);
        }
    }

    for (const known of props.known) {
        if (!listed.has(known.id)) {
            listed.set(known.id, {
                id: known.id,
                name: known.name,
                reference: null,
                kind: '',
                clientName: '',
                ended: false,
                mailboxCount: null,
            });
        }
    }

    return [...listed.values()];
});

function choose(line: ContractLine, value: string) {
    const previous = choices.value.find(
        (option) => option.id === line.service_id,
    );
    line.service_id = value === '' ? null : Number(value);
    const chosen = choices.value.find(
        (option) => option.id === line.service_id,
    );

    if (!chosen) {
        return;
    }

    picked.value.set(chosen.id, chosen);

    if (line.description.trim() === '' || line.description === previous?.name) {
        line.description = chosen.name;
    }

    // An email plan is billed per mailbox: start from the service's count.
    if (chosen.mailboxCount && line.quantity === 1) {
        line.quantity = chosen.mailboxCount;
    }
}

function add() {
    lines.value = [
        ...lines.value,
        {
            id: null,
            service_id: null,
            description: '',
            quantity: 1,
            unit_amount_cents: null,
        },
    ];
}

function remove(index: number) {
    lines.value = lines.value.filter((_, position) => position !== index);
}

const total = computed(() =>
    lines.value.reduce(
        (sum, line) =>
            sum +
            (line.unit_amount_cents ?? 0) * Math.max(1, line.quantity || 1),
        0,
    ),
);

function lineError(index: number): string | undefined {
    return Object.entries(props.errors).find(([key]) =>
        key.startsWith(`lines.${index}.`),
    )?.[1];
}

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';
</script>

<template>
    <div class="space-y-2">
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm font-medium">Lines</p>
            <Input
                v-if="!props.clientId && !unavailable"
                v-model="search"
                class="h-8 w-56"
                placeholder="Find a service to link"
                aria-label="Find a service to link"
            />
        </div>

        <div
            v-for="(line, index) in lines"
            :key="index"
            class="grid gap-2 rounded-md border p-2 sm:grid-cols-12 sm:items-start"
        >
            <select
                v-if="!unavailable"
                :class="`${selectClass} sm:col-span-4`"
                :aria-label="`Service of line ${index + 1}`"
                :value="line.service_id ?? ''"
                @change="
                    choose(line, ($event.target as HTMLSelectElement).value)
                "
            >
                <option value="">No service (fee, discount…)</option>
                <option
                    v-for="option in choices"
                    :key="option.id"
                    :value="option.id"
                >
                    {{ option.name
                    }}{{
                        option.clientName && !props.clientId
                            ? ` · ${option.clientName}`
                            : ''
                    }}{{ option.ended ? ' (ended)' : '' }}
                </option>
            </select>
            <Input
                v-model="line.description"
                :class="unavailable ? 'sm:col-span-7' : 'sm:col-span-3'"
                placeholder="What it is"
                :aria-label="`Description of line ${index + 1}`"
            />
            <Input
                v-model.number="line.quantity"
                type="number"
                min="1"
                class="sm:col-span-1"
                :aria-label="`Quantity of line ${index + 1}`"
            />
            <MoneyInput
                v-model="line.unit_amount_cents"
                :symbol="props.symbol"
                class="sm:col-span-3"
                :aria-label="`Unit price of line ${index + 1}`"
            />
            <Button
                type="button"
                variant="ghost"
                size="icon-sm"
                class="justify-self-end"
                :disabled="lines.length === 1"
                :aria-label="`Remove line ${index + 1}`"
                @click="remove(index)"
            >
                <X class="size-4" />
            </Button>
            <InputError
                v-if="lineError(index)"
                class="sm:col-span-12"
                :message="lineError(index)"
            />
        </div>

        <div class="flex items-center justify-between gap-3">
            <Button type="button" variant="outline" size="sm" @click="add">
                <Plus class="mr-1 size-4" /> Add a line
            </Button>
            <p
                class="text-sm"
                :class="total <= 0 ? 'text-destructive' : 'font-medium'"
            >
                Total {{ formatMoney(total, props.symbol) }}
            </p>
        </div>
        <InputError
            :message="props.errors.lines ?? props.errors.amount_cents"
        />
    </div>
</template>
