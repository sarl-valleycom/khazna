<script setup lang="ts">
import { computed, nextTick, ref, watchEffect } from 'vue';
import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    usePage,
} from '@inertiajs/vue3';
import {
    AlertTriangle,
    ArrowLeft,
    Check,
    Download,
    FileText,
    History,
    Mail,
    MessageCircle,
    Pencil,
    Phone,
    Plus,
    StickyNote,
    Trash2,
    Users,
} from '@lucide/vue';
import ClientFormDialog from '@/components/clients/ClientFormDialog.vue';
import ClientTimeline from '@/components/clients/ClientTimeline.vue';
import CredentialsPanel from '@/components/credentials/CredentialsPanel.vue';
import ClientServices from '@/components/services/ClientServices.vue';
import type { ServiceFormOptions } from '@/components/services/types';
import ContactDialog from '@/components/clients/ContactDialog.vue';
import InteractionDialog from '@/components/clients/InteractionDialog.vue';
import LifecycleBadge from '@/components/clients/LifecycleBadge.vue';
import NoteDialog from '@/components/clients/NoteDialog.vue';
import PastEventDialog from '@/components/clients/PastEventDialog.vue';
import PastPaymentsDialog from '@/components/clients/PastPaymentsDialog.vue';
import TagChips from '@/components/clients/TagChips.vue';
import DueRow from '@/components/dues/DueRow.vue';
import ManualDueDialog from '@/components/dues/ManualDueDialog.vue';
import PaymentHistoryItem from '@/components/dues/PaymentHistoryItem.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import FileInput from '@/components/kit/FileInput.vue';
import MoneyText from '@/components/kit/MoneyText.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import PeriodPdfDialog from '@/components/kit/PeriodPdfDialog.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import { toastOnFailure } from '@/lib/visits';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Clients', href: '/clients' }] },
});

type Option = { value: string; label: string };

type Billing = {
    contracts: App.Data.ContractData[];
    openDues: App.Data.DueRowData[];
    payments: App.Data.PaymentRowData[];
    totalCollectedCents: number;
    totalCollectedFormatted: string;
    beforeKhaznaFormatted: string | null;
    openBalanceCents: number;
    openBalanceFormatted: string;
    nextDueOn: string | null;
    canCreateDue: boolean;
    canImportHistory: boolean;
    dueKinds: Option[];
    dueDirections: Option[];
};

type Props = {
    client: App.Data.ClientShowData;
    contacts: App.Data.ContactData[];
    notes: App.Data.NoteData[];
    followUps: App.Data.InteractionData[];
    attachments: App.Data.AttachmentData[];
    pinnedEvents: App.Data.ClientEventData[];
    keyMoments: App.Data.ClientEventData[];
    facts: {
        contactsCount: number;
        lastInteractionAt: string | null;
        liveServicesCount: number | null;
    };
    services: App.Data.ServiceRowData[] | null;
    serviceForm: ServiceFormOptions | null;
    billing: Billing | null;
    users: Array<{ id: number; name: string }>;
    eventCategories: Option[];
    channels: Option[];
    outcomes: Option[];
    noteKinds: Option[];
    attachmentKinds: Option[];
    kinds: Option[];
    sources: Option[];
    languages: Option[];
    allTags: App.Data.TagData[];
    wilayas: string[];
    clientOptions: App.Data.ClientOptionData[];
    canEditLegal: boolean;
    vault: App.Data.VaultPanelData;
};

const props = defineProps<Props>();
const page = usePage();
const symbol = computed(() => page.props.settings.currencySymbol);

watchEffect(() =>
    setLayoutProps({
        breadcrumbs: [
            { title: 'Clients', href: '/clients' },
            { title: props.client.name, href: `/clients/${props.client.id}` },
        ],
    }),
);

type Tab =
    | 'overview'
    | 'timeline'
    | 'services'
    | 'billing'
    | 'contacts'
    | 'files'
    | 'credentials';

const tabs = computed<Array<{ value: Tab; label: string }>>(() => [
    { value: 'overview', label: 'Overview' },
    { value: 'timeline', label: 'Timeline' },
    ...(props.services
        ? [
              {
                  value: 'services' as Tab,
                  label: `Services (${props.facts.liveServicesCount ?? 0})`,
              },
          ]
        : []),
    ...(props.billing ? [{ value: 'billing' as Tab, label: 'Billing' }] : []),
    { value: 'contacts', label: `Contacts (${props.facts.contactsCount})` },
    { value: 'files', label: `Files (${props.attachments.length})` },
    { value: 'credentials', label: `Credentials (${props.vault.count})` },
]);

function initialTab(): Tab {
    const requested = new URLSearchParams(page.url.split('?')[1] ?? '').get(
        'tab',
    );

    return tabs.value.some((tab) => tab.value === requested)
        ? (requested as Tab)
        : 'overview';
}

const tab = ref<Tab>(initialTab());

// The tab lives in the address, so a reload or a shared link opens the same one.
function show(value: Tab) {
    tab.value = value;
    const url = new URL(window.location.href);
    url.searchParams.set('tab', value);
    window.history.replaceState(window.history.state, '', url);
}

// Arrow keys, Home and End move between the tabs, as in any tab list: only the
// selected tab is in the Tab order.
function onTabKey(event: KeyboardEvent) {
    const values = tabs.value.map((item) => item.value);
    const current = values.indexOf(tab.value);
    const moves: Record<string, number | undefined> = {
        ArrowRight: (current + 1) % values.length,
        ArrowLeft: (current - 1 + values.length) % values.length,
        Home: 0,
        End: values.length - 1,
    };
    const next = moves[event.key];

    if (next === undefined) {
        return;
    }

    event.preventDefault();
    show(values[next]);
    nextTick(() =>
        document.getElementById(`client-tab-${values[next]}`)?.focus(),
    );
}

const warnings = computed(() =>
    props.notes.filter((note) => note.kind === 'warning'),
);
const pinnedNotes = computed(() =>
    props.notes.filter((note) => note.kind !== 'warning'),
);
const currentContacts = computed(() =>
    props.contacts.filter((contact) => contact.leftOn === null),
);
const formerContacts = computed(() =>
    props.contacts.filter((contact) => contact.leftOn !== null),
);

const editOpen = ref(false);
const noteOpen = ref(false);
const noteKind = ref('note');
const interactionOpen = ref(false);
const interactionChannel = ref('call');
const pastEventOpen = ref(false);
const contactOpen = ref(false);
const editingContact = ref<App.Data.ContactData | null>(null);
const manualDueOpen = ref(false);
const pastPaymentsOpen = ref(false);
const pastPaymentsContract = ref<App.Data.ContractData | null>(null);

function logInteraction(channel: string) {
    interactionChannel.value = channel;
    interactionOpen.value = true;
}

function addNote(kind = 'note') {
    noteKind.value = kind;
    noteOpen.value = true;
}

function editContact(contact: App.Data.ContactData | null) {
    editingContact.value = contact;
    contactOpen.value = true;
}

function openPastPayments(contract: App.Data.ContractData) {
    pastPaymentsContract.value = contract;
    pastPaymentsOpen.value = true;
}

// The one-click actions of this page (done, left, remove) each ask first, then
// post. A refusal shows as a toast, and the button waits for the answer.
type Confirmation = {
    title: string;
    description: string;
    confirmLabel: string;
    destructive: boolean;
    method: 'post' | 'delete';
    url: string;
};

const confirmation = ref<Confirmation | null>(null);
const confirmOpen = ref(false);
const confirming = ref(false);

function ask(next: Confirmation) {
    confirmation.value = next;
    confirmOpen.value = true;
}

function confirmAction() {
    const action = confirmation.value;

    if (!action || confirming.value) {
        return;
    }

    // Set before the visit starts, so a double click cannot send it twice.
    confirming.value = true;

    router.visit(action.url, {
        method: action.method,
        preserveScroll: true,
        ...toastOnFailure(),
        onFinish: () => {
            confirming.value = false;
            confirmOpen.value = false;
        },
    });
}

function markLeft(contact: App.Data.ContactData) {
    ask({
        title: 'Left the company',
        description: `Mark ${contact.name} as no longer at ${props.client.name}? They stay in the history; reminders and pickers stop using them.`,
        confirmLabel: 'Mark as left',
        destructive: false,
        method: 'post',
        url: `/clients/${props.client.id}/contacts/${contact.id}/left`,
    });
}

function completeFollowUp(followUp: App.Data.InteractionData) {
    ask({
        title: 'Mark this follow-up as done?',
        description: `“${followUp.summary}” leaves the follow-up lists. This cannot be undone.`,
        confirmLabel: 'Mark as done',
        destructive: false,
        method: 'post',
        url: `/interactions/${followUp.id}/complete`,
    });
}

function removeNote(note: App.Data.NoteData) {
    ask({
        title: 'Remove this warning?',
        description:
            'It no longer shows on this client for anyone. This cannot be undone.',
        confirmLabel: 'Remove',
        destructive: true,
        method: 'delete',
        url: `/notes/${note.id}`,
    });
}

const upload = useForm({ file: null as File | null, kind: 'document' });

function uploadFile() {
    upload.post(`/clients/${props.client.id}/attachments`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => upload.reset(),
    });
}

function removeFile(file: App.Data.AttachmentData) {
    ask({
        title: 'Remove this file?',
        description: `Remove ${file.name} from this client? It is no longer listed or downloadable here.`,
        confirmLabel: 'Remove',
        destructive: true,
        method: 'delete',
        url: `/attachments/${file.id}`,
    });
}

function size(bytes: number): string {
    return bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

const recurring = (contract: App.Data.ContractData) =>
    contract.cycle !== 'once';
</script>

<template>
    <Head :title="props.client.name" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader :title="props.client.name">
            <template #actions>
                <Button
                    v-if="props.client.abilities.update"
                    variant="outline"
                    @click="editOpen = true"
                >
                    <Pencil class="mr-1 size-4" /> Edit
                </Button>
                <PeriodPdfDialog
                    v-if="props.billing"
                    :href="`/clients/${props.client.id}/statement`"
                    title="Client statement"
                    description="Dues falling due and payments received in the period you choose."
                    button-label="Statement PDF"
                />
                <Button variant="outline" as-child>
                    <Link href="/clients"
                        ><ArrowLeft class="mr-1 size-4" /> All clients</Link
                    >
                </Button>
            </template>
        </PageHeader>

        <div
            class="-mt-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
        >
            <span class="font-mono text-xs">{{ props.client.code }}</span>
            <LifecycleBadge
                :lifecycle="props.client.lifecycle"
                :label="props.client.lifecycleLabel"
            />
            <span>{{ props.client.kindLabel }}</span>
            <span v-if="props.client.legalName"
                >· {{ props.client.legalName }}</span
            >
            <span v-if="props.client.parent">
                · part of
                <Link
                    :href="`/clients/${props.client.parent.id}`"
                    class="hover:underline"
                    >{{ props.client.parent.name }}</Link
                >
            </span>
            <TagChips :tags="props.client.tags" />
        </div>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Client since</p>
                <p class="font-medium">
                    {{ props.client.clientSinceLabel ?? 'Not recorded' }}
                </p>
            </div>
            <template v-if="props.billing">
                <div class="rounded-lg border p-3">
                    <p class="text-xs text-muted-foreground">Owes now</p>
                    <p
                        class="font-medium"
                        :class="
                            props.billing.openBalanceCents > 0
                                ? 'text-amber-700 dark:text-amber-400'
                                : ''
                        "
                    >
                        {{ props.billing.openBalanceFormatted }}
                    </p>
                </div>
                <div class="rounded-lg border p-3">
                    <p class="text-xs text-muted-foreground">Paid in total</p>
                    <p class="font-medium">
                        {{ props.billing.totalCollectedFormatted }}
                    </p>
                    <p
                        v-if="props.billing.beforeKhaznaFormatted"
                        class="text-xs text-muted-foreground"
                    >
                        incl. {{ props.billing.beforeKhaznaFormatted }} before
                        Khazna
                    </p>
                </div>
                <div class="rounded-lg border p-3">
                    <p class="text-xs text-muted-foreground">Next due</p>
                    <p class="font-medium">
                        {{
                            props.billing.nextDueOn
                                ? formatDate(props.billing.nextDueOn)
                                : 'None'
                        }}
                    </p>
                </div>
            </template>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">Last contact</p>
                <p class="font-medium">
                    {{
                        props.facts.lastInteractionAt
                            ? formatDate(props.facts.lastInteractionAt)
                            : 'Never logged'
                    }}
                </p>
            </div>
            <div class="rounded-lg border p-3">
                <p class="text-xs text-muted-foreground">People</p>
                <p class="font-medium">{{ props.facts.contactsCount }}</p>
            </div>
        </div>

        <div
            v-for="warning in warnings"
            :key="warning.id"
            role="alert"
            class="flex items-start justify-between gap-3 rounded-lg border border-amber-400/60 bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200"
        >
            <p class="flex items-start gap-2 whitespace-pre-line">
                <AlertTriangle class="mt-0.5 size-4 shrink-0" />
                {{ warning.body }}
            </p>
            <Button
                v-if="warning.abilities.delete"
                variant="ghost"
                size="icon-sm"
                aria-label="Remove this warning"
                @click="removeNote(warning)"
            >
                <Trash2 class="size-3.5" />
            </Button>
        </div>

        <div
            role="tablist"
            class="flex gap-1 overflow-x-auto border-b"
            aria-label="Client sections"
            @keydown="onTabKey"
        >
            <button
                v-for="item in tabs"
                :id="`client-tab-${item.value}`"
                :key="item.value"
                type="button"
                role="tab"
                class="-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap transition-colors"
                :class="
                    tab === item.value
                        ? 'border-primary font-medium text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                :aria-selected="tab === item.value"
                :aria-controls="`client-panel-${item.value}`"
                :tabindex="tab === item.value ? 0 : -1"
                @click="show(item.value)"
            >
                {{ item.label }}
            </button>
        </div>

        <!-- One panel, for the selected tab; the same gap as the page keeps the look. -->
        <div
            :id="`client-panel-${tab}`"
            role="tabpanel"
            :aria-labelledby="`client-tab-${tab}`"
            class="flex flex-col gap-4"
        >
            <div
                v-if="
                    props.client.abilities.annotate &&
                    (tab === 'overview' || tab === 'timeline')
                "
                class="flex flex-wrap gap-2"
            >
                <Button
                    size="sm"
                    variant="outline"
                    @click="logInteraction('call')"
                    ><Phone class="mr-1 size-4" /> Called</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    @click="logInteraction('whatsapp')"
                    ><MessageCircle class="mr-1 size-4" /> WhatsApp</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    @click="logInteraction('meeting')"
                    ><Users class="mr-1 size-4" /> Meeting</Button
                >
                <Button size="sm" variant="outline" @click="addNote('note')"
                    ><StickyNote class="mr-1 size-4" /> Note</Button
                >
                <Button size="sm" variant="outline" @click="addNote('decision')"
                    ><Check class="mr-1 size-4" /> Decision</Button
                >
                <Button size="sm" variant="outline" @click="addNote('warning')"
                    ><AlertTriangle class="mr-1 size-4" /> Warning</Button
                >
                <Button
                    size="sm"
                    variant="outline"
                    @click="pastEventOpen = true"
                    ><History class="mr-1 size-4" /> Past event</Button
                >
            </div>

            <!-- Overview -->
            <div v-if="tab === 'overview'" class="grid gap-4 lg:grid-cols-3">
                <div class="space-y-4 lg:col-span-2">
                    <Card v-if="props.followUps.length > 0">
                        <CardHeader
                            ><CardTitle>Open follow-ups</CardTitle></CardHeader
                        >
                        <CardContent class="p-0">
                            <div class="divide-y">
                                <div
                                    v-for="followUp in props.followUps"
                                    :key="followUp.id"
                                    class="flex items-center justify-between gap-3 p-3"
                                >
                                    <div class="min-w-0 text-sm">
                                        <p
                                            :class="
                                                followUp.followUpOverdue
                                                    ? 'font-medium text-destructive'
                                                    : 'font-medium'
                                            "
                                        >
                                            {{
                                                followUp.followUpOn
                                                    ? formatDate(
                                                          followUp.followUpOn,
                                                      )
                                                    : ''
                                            }}
                                            <span
                                                class="font-normal text-muted-foreground"
                                                >·
                                                {{
                                                    followUp.followUpUserName
                                                }}</span
                                            >
                                        </p>
                                        <p
                                            class="truncate text-muted-foreground"
                                        >
                                            {{ followUp.channelLabel }}:
                                            {{ followUp.summary }}
                                        </p>
                                    </div>
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="completeFollowUp(followUp)"
                                        >Done</Button
                                    >
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader
                            class="flex flex-row items-center justify-between"
                        >
                            <CardTitle>Key moments</CardTitle>
                            <Button
                                variant="ghost"
                                size="sm"
                                @click="show('timeline')"
                                >Full timeline</Button
                            >
                        </CardHeader>
                        <CardContent v-if="props.keyMoments.length > 0">
                            <ol class="space-y-2 border-l pl-4">
                                <li
                                    v-for="event in props.keyMoments"
                                    :key="event.id"
                                    class="text-sm"
                                >
                                    <p>{{ event.summary }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ event.dateLabel }}
                                    </p>
                                </li>
                            </ol>
                        </CardContent>
                        <CardContent v-else class="p-0">
                            <EmptyState
                                title="No key moments yet"
                                description="Becoming a client, decisions and past events you add will appear here."
                            />
                        </CardContent>
                    </Card>

                    <Card v-if="pinnedNotes.length > 0">
                        <CardHeader
                            ><CardTitle>Pinned notes</CardTitle></CardHeader
                        >
                        <CardContent class="space-y-3">
                            <div
                                v-for="note in pinnedNotes"
                                :key="note.id"
                                class="rounded-md bg-muted/40 p-3 text-sm"
                            >
                                <p class="whitespace-pre-line">
                                    {{ note.body }}
                                </p>
                                <p class="mt-1 text-xs text-muted-foreground">
                                    {{ note.kindLabel }} ·
                                    {{ note.authorName }} ·
                                    {{ formatDate(note.createdAt) }}
                                    <template v-if="note.edited">
                                        · edited</template
                                    >
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div class="space-y-4">
                    <Card>
                        <CardHeader><CardTitle>Details</CardTitle></CardHeader>
                        <CardContent class="space-y-2 text-sm">
                            <p
                                v-if="props.client.phoneDisplay"
                                class="flex items-center gap-2"
                            >
                                <Phone class="size-4 text-muted-foreground" />
                                {{ props.client.phoneDisplay }}
                            </p>
                            <p
                                v-if="props.client.email"
                                class="flex items-center gap-2"
                            >
                                <Mail class="size-4 text-muted-foreground" />
                                {{ props.client.email }}
                            </p>
                            <p v-if="props.client.website">
                                {{ props.client.website }}
                            </p>
                            <p
                                v-if="
                                    props.client.address ||
                                    props.client.city ||
                                    props.client.wilaya
                                "
                                class="text-muted-foreground"
                            >
                                {{
                                    [
                                        props.client.address,
                                        props.client.city,
                                        props.client.wilaya,
                                    ]
                                        .filter(Boolean)
                                        .join(', ')
                                }}
                            </p>
                            <p v-if="props.client.industry">
                                <span class="text-muted-foreground"
                                    >Industry:</span
                                >
                                {{ props.client.industry }}
                            </p>
                            <p v-if="props.client.sourceLabel">
                                <span class="text-muted-foreground"
                                    >Came through:</span
                                >
                                {{ props.client.sourceLabel }}
                                <template v-if="props.client.referredBy">
                                    (<Link
                                        :href="`/clients/${props.client.referredBy.id}`"
                                        class="hover:underline"
                                        >{{
                                            props.client.referredBy.name
                                        }}</Link
                                    >)
                                </template>
                            </p>
                            <template v-if="props.client.legal">
                                <p
                                    v-for="(value, key) in props.client.legal"
                                    :key="key"
                                    class="font-mono text-xs"
                                >
                                    <template v-if="value"
                                        >{{ String(key).toUpperCase() }}
                                        {{ value }}</template
                                    >
                                </p>
                            </template>
                            <p
                                v-if="
                                    !props.client.phoneDisplay &&
                                    !props.client.email &&
                                    currentContacts.length === 0
                                "
                                class="text-amber-700 dark:text-amber-400"
                            >
                                No way to reach this client is recorded yet.
                            </p>
                        </CardContent>
                    </Card>
                    <Card v-if="props.client.notes">
                        <CardHeader><CardTitle>About</CardTitle></CardHeader>
                        <CardContent class="text-sm whitespace-pre-line">{{
                            props.client.notes
                        }}</CardContent>
                    </Card>
                </div>
            </div>

            <!-- Timeline -->
            <ClientTimeline
                v-if="tab === 'timeline'"
                :client-id="props.client.id"
                :categories="props.eventCategories"
                :pinned="props.pinnedEvents"
            />

            <!-- Billing -->
            <ClientServices
                v-if="tab === 'services' && props.services"
                :client-id="props.client.id"
                :services="props.services"
                :form="props.serviceForm"
            />

            <div v-if="tab === 'billing' && props.billing" class="space-y-4">
                <Card>
                    <CardHeader><CardTitle>Contracts</CardTitle></CardHeader>
                    <CardContent
                        v-if="props.billing.contracts.length > 0"
                        class="p-0"
                    >
                        <div class="divide-y">
                            <div
                                v-for="contract in props.billing.contracts"
                                :key="contract.id"
                                class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <Link
                                    :href="`/contracts/${contract.id}`"
                                    class="hover:underline"
                                >
                                    <p class="font-medium">
                                        {{ contract.typeLabel }} ·
                                        {{ contract.cycleLabel }} ·
                                        {{ formatDate(contract.startsOn) }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ contract.statusLabel
                                        }}<template v-if="contract.endsOn">
                                            · ends
                                            {{
                                                formatDate(contract.endsOn)
                                            }}</template
                                        >
                                    </p>
                                </Link>
                                <div class="flex items-center gap-3">
                                    <MoneyText
                                        :cents="contract.amountCents"
                                        :symbol="symbol"
                                        :direction="contract.direction"
                                    />
                                    <Button
                                        v-if="
                                            props.billing.canImportHistory &&
                                            recurring(contract)
                                        "
                                        size="sm"
                                        variant="outline"
                                        @click="openPastPayments(contract)"
                                    >
                                        Payments before Khazna
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </CardContent>
                    <CardContent v-else class="p-0">
                        <EmptyState
                            title="No contracts yet"
                            description="Contracts for this client will appear here."
                        />
                    </CardContent>
                </Card>

                <div class="grid gap-4 lg:grid-cols-2">
                    <Card>
                        <CardHeader
                            class="flex flex-row items-center justify-between"
                        >
                            <CardTitle>Open dues</CardTitle>
                            <Button
                                v-if="props.billing.canCreateDue"
                                variant="outline"
                                size="sm"
                                @click="manualDueOpen = true"
                            >
                                <Plus class="mr-1 size-4" /> Add due
                            </Button>
                        </CardHeader>
                        <CardContent
                            v-if="props.billing.openDues.length > 0"
                            class="p-0"
                        >
                            <div class="divide-y">
                                <DueRow
                                    v-for="due in props.billing.openDues"
                                    :key="due.id"
                                    :due="due"
                                    :symbol="symbol"
                                />
                            </div>
                        </CardContent>
                        <CardContent v-else class="p-0">
                            <EmptyState
                                title="No open dues"
                                description="Unpaid and partly paid dues will appear here."
                            />
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader>
                            <CardTitle>Payment history</CardTitle>
                            <p
                                v-if="page.props.auth.user?.officeId"
                                class="text-xs text-muted-foreground"
                            >
                                Only payments into your office's accounts are
                                listed.
                            </p>
                        </CardHeader>
                        <CardContent
                            v-if="props.billing.payments.length > 0"
                            class="p-0"
                        >
                            <div class="divide-y">
                                <PaymentHistoryItem
                                    v-for="payment in props.billing.payments"
                                    :key="payment.id"
                                    :payment="payment"
                                    :symbol="symbol"
                                />
                            </div>
                        </CardContent>
                        <CardContent v-else class="p-0">
                            <EmptyState
                                title="No payments yet"
                                description="Recorded payments will appear here."
                            />
                        </CardContent>
                    </Card>
                </div>
            </div>

            <!-- Contacts -->
            <div v-if="tab === 'contacts'" class="space-y-4">
                <div
                    v-if="props.client.abilities.update"
                    class="flex justify-end"
                >
                    <Button @click="editContact(null)"
                        ><Plus class="mr-1 size-4" /> New contact</Button
                    >
                </div>
                <Card>
                    <CardContent v-if="currentContacts.length > 0" class="p-0">
                        <div class="divide-y">
                            <div
                                v-for="contact in currentContacts"
                                :key="contact.id"
                                class="flex flex-col gap-2 p-4 sm:flex-row sm:items-start sm:justify-between"
                            >
                                <div class="min-w-0 text-sm">
                                    <p class="font-medium">
                                        {{ contact.name }}
                                        <span
                                            v-if="contact.jobTitle"
                                            class="font-normal text-muted-foreground"
                                            >· {{ contact.jobTitle }}</span
                                        >
                                    </p>
                                    <p class="mt-1 flex flex-wrap gap-1">
                                        <span
                                            v-if="contact.isPrimary"
                                            class="rounded bg-primary/10 px-1.5 text-xs text-primary"
                                            >Main</span
                                        >
                                        <span
                                            v-if="contact.isBilling"
                                            class="rounded bg-muted px-1.5 text-xs"
                                            >Billing</span
                                        >
                                        <span
                                            v-if="contact.isTechnical"
                                            class="rounded bg-muted px-1.5 text-xs"
                                            >Technical</span
                                        >
                                        <span
                                            v-if="contact.isDecisionMaker"
                                            class="rounded bg-muted px-1.5 text-xs"
                                            >Decides</span
                                        >
                                    </p>
                                    <p v-if="contact.phoneDisplay" class="mt-1">
                                        {{ contact.phoneDisplay }}
                                        <a
                                            v-if="contact.whatsappUrl"
                                            :href="contact.whatsappUrl"
                                            target="_blank"
                                            rel="noopener"
                                            class="ml-1 text-xs text-emerald-700 hover:underline dark:text-emerald-400"
                                            >WhatsApp</a
                                        >
                                    </p>
                                    <p
                                        v-if="contact.email"
                                        class="text-muted-foreground"
                                    >
                                        {{ contact.email }}
                                    </p>
                                    <p
                                        v-if="contact.notes"
                                        class="mt-1 whitespace-pre-line text-muted-foreground"
                                    >
                                        {{ contact.notes }}
                                    </p>
                                </div>
                                <div
                                    v-if="props.client.abilities.update"
                                    class="flex gap-1"
                                >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="editContact(contact)"
                                        >Edit</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        @click="markLeft(contact)"
                                        >Left</Button
                                    >
                                </div>
                            </div>
                        </div>
                    </CardContent>
                    <CardContent v-else class="p-0">
                        <EmptyState
                            title="No contacts yet"
                            description="Add the people you deal with: the manager, the accountant, the technical person."
                        />
                    </CardContent>
                </Card>
                <Card v-if="formerContacts.length > 0">
                    <CardHeader
                        ><CardTitle class="text-sm text-muted-foreground"
                            >No longer there</CardTitle
                        ></CardHeader
                    >
                    <CardContent
                        class="space-y-1 text-sm text-muted-foreground"
                    >
                        <p v-for="contact in formerContacts" :key="contact.id">
                            {{ contact.name
                            }}<template v-if="contact.jobTitle">
                                · {{ contact.jobTitle }}</template
                            >
                            · left
                            {{
                                contact.leftOn ? formatDate(contact.leftOn) : ''
                            }}
                        </p>
                    </CardContent>
                </Card>
            </div>

            <!-- Files -->
            <div v-if="tab === 'files'" class="space-y-4">
                <Card v-if="props.client.abilities.update">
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
                    <CardContent
                        v-if="props.attachments.length > 0"
                        class="p-0"
                    >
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
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ file.kindLabel }} ·
                                            {{ size(file.sizeBytes) }} ·
                                            {{ file.uploadedBy }} ·
                                            {{
                                                formatDateTime(file.uploadedAt)
                                            }}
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
                            description="Signed contracts, specifications, designs: keep them with the client."
                        />
                    </CardContent>
                </Card>
            </div>

            <!-- Credentials (08) -->
            <CredentialsPanel
                v-if="tab === 'credentials'"
                :vault="props.vault"
                :client-id="props.client.id"
            />
        </div>
    </div>

    <ClientFormDialog
        v-model:open="editOpen"
        :client="props.client"
        :kinds="props.kinds"
        :sources="props.sources"
        :languages="props.languages"
        :all-tags="props.allTags"
        :wilayas="props.wilayas"
        :client-options="props.clientOptions"
        :can-edit-legal="props.canEditLegal"
    />
    <NoteDialog
        v-model:open="noteOpen"
        :client-id="props.client.id"
        :kinds="props.noteKinds"
        :initial-kind="noteKind"
    />
    <InteractionDialog
        v-model:open="interactionOpen"
        :client-id="props.client.id"
        :contacts="props.contacts"
        :channels="props.channels"
        :outcomes="props.outcomes"
        :users="props.users"
        :initial-channel="interactionChannel"
    />
    <PastEventDialog
        v-model:open="pastEventOpen"
        :client-id="props.client.id"
    />
    <ContactDialog
        v-model:open="contactOpen"
        :client-id="props.client.id"
        :contact="editingContact"
        :languages="props.languages"
    />
    <ManualDueDialog
        v-if="props.billing"
        v-model:open="manualDueOpen"
        :client-id="props.client.id"
        :symbol="symbol"
        :kinds="props.billing.dueKinds"
        :directions="props.billing.dueDirections"
    />
    <PastPaymentsDialog
        v-if="pastPaymentsContract"
        v-model:open="pastPaymentsOpen"
        :contract="pastPaymentsContract"
    />
    <ConfirmDialog
        v-model:open="confirmOpen"
        :title="confirmation?.title ?? ''"
        :description="confirmation?.description"
        :confirm-label="confirmation?.confirmLabel"
        :destructive="confirmation?.destructive"
        :processing="confirming"
        @confirm="confirmAction"
    />
</template>
