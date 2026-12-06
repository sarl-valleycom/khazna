<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, useForm, usePoll } from '@inertiajs/vue3';
import AttendanceNav from '@/components/attendance/AttendanceNav.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useAbilities } from '@/composables/useAbilities';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Attendance', href: '/attendance/sessions' },
            { title: 'Who is working', href: '/attendance/presence' },
        ],
    },
});

type Props = {
    presence: App.Data.AttendancePresenceData[];
    // Too many wrong codes paused check-in for everyone, until this time (HH:MM).
    codeEntryPausedUntil: string | null;
};

const props = defineProps<Props>();

const canManage = useAbilities().can('manage-attendance');

usePoll(30000, { only: ['presence', 'codeEntryPausedUntil'] });

const resuming = ref(false);

function resumeCodeEntry() {
    router.post(
        '/attendance/code-entry/resume',
        {},
        {
            preserveScroll: true,
            onStart: () => (resuming.value = true),
            onFinish: () => (resuming.value = false),
        },
    );
}

const counts = computed(() => ({
    working: props.presence.filter((row) => row.state === 'working').length,
    away: props.presence.filter((row) => row.state === 'away').length,
    offline: props.presence.filter((row) => row.state === 'offline').length,
}));

// Checking out someone who forgot, at the time they really stopped.
const checkingOut = ref<App.Data.AttendancePresenceData | null>(null);
const checkOutOpen = ref(false);
const checkOutForm = useForm({ ended_at: '', reason: '' });

function openCheckOut(row: App.Data.AttendancePresenceData) {
    checkOutForm.reset();
    checkOutForm.clearErrors();
    checkOutForm.ended_at = row.suggestedEndLocal ?? '';
    checkingOut.value = row;
    checkOutOpen.value = true;
}

function submitCheckOut() {
    if (!checkingOut.value?.sessionId) {
        return;
    }

    checkOutForm.post(
        `/attendance/sessions/${checkingOut.value.sessionId}/check-out`,
        {
            preserveScroll: true,
            onSuccess: () => (checkOutOpen.value = false),
        },
    );
}

function tone(state: string): string {
    return state === 'working'
        ? 'active'
        : state === 'away'
          ? 'warning'
          : 'inactive';
}
</script>

<template>
    <Head title="Who is working" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Who is working now"
            description="Refreshes every 30 seconds. Working means checked in, away means on a break."
        />

        <AttendanceNav />

        <div
            v-if="props.codeEntryPausedUntil"
            class="flex flex-col gap-3 rounded-xl border border-warning-border bg-warning/5 p-4 sm:flex-row sm:items-center sm:justify-between"
            data-testid="code-entry-paused"
        >
            <div class="space-y-1">
                <p class="font-medium">Check-in is paused</p>
                <p class="text-sm text-muted-foreground">
                    Too many wrong attendance codes were typed, so nobody can
                    enter their code until
                    {{ props.codeEntryPausedUntil }}. Someone may be guessing
                    codes.
                </p>
            </div>
            <Button
                v-if="canManage"
                :disabled="resuming"
                @click="resumeCodeEntry"
            >
                Resume check-in
            </Button>
        </div>

        <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Working</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ counts.working }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Away</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ counts.away }}
                </p>
            </div>
            <div class="rounded-xl border bg-card p-4">
                <p class="text-xs text-muted-foreground">Offline</p>
                <p class="text-2xl font-semibold tabular-nums">
                    {{ counts.offline }}
                </p>
            </div>
        </div>

        <div class="overflow-hidden rounded-xl border bg-card">
            <EmptyState
                v-if="props.presence.length === 0"
                title="No active employees"
                description="Add active employees to see who is working."
            />
            <div v-else class="divide-y">
                <div
                    v-for="row in props.presence"
                    :key="row.employeeId"
                    class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p class="font-medium">{{ row.name }}</p>
                        <p
                            v-if="row.sinceLabel"
                            class="text-xs text-muted-foreground"
                        >
                            {{ row.sinceLabel }}
                        </p>
                        <p
                            v-if="row.breakReason"
                            class="text-xs text-muted-foreground"
                        >
                            Break: {{ row.breakReason }}
                        </p>
                        <p v-if="row.overdue" class="text-xs text-warning">
                            Still checked in after their planned end ({{
                                row.plannedEndLabel
                            }}). Forgot to check out?
                        </p>
                    </div>
                    <div class="flex items-center gap-4">
                        <Button
                            v-if="canManage && row.sessionId"
                            :variant="row.overdue ? 'default' : 'outline'"
                            size="sm"
                            @click="openCheckOut(row)"
                        >
                            Check out...
                        </Button>
                        <p class="text-sm text-muted-foreground tabular-nums">
                            Today {{ row.todayFormatted }}
                        </p>
                        <StatusBadge
                            :status="tone(row.state)"
                            :labels="{
                                active: 'Working',
                                warning: 'Away',
                                inactive: 'Offline',
                            }"
                        />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <FormDialog
        v-model:open="checkOutOpen"
        :title="`Check out ${checkingOut?.name ?? ''}`"
        description="For someone who forgot to check out. The change needs a reason and is written to the audit log."
        submit-label="Check out"
        :processing="checkOutForm.processing"
        :errors="checkOutForm.errors"
        :submit-disabled="
            checkOutForm.ended_at === '' || checkOutForm.reason.trim() === ''
        "
        @submit="submitCheckOut"
    >
        <p v-if="checkingOut" class="text-sm text-muted-foreground">
            Checked in {{ checkingOut.checkedInLabel }}.
            <template v-if="checkingOut.plannedEndLabel">
                Planned end {{ checkingOut.plannedEndLabel }}.
            </template>
        </p>

        <div class="space-y-2">
            <Label for="check-out-at">Stopped working at</Label>
            <Input
                id="check-out-at"
                v-model="checkOutForm.ended_at"
                type="datetime-local"
            />
        </div>

        <div class="space-y-2">
            <Label for="check-out-reason">Reason</Label>
            <textarea
                id="check-out-reason"
                v-model="checkOutForm.reason"
                rows="2"
                class="flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                placeholder="Why are you checking them out? (required)"
            />
        </div>
    </FormDialog>
</template>
