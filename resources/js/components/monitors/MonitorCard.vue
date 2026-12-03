<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import MonitorDialog from '@/components/monitors/MonitorDialog.vue';
import { formatDate, formatDateTime } from '@/lib/format';

type Props = {
    monitor: App.Data.ServiceMonitorData;
};

const props = defineProps<Props>();
const editing = ref(false);
const checking = ref(false);

const statusMap: Record<string, string> = {
    up: 'active',
    warning: 'warning',
    down: 'overdue',
    unknown: 'pending',
};

function dayClass(day: { up: number; total: number }): string {
    if (day.total === 0) {
        return 'bg-muted';
    }

    if (day.up === day.total) {
        return 'bg-emerald-500';
    }

    return day.up / day.total >= 0.9 ? 'bg-amber-500' : 'bg-destructive';
}

function check() {
    checking.value = true;
    router.post(
        `/monitors/${props.monitor.id}/check`,
        {},
        { preserveScroll: true, onFinish: () => (checking.value = false) },
    );
}
</script>

<template>
    <Card :class="props.monitor.enabled ? '' : 'opacity-60'">
        <CardContent class="space-y-3 p-4 text-sm">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <p class="font-medium">{{ props.monitor.kindLabel }}</p>
                    <p class="truncate font-mono text-xs text-muted-foreground">
                        {{ props.monitor.target }}
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span
                        v-if="!props.monitor.enabled"
                        class="text-xs text-muted-foreground"
                        >Disabled</span
                    >
                    <StatusBadge
                        :status="statusMap[props.monitor.status] ?? 'pending'"
                        :labels="{
                            [statusMap[props.monitor.status] ?? 'pending']:
                                props.monitor.statusLabel,
                        }"
                    />
                </div>
            </div>

            <p v-if="props.monitor.detail" class="text-muted-foreground">
                {{ props.monitor.detail }}
            </p>

            <div>
                <div class="flex gap-1" aria-label="Last 7 days">
                    <div
                        v-for="day in props.monitor.days"
                        :key="day.date"
                        class="h-6 flex-1 rounded-sm"
                        :class="dayClass(day)"
                        :title="`${formatDate(day.date)}: ${day.total === 0 ? 'no checks' : `${day.up} of ${day.total} checks up`}`"
                    />
                </div>
                <p
                    class="mt-1 flex justify-between text-xs text-muted-foreground"
                >
                    <span>Last 7 days</span>
                    <span v-if="props.monitor.uptime30 !== null"
                        >{{ props.monitor.uptime30 }}% up over 30 days</span
                    >
                </p>
            </div>

            <p class="text-xs text-muted-foreground">
                {{
                    props.monitor.lastCheckedAt
                        ? `Checked ${formatDateTime(props.monitor.lastCheckedAt)}`
                        : 'Not checked yet'
                }}
                <template v-if="props.monitor.lastChangedAt">
                    · status since
                    {{ formatDateTime(props.monitor.lastChangedAt) }}</template
                >
                <template v-if="props.monitor.quiet">
                    · first week: no notifications yet</template
                >
            </p>

            <div v-if="props.monitor.canManage" class="flex gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    :disabled="checking"
                    @click="check"
                >
                    Check now
                </Button>
                <Button size="sm" variant="ghost" @click="editing = true">
                    Edit
                </Button>
            </div>
        </CardContent>
        <MonitorDialog v-model:open="editing" :monitor="props.monitor" />
    </Card>
</template>
