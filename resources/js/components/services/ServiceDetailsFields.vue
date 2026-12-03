<script setup lang="ts">
import { Plus, X } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import DateInput from '@/components/kit/DateInput.vue';
import type { ServiceDetailsValues } from '@/components/services/types';

/**
 * The technical details of one kind of service (SVC-02): the fields come from the kind's
 * Data class, so the form and the validation never disagree.
 */
type Field = App.Data.ServiceKindData['fields'][number];
type Pair = { key: string; value: string };

type Props = {
    fields: Field[];
    errors?: Record<string, string>;
    /** For a "service" field: the client's hosting services. */
    services?: Array<{ id: number; name: string }>;
    idPrefix?: string;
};

const props = withDefaults(defineProps<Props>(), {
    errors: () => ({}),
    services: () => [],
    idPrefix: 'details',
});

const details = defineModel<ServiceDetailsValues>({ required: true });

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm';
const textareaClass =
    'flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

function set(key: string, value: ServiceDetailsValues[string]) {
    details.value = { ...details.value, [key]: value };
}

function text(key: string): string {
    const value = details.value[key];

    return value === null || value === undefined ? '' : String(value);
}

function setText(key: string, value: string | number) {
    const trimmed = String(value);
    set(key, trimmed === '' ? null : trimmed);
}

function setNumber(key: string, value: string | number) {
    set(key, value === '' || value === null ? null : Number(value));
}

function date(key: string): string | null {
    const value = details.value[key];

    return typeof value === 'string' ? value : null;
}

function lines(key: string): string {
    const value = details.value[key];

    return Array.isArray(value) ? value.join('\n') : '';
}

function setLines(key: string, value: string) {
    const list = value
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => line !== '');
    set(key, list.length > 0 ? list : null);
}

function pairs(key: string): Pair[] {
    const value = details.value[key];

    return Array.isArray(value) ? (value as Pair[]) : [];
}

function setPair(key: string, index: number, part: keyof Pair, value: string) {
    const list = pairs(key).map((pair, position) =>
        position === index ? { ...pair, [part]: value } : pair,
    );
    set(key, list);
}

function addPair(key: string) {
    set(key, [...pairs(key), { key: '', value: '' }]);
}

function removePair(key: string, index: number) {
    const list = pairs(key).filter((_, position) => position !== index);
    set(key, list.length > 0 ? list : null);
}

function error(key: string): string | undefined {
    return (
        props.errors[`details.${key}`] ??
        Object.entries(props.errors).find(([name]) =>
            name.startsWith(`details.${key}.`),
        )?.[1]
    );
}

// Kept out of the template: a "//" inside an attribute trips up the type checker.
const urlPlaceholder = 'https://';
const id = (key: string) => `${props.idPrefix}-${key}`;
const wide = (field: Field) =>
    ['textarea', 'list', 'pairs'].includes(field.type);
</script>

<template>
    <div class="grid gap-4 sm:grid-cols-2">
        <div
            v-for="field in props.fields"
            :key="field.key"
            class="space-y-2"
            :class="wide(field) ? 'sm:col-span-2' : ''"
        >
            <template v-if="field.type === 'boolean'">
                <div class="flex items-center gap-2 pt-6">
                    <Checkbox
                        :id="id(field.key)"
                        :model-value="details[field.key] === true"
                        @update:model-value="
                            (value) => set(field.key, value === true)
                        "
                    />
                    <Label :for="id(field.key)">{{ field.label }}</Label>
                </div>
            </template>
            <template v-else>
                <Label :for="id(field.key)">{{ field.label }}</Label>

                <select
                    v-if="field.type === 'select'"
                    :id="id(field.key)"
                    :class="selectClass"
                    :value="text(field.key)"
                    @change="
                        setText(
                            field.key,
                            ($event.target as HTMLSelectElement).value,
                        )
                    "
                >
                    <option value="">Not set</option>
                    <option
                        v-for="option in field.options ?? []"
                        :key="option.value"
                        :value="option.value"
                    >
                        {{ option.label }}
                    </option>
                </select>

                <select
                    v-else-if="field.type === 'service'"
                    :id="id(field.key)"
                    :class="selectClass"
                    :value="text(field.key)"
                    @change="
                        setNumber(
                            field.key,
                            ($event.target as HTMLSelectElement).value,
                        )
                    "
                >
                    <option value="">Not set</option>
                    <option
                        v-for="service in props.services"
                        :key="service.id"
                        :value="String(service.id)"
                    >
                        {{ service.name }}
                    </option>
                </select>

                <DateInput
                    v-else-if="field.type === 'date'"
                    :id="id(field.key)"
                    :model-value="date(field.key)"
                    placeholder="Not set"
                    @update:model-value="
                        (value: string | null) => set(field.key, value)
                    "
                />

                <Input
                    v-else-if="field.type === 'number'"
                    :id="id(field.key)"
                    type="number"
                    min="0"
                    :model-value="text(field.key)"
                    @update:model-value="
                        (value: string | number) => setNumber(field.key, value)
                    "
                />

                <textarea
                    v-else-if="field.type === 'textarea'"
                    :id="id(field.key)"
                    rows="3"
                    :class="textareaClass"
                    :value="text(field.key)"
                    @input="
                        setText(
                            field.key,
                            ($event.target as HTMLTextAreaElement).value,
                        )
                    "
                ></textarea>

                <textarea
                    v-else-if="field.type === 'list'"
                    :id="id(field.key)"
                    rows="3"
                    :class="`${textareaClass} font-mono`"
                    :value="lines(field.key)"
                    @change="
                        setLines(
                            field.key,
                            ($event.target as HTMLTextAreaElement).value,
                        )
                    "
                ></textarea>

                <div v-else-if="field.type === 'pairs'" class="space-y-2">
                    <div
                        v-for="(pair, index) in pairs(field.key)"
                        :key="index"
                        class="flex gap-2"
                    >
                        <Input
                            :model-value="pair.key"
                            placeholder="Label"
                            class="w-1/3"
                            :aria-label="`Label ${index + 1}`"
                            @update:model-value="
                                (value) =>
                                    setPair(
                                        field.key,
                                        index,
                                        'key',
                                        String(value),
                                    )
                            "
                        />
                        <Input
                            :model-value="pair.value"
                            placeholder="Value"
                            :aria-label="`Value ${index + 1}`"
                            @update:model-value="
                                (value) =>
                                    setPair(
                                        field.key,
                                        index,
                                        'value',
                                        String(value),
                                    )
                            "
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon-sm"
                            :aria-label="`Remove ${pair.key || 'this line'}`"
                            @click="removePair(field.key, index)"
                        >
                            <X class="size-4" />
                        </Button>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        :disabled="pairs(field.key).length >= 20"
                        @click="addPair(field.key)"
                    >
                        <Plus class="mr-1 size-4" /> Add a line
                    </Button>
                </div>

                <Input
                    v-else-if="field.type === 'text' || field.type === 'url'"
                    :id="id(field.key)"
                    :type="field.type === 'url' ? 'url' : 'text'"
                    :placeholder="
                        field.type === 'url' ? urlPlaceholder : undefined
                    "
                    :model-value="text(field.key)"
                    @update:model-value="
                        (value: string | number) => setText(field.key, value)
                    "
                />
            </template>

            <p v-if="field.hint" class="text-xs text-muted-foreground">
                {{ field.hint }}
            </p>
            <InputError :message="error(field.key)" />
        </div>
    </div>
</template>
