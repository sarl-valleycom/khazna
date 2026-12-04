<script setup lang="ts">
import { nextTick, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { formatMoney, parseMoneyInput } from '@/lib/format';

type Props = {
    id?: string;
    symbol?: string;
    disabled?: boolean;
    placeholder?: string;
};

const props = withDefaults(defineProps<Props>(), {
    symbol: 'DA',
    placeholder: '0.00',
});

const model = defineModel<number | null>({ default: null });
const emits = defineEmits<{ invalid: [message: string] }>();

const display = ref('');
const focused = ref(false);
const invalid = ref(false);

function toDisplay(cents: number | null): string {
    if (cents === null) {
        return '';
    }

    return formatMoney(cents, props.symbol).replace(` ${props.symbol}`, '');
}

watch(
    model,
    (value) => {
        // A non-null value arriving while the text is invalid did not come from
        // typing (typing invalid text sets null), so the parent replaced it.
        if (invalid.value && value !== null) {
            invalid.value = false;
            display.value = toDisplay(value);
            return;
        }

        if (!focused.value && !invalid.value) {
            display.value = toDisplay(value);
        }
    },
    { immediate: true },
);

function onInput(event: Event) {
    const value = (event.target as HTMLInputElement).value;
    display.value = value;

    const parsed = parseMoneyInput(value);

    if (parsed !== null && Number.isNaN(parsed)) {
        // Clear the model so a parent form can never submit a stale amount
        // that differs from what the user can see in the field.
        invalid.value = true;
        model.value = null;
        emits('invalid', 'Enter a valid amount.');
        return;
    }

    invalid.value = false;
    model.value = parsed;
}

function onFocus(event: FocusEvent) {
    focused.value = true;

    if (invalid.value || model.value === null) {
        return;
    }

    const editable = (model.value / 100).toFixed(2);

    if (editable === display.value) {
        return;
    }

    display.value = editable;

    // Rewriting the text collapses whatever the browser selected on focus (Tab, paste,
    // autofocus), so typing would be appended to the old amount. Select it all again
    // once Vue has put the new text in, so the first keystroke replaces it.
    const input = event.target as HTMLInputElement;

    void nextTick(() => {
        if (document.activeElement === input) {
            input.select();
        }
    });
}

function onBlur() {
    focused.value = false;

    // Leave invalid text visible (flagged) rather than silently discarding it.
    if (!invalid.value) {
        display.value = toDisplay(model.value);
    }
}
</script>

<template>
    <div class="relative">
        <Input
            :id="id"
            :model-value="display"
            :disabled="disabled"
            :placeholder="placeholder"
            inputmode="decimal"
            :aria-invalid="invalid || undefined"
            autocomplete="off"
            class="pr-10 text-right tabular-nums"
            @input="onInput"
            @focus="onFocus"
            @blur="onBlur"
        />
        <span
            class="pointer-events-none absolute inset-y-0 right-3 flex items-center text-xs text-muted-foreground"
        >
            {{ symbol }}
        </span>
    </div>
</template>
