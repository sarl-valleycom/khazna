<script setup lang="ts">
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/components/InputError.vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import FormDialog from '@/components/kit/FormDialog.vue';

type Props = {
    monitor: App.Data.ServiceMonitorData;
};

const props = defineProps<Props>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    target: '',
    expected: '',
    interval_minutes: 5,
    enabled: true,
});

watch(open, (value) => {
    if (!value) {
        return;
    }

    form.clearErrors();
    form.target = props.monitor.target;
    form.expected = (props.monitor.expected ?? []).join('\n');
    form.interval_minutes = props.monitor.intervalMinutes;
    form.enabled = props.monitor.enabled;
});

const dns = computed(
    () => props.monitor.kind === 'dns_mx' || props.monitor.kind === 'dns_a',
);

const intervals = [
    { value: 1, label: 'Every minute' },
    { value: 5, label: 'Every 5 minutes' },
    { value: 15, label: 'Every 15 minutes' },
    { value: 30, label: 'Every 30 minutes' },
    { value: 60, label: 'Every hour' },
    { value: 180, label: 'Every 3 hours' },
    { value: 360, label: 'Every 6 hours' },
    { value: 720, label: 'Twice a day' },
    { value: 1440, label: 'Once a day' },
];

function submit() {
    form.patch(`/monitors/${props.monitor.id}`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
}
</script>

<template>
    <FormDialog
        v-model:open="open"
        :title="props.monitor.kindLabel"
        submit-label="Save"
        :processing="form.processing"
        :errors="form.errors"
        :inline-fields="['target', 'expected', 'interval_minutes']"
        @submit="submit"
    >
        <div class="space-y-4">
            <div class="space-y-2">
                <Label for="monitor-target">Checks</Label>
                <Input id="monitor-target" v-model="form.target" />
                <InputError :message="form.errors.target" />
            </div>
            <div v-if="dns" class="space-y-2">
                <Label for="monitor-expected">
                    Expected
                    {{
                        props.monitor.kind === 'dns_mx'
                            ? 'mail hosts'
                            : 'addresses'
                    }}
                </Label>
                <textarea
                    id="monitor-expected"
                    v-model="form.expected"
                    rows="3"
                    placeholder="Learned on the first check when empty"
                    class="flex w-full rounded-md border border-input bg-transparent px-3 py-2 font-mono text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                />
                <InputError :message="form.errors.expected" />
            </div>
            <div class="space-y-2">
                <Label for="monitor-interval">How often</Label>
                <select
                    id="monitor-interval"
                    v-model.number="form.interval_minutes"
                    class="h-9 w-full rounded-md border border-input bg-transparent px-2 text-sm"
                >
                    <option
                        v-for="interval in intervals"
                        :key="interval.value"
                        :value="interval.value"
                    >
                        {{ interval.label }}
                    </option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <Checkbox id="monitor-enabled" v-model="form.enabled" />
                <Label for="monitor-enabled">Enabled</Label>
            </div>
        </div>
    </FormDialog>
</template>
