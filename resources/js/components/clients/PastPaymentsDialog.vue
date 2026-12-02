<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import FormDialog from '@/components/kit/FormDialog.vue';
import MoneyInput from '@/components/kit/MoneyInput.vue';
import { formatDate, formatMoney, toCalendarDate } from '@/lib/format';
import { getJson } from '@/lib/http';

type Props = {
    contract: App.Data.ContractData;
};

type Period = {
    period: string;
    periodEnd: string;
    recorded: boolean;
    status: string | null;
};

type Row = Period & {
    selected: boolean;
    amountCents: number | null;
    paidOn: string;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });
const page = usePage();
const today = toCalendarDate(new Date());

const years = ref(5);
const rows = ref<Row[]>([]);
const loading = ref(false);
const processing = ref(false);
const errors = ref<Record<string, string>>({});
const loadError = ref<string | null>(null);

async function load() {
    loading.value = true;
    loadError.value = null;

    try {
        const answer = await getJson<{
            periods: Period[];
            amountCents: number;
        }>(`/contracts/${props.contract.id}/past-periods?years=${years.value}`);

        rows.value = answer.periods.map((period) => ({
            ...period,
            selected: false,
            amountCents: answer.amountCents,
            paidOn: '',
        }));
    } catch (exception) {
        loadError.value =
            exception instanceof Error
                ? exception.message
                : 'The periods could not be loaded.';
    } finally {
        loading.value = false;
    }
}

// Immediate: the page mounts this dialog at the moment it opens, so "open" starts out true.
watch(
    open,
    (value) => {
        if (value) {
            errors.value = {};
            load();
        }
    },
    { immediate: true },
);

watch(years, () => load());

const chosen = computed(() =>
    rows.value.filter((row) => row.selected && !row.recorded),
);
const total = computed(() =>
    chosen.value.reduce((sum, row) => sum + (row.amountCents ?? 0), 0),
);

function submit() {
    processing.value = true;

    router.post(
        `/contracts/${props.contract.id}/past-payments`,
        {
            rows: chosen.value.map((row) => ({
                period: row.period,
                amount_cents: row.amountCents,
                paid_on: row.paidOn || null,
            })),
        },
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onError: (failures) => (errors.value = failures),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        title="Payments before Khazna"
        description="Tick the periods the client paid before Khazna existed. Each becomes a paid due in the client's history and statement; cash balances do not change."
        :submit-label="
            chosen.length === 0
                ? 'Record'
                : `Record ${chosen.length} (${formatMoney(total, page.props.settings.currencySymbol)})`
        "
        :submit-disabled="chosen.length === 0"
        :processing="processing"
        :errors="errors"
        wide
        @submit="submit"
    >
        <div class="flex items-center gap-2">
            <Label for="past-years">Show the last</Label>
            <select
                id="past-years"
                v-model.number="years"
                class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
            >
                <option :value="3">3 years</option>
                <option :value="5">5 years</option>
                <option :value="10">10 years</option>
                <option :value="15">15 years</option>
            </select>
        </div>

        <p v-if="loadError" class="text-sm text-destructive">{{ loadError }}</p>
        <p v-else-if="loading" class="text-sm text-muted-foreground">
            Loading…
        </p>

        <div
            v-else
            class="max-h-[50vh] divide-y overflow-y-auto rounded-md border"
        >
            <div
                v-for="row in rows"
                :key="row.period"
                class="grid items-center gap-2 p-2 sm:grid-cols-[auto_1fr_10rem_10rem]"
                :class="row.recorded ? 'bg-muted/40' : ''"
            >
                <Checkbox
                    :id="`past-${row.period}`"
                    v-model="row.selected"
                    :disabled="row.recorded"
                />
                <Label :for="`past-${row.period}`" class="font-normal">
                    {{ formatDate(row.period) }} –
                    {{ formatDate(row.periodEnd) }}
                    <span
                        v-if="row.recorded"
                        class="ml-1 text-xs text-muted-foreground"
                    >
                        already in Khazna ({{ row.status }})
                    </span>
                </Label>
                <template v-if="!row.recorded">
                    <MoneyInput
                        v-model="row.amountCents"
                        :symbol="page.props.settings.currencySymbol"
                        :aria-label="`Amount for ${formatDate(row.period)}`"
                    />
                    <Input
                        v-model="row.paidOn"
                        type="date"
                        :max="today"
                        :aria-label="`Paid on, for ${formatDate(row.period)}`"
                    />
                </template>
            </div>
        </div>
    </FormDialog>
</template>
