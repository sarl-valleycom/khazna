<script setup lang="ts">
import { computed, onMounted, ref, watch, watchEffect } from 'vue';
import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/vue3';
import {
    ArrowRight,
    BookOpen,
    Download,
    FileText,
    Pencil,
    Plus,
    Repeat,
    Trash2,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ClientTimeline from '@/components/clients/ClientTimeline.vue';
import CredentialsPanel from '@/components/credentials/CredentialsPanel.vue';
import AddDeadlineDialog from '@/components/deadlines/AddDeadlineDialog.vue';
import DeadlineItem from '@/components/deadlines/DeadlineItem.vue';
import MonitorCard from '@/components/monitors/MonitorCard.vue';
import NoteDialog from '@/components/clients/NoteDialog.vue';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import FileInput from '@/components/kit/FileInput.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import ServiceFormDialog from '@/components/services/ServiceFormDialog.vue';
import ServiceStatusDialog from '@/components/services/ServiceStatusDialog.vue';
import type {
    Option,
    ServiceBillingRow,
    ServiceCost,
    ServiceFormOptions,
    Transition,
} from '@/components/services/types';
import { formatDate, formatDateTime } from '@/lib/format';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Services', href: '/services' }] },
});

type HistoryRow = {
    id: number;
    from: string | null;
    to: string;
    toStatus: string;
    endReason: string | null;
    reason: string | null;
    effectiveOn: string;
    by: string | null;
};

type Props = {
    service: App.Data.ServiceShowData;
    transitions: Transition[];
    endReasons: Option[];
    history: HistoryRow[];
    billing: ServiceBillingRow[];
    cost: ServiceCost | null;
    canSeeMoney: boolean;
    notes: App.Data.NoteData[];
    runbooks: App.Data.NoteData[];
    attachments: App.Data.AttachmentData[];
    attachmentKinds: Option[];
    noteKinds: Option[];
    eventCategories: Option[];
    users: Array<{ id: number; name: string }>;
    form: ServiceFormOptions | null;
    deadlines: App.Data.ServiceDeadlineData[];
    deadlinePrompts: Array<{ kind: string; label: string }>;
    deadlineKinds: Option[];
    mismatches: string[];
    monitors: App.Data.ServiceMonitorData[];
    canAddMonitors: boolean;
    scheduledEnd: { on: string; reasonLabel: string | null } | null;
    suspendReason: string | null;
    canChangeBilling: boolean;
    vault: App.Data.VaultPanelData;
};

const props = defineProps<Props>();

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: [
            { title: 'Services', href: '/services' },
            {
                title: props.service.clientName,
                href: `/clients/${props.service.clientId}?tab=services`,
            },
            {
                title: props.service.name,
                href: `/services/${props.service.id}`,
            },
        ],
    }),
);

type Tab =
    | 'overview'
    | 'monitors'
    | 'timeline'
    | 'notes'
    | 'files'
    | 'credentials';

const tabs = computed<Array<{ value: Tab; label: string }>>(() => [
    { value: 'overview', label: 'Overview' },
    { value: 'monitors', label: `Monitors (${props.monitors.length})` },
    { value: 'timeline', label: 'Timeline' },
    {
        value: 'notes',
        label: `Notes (${props.notes.length + props.runbooks.length})`,
    },
    { value: 'files', label: `Files (${props.attachments.length})` },
    { value: 'credentials', label: `Credentials (${props.vault.count})` },
]);

const tab = ref<Tab>(
    (() => {
        const requested = new URLSearchParams(window.location.search).get(
            'tab',
        );

        return tabs.value.some((item) => item.value === requested)
            ? (requested as Tab)
            : 'overview';
    })(),
);

function show(value: Tab) {
    tab.value = value;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', value);
    window.history.replaceState(window.history.state, '', url);
}

const editOpen = ref(false);
const replaceOpen = ref(false);
const statusOpen = ref(false);
const transition = ref<Transition | null>(null);
const noteOpen = ref(false);
const noteKind = ref('runbook');

function openTransition(value: Transition) {
    transition.value = value;
    statusOpen.value = true;
}

const deadlineOpen = ref(false);
const deadlineKind = ref<string | null>(null);
const pendingDeadlines = computed(() =>
    props.deadlines.filter(
        (deadline) =>
            deadline.status === 'open' || deadline.status === 'missed',
    ),
);
const pastDeadlines = computed(() =>
    props.deadlines.filter(
        (deadline) =>
            deadline.status !== 'open' && deadline.status !== 'missed',
    ),
);

function addDeadline(kind: string | null = null) {
    deadlineKind.value = kind;
    deadlineOpen.value = true;
}

// An ended service keeps no deadline (its open ones were closed), and one not live yet is
// asked for its dates when it goes live.
const canAddDeadline = computed(
    () => props.service.abilities.update && props.service.status !== 'ended',
);
const askDates = computed(
    () =>
        (props.service.status === 'active' ||
            props.service.status === 'suspended') &&
        props.deadlinePrompts.length > 0,
);

// Links from other pages: "enter the registry expiry date", "suspend for non-payment".
onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    const kind = params.get('deadline');

    if (kind && canAddDeadline.value) {
        addDeadline(kind);
    }

    const suspend = props.transitions.find((item) => item.value === 'suspend');

    if (props.suspendReason && suspend) {
        openTransition(suspend);
    }
});

function addMonitors() {
    router.post(
        `/services/${props.service.id}/monitors`,
        {},
        { preserveScroll: true },
    );
}

function addNote(kind: string) {
    noteKind.value = kind;
    noteOpen.value = true;
}

// Choosing who looks after it asks first: the select would otherwise save on a slip.
const assignee = ref(String(props.service.assignedTo ?? ''));
const assigneeOpen = ref(false);
const assigning = ref(false);
const assigneeName = computed(
    () =>
        props.users.find((user) => String(user.id) === assignee.value)?.name ??
        null,
);

watch(
    () => props.service.assignedTo,
    (value) => (assignee.value = String(value ?? '')),
);
watch(assigneeOpen, (value) => {
    if (!value) {
        assignee.value = String(props.service.assignedTo ?? '');
    }
});

function chooseAssignee() {
    if (assignee.value !== String(props.service.assignedTo ?? '')) {
        assigneeOpen.value = true;
    }
}

function assign() {
    assigning.value = true;
    router.post(
        `/services/${props.service.id}/assign`,
        { user_id: assignee.value === '' ? null : Number(assignee.value) },
        {
            preserveScroll: true,
            onFinish: () => {
                assigning.value = false;
                assigneeOpen.value = false;
            },
        },
    );
}

function removeNote(note: App.Data.NoteData) {
    router.delete(`/notes/${note.id}`, { preserveScroll: true });
}

const upload = useForm({ file: null as File | null, kind: 'document' });

function uploadFile() {
    upload.post(`/services/${props.service.id}/attachments`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => upload.reset(),
    });
}

function removeFile(file: App.Data.AttachmentData) {
    router.delete(`/attachments/${file.id}`, { preserveScroll: true });
}

function size(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

const running = (row: ServiceBillingRow) =>
    row.current && (row.status === 'active' || row.status === 'paused');
const soleContracts = computed(() =>
    props.billing.filter((row) => running(row) && row.soleService),
);
const sharedContracts = computed(() =>
    props.billing.filter((row) => running(row) && !row.soleService),
);

const dates = computed(() =>
    [
        { label: 'Ordered', value: props.service.orderedOn },
        { label: 'Work started', value: props.service.startedOn },
        { label: 'Live since', value: props.service.activatedOn },
        { label: 'Suspended since', value: props.service.suspendedOn },
        { label: 'Ended', value: props.service.endedOn },
    ].filter((row) => row.value !== null),
);

const canReplace = computed(
    () =>
        props.service.abilities.update &&
        props.form !== null &&
        props.service.status !== 'ended',
);
</script>

<template>
    <Head :title="props.service.name" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader :title="props.service.name">
            <template #actions>
                <Button
                    v-for="item in props.transitions"
                    :key="item.value"
                    :variant="item.value === 'end' ? 'outline' : 'default'"
                    @click="openTransition(item)"
                >
                    {{ item.label }}
                </Button>
                <Button
                    v-if="canReplace"
                    variant="outline"
                    @click="replaceOpen = true"
                >
                    <Repeat class="mr-1 size-4" /> Replace
                </Button>
                <Button
                    v-if="props.service.abilities.update && props.form"
                    variant="outline"
                    @click="editOpen = true"
                >
                    <Pencil class="mr-1 size-4" /> Edit
                </Button>
            </template>
        </PageHeader>

        <div
            class="-mt-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
        >
            <span class="font-mono text-xs">{{ props.service.reference }}</span>
            <StatusBadge
                :status="props.service.status"
                :labels="{
                    [props.service.status]: props.service.statusLabel,
                }"
            />
            <span
                >{{ props.service.kindLabel }} ·
                {{ props.service.typeName }}</span
            >
            <span
                >for
                <Link
                    :href="`/clients/${props.service.clientId}?tab=services`"
                    class="font-medium text-foreground hover:underline"
                    >{{ props.service.clientName }}</Link
                ></span
            >
            <span v-if="props.service.hostname" class="font-mono"
                >· {{ props.service.hostname }}</span
            >
            <span v-if="props.service.identifier"
                >· {{ props.service.identifierLabel }}
                <span class="font-mono">{{
                    props.service.identifier
                }}</span></span
            >
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Looked after by</p>
                <select
                    v-if="props.service.abilities.update"
                    v-model="assignee"
                    class="-ml-1 w-full bg-transparent font-medium outline-none"
                    aria-label="Looked after by"
                    @change="chooseAssignee"
                >
                    <option value="">Nobody</option>
                    <option
                        v-for="user in props.users"
                        :key="user.id"
                        :value="user.id"
                    >
                        {{ user.name }}
                    </option>
                </select>
                <p v-else class="font-medium">
                    {{ props.service.assigneeName ?? 'Nobody' }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Managed by</p>
                <p class="font-medium">{{ props.service.managedByLabel }}</p>
                <p
                    v-if="props.service.supplierName"
                    class="text-xs text-muted-foreground"
                >
                    with {{ props.service.supplierName }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Paid through</p>
                <p class="font-medium">
                    {{
                        props.service.paidThrough
                            ? formatDate(props.service.paidThrough)
                            : props.billing.length > 0
                              ? 'No period paid yet'
                              : 'Not billed'
                    }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Warranty</p>
                <p class="font-medium">
                    {{
                        props.service.warrantyUntil
                            ? `${props.service.underWarranty ? 'Until' : 'Ended'} ${formatDate(props.service.warrantyUntil)}`
                            : 'None'
                    }}
                </p>
            </div>
        </div>

        <div
            v-if="props.service.isLegacy"
            class="flex flex-col gap-2 rounded-lg border border-amber-300/60 bg-amber-50/60 px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between dark:bg-amber-500/5"
        >
            <p>
                Brought over from an old contract. It still has to say what it
                really is: a domain, a mailbox plan, a website or an app.
            </p>
            <Button
                v-if="props.service.abilities.classify"
                size="sm"
                variant="outline"
                as-child
            >
                <Link href="/services/classify">Classify</Link>
            </Button>
        </div>

        <p
            v-if="props.scheduledEnd"
            class="rounded-lg border border-amber-300/60 bg-amber-50/60 px-3 py-2 text-sm dark:bg-amber-500/5"
        >
            Ends on {{ formatDate(props.scheduledEnd.on)
            }}<template v-if="props.scheduledEnd.reasonLabel">
                ({{ props.scheduledEnd.reasonLabel.toLowerCase() }})</template
            >: the client declined the renewal. It stays live until then.
        </p>

        <p
            v-for="mismatch in props.mismatches"
            :key="mismatch"
            class="rounded-lg border border-destructive/40 bg-destructive/5 px-3 py-2 text-sm"
            role="alert"
        >
            {{ mismatch }}
        </p>

        <p
            v-if="props.service.replacedBy"
            class="rounded-lg border bg-muted/40 px-3 py-2 text-sm"
        >
            Replaced by
            <Link
                :href="`/services/${props.service.replacedBy.id}`"
                class="font-medium hover:underline"
                >{{ props.service.replacedBy.name }}
                <ArrowRight class="inline size-3.5"
            /></Link>
        </p>
        <p
            v-if="props.service.replaces"
            class="rounded-lg border bg-muted/40 px-3 py-2 text-sm"
        >
            Took over from
            <Link
                :href="`/services/${props.service.replaces.id}`"
                class="font-medium hover:underline"
                >{{ props.service.replaces.name }}</Link
            >
        </p>

        <nav
            class="flex gap-1 overflow-x-auto border-b"
            aria-label="Service sections"
        >
            <button
                v-for="item in tabs"
                :key="item.value"
                type="button"
                class="-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap transition-colors"
                :class="
                    tab === item.value
                        ? 'border-primary font-medium text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-current="tab === item.value ? 'page' : undefined"
                @click="show(item.value)"
            >
                {{ item.label }}
            </button>
        </nav>

        <div v-if="tab === 'overview'" class="grid gap-4 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
                <Card>
                    <CardHeader>
                        <CardTitle>Details</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <dl
                            v-if="props.service.detailsDisplay.length > 0"
                            class="grid gap-x-6 gap-y-2 sm:grid-cols-2"
                        >
                            <div
                                v-for="row in props.service.detailsDisplay"
                                :key="row.label"
                            >
                                <dt class="text-xs text-muted-foreground">
                                    {{ row.label }}
                                </dt>
                                <dd
                                    class="break-words whitespace-pre-line"
                                    :class="
                                        row.type === 'list' ? 'font-mono' : ''
                                    "
                                >
                                    <a
                                        v-if="row.type === 'url'"
                                        :href="row.value"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-primary hover:underline"
                                        >{{ row.value }}</a
                                    >
                                    <template v-else-if="row.type === 'date'">{{
                                        formatDate(row.value)
                                    }}</template>
                                    <template v-else>{{ row.value }}</template>
                                </dd>
                            </div>
                        </dl>
                        <p v-else class="text-muted-foreground">
                            No details recorded yet.
                        </p>
                        <p
                            v-if="props.service.description"
                            class="border-t pt-3 whitespace-pre-line"
                        >
                            {{ props.service.description }}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>What pays for it</CardTitle>
                    </CardHeader>
                    <CardContent class="p-0">
                        <div
                            v-if="props.billing.length > 0"
                            class="divide-y text-sm"
                        >
                            <div
                                v-for="row in props.billing"
                                :key="row.contractId"
                                class="flex flex-col gap-1 px-6 py-3 sm:flex-row sm:items-center sm:justify-between"
                                :class="
                                    row.current ? '' : 'text-muted-foreground'
                                "
                            >
                                <div class="min-w-0">
                                    <p
                                        class="flex flex-wrap items-center gap-2"
                                    >
                                        <Link
                                            v-if="row.url"
                                            :href="row.url"
                                            class="font-medium hover:underline"
                                            >{{ row.name }}</Link
                                        >
                                        <span v-else class="font-medium">{{
                                            row.name
                                        }}</span>
                                        <StatusBadge
                                            :status="row.status"
                                            :labels="{
                                                [row.status]: row.statusLabel,
                                            }"
                                        />
                                        <span
                                            v-if="!row.current"
                                            class="text-xs"
                                            >no longer on it</span
                                        >
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ row.cycleLabel }}
                                        <template v-if="row.lines">
                                            · {{ row.lines }}</template
                                        >
                                    </p>
                                </div>
                                <div
                                    class="flex shrink-0 flex-wrap gap-x-4 text-xs sm:justify-end"
                                >
                                    <span
                                        v-if="row.amountFormatted"
                                        class="font-medium text-foreground"
                                        >{{ row.amountFormatted }}</span
                                    >
                                    <span v-if="row.paidThrough"
                                        >paid through
                                        {{ formatDate(row.paidThrough) }}</span
                                    >
                                    <span v-if="row.nextDueOn"
                                        >next due
                                        {{ formatDate(row.nextDueOn) }}</span
                                    >
                                </div>
                            </div>
                        </div>
                        <EmptyState
                            v-else
                            title="Not billed"
                            description="No contract line points to this service: it is included in something else, under warranty, or internal."
                        />
                    </CardContent>
                </Card>

                <Card v-if="props.cost">
                    <CardHeader>
                        <CardTitle>What it costs us</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <p
                            v-if="props.cost.rows.length === 0"
                            class="text-muted-foreground"
                        >
                            No supplier contract line points to this service.
                        </p>
                        <div
                            v-for="(row, index) in props.cost.rows"
                            :key="index"
                            class="flex items-center justify-between gap-3"
                        >
                            <span
                                >{{ row.supplierName }} ·
                                {{ row.description }}</span
                            >
                            <span class="text-muted-foreground"
                                >{{ row.amountFormatted }} ·
                                {{ row.cycleLabel }}</span
                            >
                        </div>
                        <p
                            v-if="props.cost.rows.length > 0"
                            class="border-t pt-2 font-medium"
                        >
                            {{ props.cost.yearlyFormatted }} a year
                        </p>
                    </CardContent>
                </Card>
            </div>

            <div class="space-y-4">
                <Card>
                    <CardHeader
                        class="flex flex-row items-center justify-between gap-2 space-y-0"
                    >
                        <CardTitle>Deadlines</CardTitle>
                        <Button
                            v-if="canAddDeadline"
                            size="sm"
                            variant="ghost"
                            @click="addDeadline()"
                        >
                            <Plus class="mr-1 size-4" /> Add
                        </Button>
                    </CardHeader>
                    <CardContent class="p-0">
                        <div
                            v-if="askDates"
                            class="border-b px-4 pb-3 text-sm text-muted-foreground"
                        >
                            <p
                                v-for="prompt in props.deadlinePrompts"
                                :key="prompt.kind"
                            >
                                No {{ prompt.label.toLowerCase() }} yet.
                                <button
                                    v-if="canAddDeadline"
                                    type="button"
                                    class="text-primary hover:underline"
                                    @click="addDeadline(prompt.kind)"
                                >
                                    Enter it
                                </button>
                            </p>
                        </div>
                        <div
                            v-if="pendingDeadlines.length > 0"
                            class="divide-y"
                        >
                            <DeadlineItem
                                v-for="deadline in pendingDeadlines"
                                :key="deadline.id"
                                :deadline="deadline"
                                :show-service="false"
                                :users="props.users"
                            />
                        </div>
                        <p
                            v-else-if="!askDates"
                            class="px-4 pb-4 text-sm text-muted-foreground"
                        >
                            No deadline at a provider.
                        </p>
                        <details
                            v-if="pastDeadlines.length > 0"
                            class="border-t px-4 py-2 text-sm"
                        >
                            <summary
                                class="cursor-pointer text-muted-foreground"
                            >
                                Handled ({{ pastDeadlines.length }})
                            </summary>
                            <div class="divide-y">
                                <DeadlineItem
                                    v-for="deadline in pastDeadlines"
                                    :key="deadline.id"
                                    :deadline="deadline"
                                    :show-service="false"
                                />
                            </div>
                        </details>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Key dates</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <p
                            v-for="row in dates"
                            :key="row.label"
                            class="flex justify-between gap-3"
                        >
                            <span class="text-muted-foreground">{{
                                row.label
                            }}</span>
                            <span>{{ formatDate(String(row.value)) }}</span>
                        </p>
                        <p
                            v-if="props.service.endReasonLabel"
                            class="flex justify-between gap-3"
                        >
                            <span class="text-muted-foreground"
                                >Why it ended</span
                            >
                            <span>{{ props.service.endReasonLabel }}</span>
                        </p>
                        <p
                            v-if="dates.length === 0"
                            class="text-muted-foreground"
                        >
                            No dates yet.
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Status history</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <ol class="relative space-y-3 border-l pl-4 text-sm">
                            <li
                                v-for="change in props.history"
                                :key="change.id"
                            >
                                <span
                                    class="absolute -left-[5px] mt-1.5 size-2.5 rounded-full border bg-background"
                                    :class="
                                        change.toStatus === 'ended'
                                            ? 'border-muted-foreground'
                                            : change.toStatus === 'active'
                                              ? 'border-emerald-500 bg-emerald-500'
                                              : 'border-amber-500'
                                    "
                                />
                                <p class="font-medium">
                                    {{ change.to }}
                                    <span
                                        v-if="change.endReason"
                                        class="font-normal text-muted-foreground"
                                        >· {{ change.endReason }}</span
                                    >
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    {{ formatDate(change.effectiveOn) }}
                                    <template v-if="change.by">
                                        · {{ change.by }}</template
                                    >
                                </p>
                                <p
                                    v-if="change.reason"
                                    class="text-xs whitespace-pre-line text-muted-foreground"
                                >
                                    {{ change.reason }}
                                </p>
                            </li>
                        </ol>
                    </CardContent>
                </Card>
            </div>
        </div>

        <div v-if="tab === 'monitors'" class="space-y-4">
            <div
                v-if="props.canAddMonitors"
                class="flex flex-col gap-2 rounded-lg border bg-muted/30 px-3 py-2 text-sm sm:flex-row sm:items-center sm:justify-between"
            >
                <p>
                    This service is missing some of the usual checks for its
                    kind.
                </p>
                <Button size="sm" variant="outline" @click="addMonitors">
                    Add the usual monitors
                </Button>
            </div>
            <div
                v-if="props.monitors.length > 0"
                class="grid gap-4 md:grid-cols-2"
            >
                <MonitorCard
                    v-for="monitor in props.monitors"
                    :key="monitor.id"
                    :monitor="monitor"
                />
            </div>
            <Card v-else>
                <CardContent class="p-0">
                    <EmptyState
                        title="No monitor"
                        description="Websites, hosting, email and domains get their checks when they go live."
                    />
                </CardContent>
            </Card>
        </div>

        <ClientTimeline
            v-if="tab === 'timeline'"
            :client-id="props.service.clientId"
            :service-id="props.service.id"
            :categories="props.eventCategories"
            :pinned="[]"
        />

        <div v-if="tab === 'notes'" class="space-y-4">
            <div v-if="props.service.abilities.annotate" class="flex gap-2">
                <Button size="sm" @click="addNote('runbook')">
                    <BookOpen class="mr-1 size-4" /> How it is set up
                </Button>
                <Button size="sm" variant="outline" @click="addNote('note')">
                    <Plus class="mr-1 size-4" /> Note
                </Button>
            </div>

            <Card>
                <CardHeader>
                    <CardTitle>How it is set up</CardTitle>
                </CardHeader>
                <CardContent class="space-y-3">
                    <p
                        v-if="props.runbooks.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        Where it runs, how to deploy it, what to check when it
                        breaks. Write it once, so nobody has to rediscover it.
                    </p>
                    <article
                        v-for="note in props.runbooks"
                        :key="note.id"
                        class="rounded-lg border p-3"
                    >
                        <div class="flex items-start justify-between gap-3">
                            <p class="text-sm whitespace-pre-line">
                                {{ note.body }}
                            </p>
                            <Button
                                v-if="note.abilities.delete"
                                variant="ghost"
                                size="icon-sm"
                                aria-label="Remove this note"
                                @click="removeNote(note)"
                            >
                                <Trash2 class="size-3.5" />
                            </Button>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{ note.authorName ?? 'Someone' }} ·
                            {{ formatDateTime(note.createdAt) }}
                        </p>
                    </article>
                </CardContent>
            </Card>

            <Card v-if="props.notes.length > 0">
                <CardHeader>
                    <CardTitle>Notes</CardTitle>
                </CardHeader>
                <CardContent class="space-y-3">
                    <article
                        v-for="note in props.notes"
                        :key="note.id"
                        class="flex items-start justify-between gap-3 border-b pb-3 last:border-0 last:pb-0"
                    >
                        <div>
                            <p class="text-sm whitespace-pre-line">
                                {{ note.body }}
                            </p>
                            <p class="mt-1 text-xs text-muted-foreground">
                                {{ note.kindLabel }} ·
                                {{ note.authorName ?? 'Someone' }} ·
                                {{ formatDateTime(note.createdAt) }}
                            </p>
                        </div>
                        <Button
                            v-if="note.abilities.delete"
                            variant="ghost"
                            size="icon-sm"
                            aria-label="Remove this note"
                            @click="removeNote(note)"
                        >
                            <Trash2 class="size-3.5" />
                        </Button>
                    </article>
                </CardContent>
            </Card>
        </div>

        <div v-if="tab === 'files'" class="space-y-4">
            <Card v-if="props.service.abilities.upload">
                <CardContent
                    class="flex flex-col gap-3 pt-6 sm:flex-row sm:items-end"
                >
                    <div class="flex-1">
                        <FileInput
                            v-model="upload.file"
                            accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip"
                            hint="PDF, images or Office documents"
                            :max-size-mb="20"
                        />
                        <p
                            v-if="upload.errors.file"
                            class="mt-1 text-sm text-destructive"
                        >
                            {{ upload.errors.file }}
                        </p>
                    </div>
                    <select
                        v-model="upload.kind"
                        aria-label="Kind of file"
                        class="h-9 rounded-md border border-input bg-transparent px-2 text-sm"
                    >
                        <option
                            v-for="kind in props.attachmentKinds"
                            :key="kind.value"
                            :value="kind.value"
                        >
                            {{ kind.label }}
                        </option>
                    </select>
                    <Button
                        :disabled="!upload.file || upload.processing"
                        @click="uploadFile"
                        >Upload</Button
                    >
                </CardContent>
            </Card>
            <Card>
                <CardContent v-if="props.attachments.length > 0" class="p-0">
                    <div class="divide-y">
                        <div
                            v-for="file in props.attachments"
                            :key="file.id"
                            class="flex items-center justify-between gap-3 p-3"
                        >
                            <div
                                class="flex min-w-0 items-center gap-2 text-sm"
                            >
                                <FileText
                                    class="size-4 shrink-0 text-muted-foreground"
                                />
                                <div class="min-w-0">
                                    <p class="truncate font-medium">
                                        {{ file.name }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ file.kindLabel }} ·
                                        {{ size(file.sizeBytes) }} ·
                                        {{ file.uploadedBy }} ·
                                        {{ formatDateTime(file.uploadedAt) }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex gap-1">
                                <Button
                                    size="icon-sm"
                                    variant="ghost"
                                    as-child
                                    :aria-label="`Download ${file.name}`"
                                >
                                    <a :href="`/attachments/${file.id}`"
                                        ><Download class="size-4"
                                    /></a>
                                </Button>
                                <Button
                                    v-if="file.canDelete"
                                    size="icon-sm"
                                    variant="ghost"
                                    class="text-destructive"
                                    :aria-label="`Remove ${file.name}`"
                                    @click="removeFile(file)"
                                >
                                    <Trash2 class="size-4" />
                                </Button>
                            </div>
                        </div>
                    </div>
                </CardContent>
                <CardContent v-else class="p-0">
                    <EmptyState
                        title="No files yet"
                        description="Diagrams, exports, store screenshots, hand-over documents: keep them with the service."
                    />
                </CardContent>
            </Card>
        </div>

        <CredentialsPanel
            v-if="tab === 'credentials'"
            :vault="props.vault"
            :client-id="props.service.clientId"
            :service-id="props.service.id"
            :service-ended="props.service.status === 'ended'"
        />
    </div>

    <AddDeadlineDialog
        v-if="canAddDeadline"
        v-model:open="deadlineOpen"
        :service-id="props.service.id"
        :kinds="props.deadlineKinds"
        :users="props.users"
        :initial-kind="deadlineKind"
    />

    <ServiceStatusDialog
        v-model:open="statusOpen"
        :service-id="props.service.id"
        :service-name="props.service.name"
        :transition="transition"
        :end-reasons="props.endReasons"
        :sole-contracts="soleContracts"
        :shared-contracts="sharedContracts"
        :can-see-money="props.canSeeMoney"
        :deadline-prompts="props.deadlinePrompts"
        :credentials-count="props.vault.canUse ? props.vault.count : 0"
        :initial-reason="
            transition?.value === 'suspend' ? (props.suspendReason ?? '') : ''
        "
    />

    <ServiceFormDialog
        v-if="props.form"
        v-model:open="editOpen"
        mode="edit"
        :client-id="props.service.clientId"
        :service="props.service"
        :options="props.form"
        :billed="soleContracts.length + sharedContracts.length > 0"
        :can-change-billing="props.canChangeBilling"
    />

    <ServiceFormDialog
        v-if="props.form"
        v-model:open="replaceOpen"
        mode="replace"
        :client-id="props.service.clientId"
        :service="props.service"
        :options="props.form"
        :billed="soleContracts.length + sharedContracts.length > 0"
        :can-change-billing="props.canChangeBilling"
    />

    <ConfirmDialog
        v-model:open="assigneeOpen"
        :title="
            assigneeName
                ? `Give ${props.service.name} to ${assigneeName}?`
                : `Nobody looks after ${props.service.name}?`
        "
        description="The person who looks after a service is told about its deadlines and monitors."
        :confirm-label="assigneeName ? 'Give it' : 'Leave it unassigned'"
        :processing="assigning"
        @confirm="assign"
    />

    <NoteDialog
        v-model:open="noteOpen"
        :client-id="props.service.clientId"
        :kinds="props.noteKinds"
        :initial-kind="noteKind"
        :action="`/services/${props.service.id}/notes`"
    />
</template>
