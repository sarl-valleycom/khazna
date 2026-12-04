<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import {
    CircleDollarSign,
    FileText,
    History,
    MessageSquare,
    Pin,
    PinOff,
    Server,
    ShieldAlert,
    Sparkles,
    Trash2,
    Users,
    Wrench,
} from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import EmptyState from '@/components/kit/EmptyState.vue';
import FormDialog from '@/components/kit/FormDialog.vue';
import { getJson } from '@/lib/http';
import { toastOnFailure } from '@/lib/visits';

type Props = {
    clientId: number;
    categories: Array<{ value: string; label: string }>;
    pinned: App.Data.ClientEventData[];
    /** Only the events about this service (the service page's Timeline tab). */
    serviceId?: number | null;
};

const props = withDefaults(defineProps<Props>(), { serviceId: null });

const events = ref<App.Data.ClientEventData[]>([]);
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const error = ref<string | null>(null);
const selected = ref<string[]>([]);
const keyOnly = ref(false);
const search = ref('');

const icons: Record<string, unknown> = {
    relationship: Users,
    communication: MessageSquare,
    billing: CircleDollarSign,
    service: Server,
    technical: Wrench,
    support: Wrench,
    commercial: Sparkles,
    internal: FileText,
};

function url(cursor: string | null): string {
    const params = new URLSearchParams();

    for (const category of selected.value) {
        params.append('categories[]', category);
    }

    if (keyOnly.value) {
        params.set('key', '1');
    }

    if (search.value.trim() !== '') {
        params.set('q', search.value.trim());
    }

    if (props.serviceId) {
        params.set('service', String(props.serviceId));
    }

    if (cursor) {
        params.set('cursor', cursor);
    }

    return `/clients/${props.clientId}/timeline?${params.toString()}`;
}

// Only the latest request may write: an older, slower answer (other filters, or a page of
// the list before it was reset) must not replace or extend what the newer one shows.
let latestRequest = 0;

async function load(more = false) {
    const request = ++latestRequest;
    loading.value = true;
    error.value = null;

    try {
        const page = await getJson<{
            events: App.Data.ClientEventData[];
            nextCursor: string | null;
        }>(url(more ? nextCursor.value : null));

        if (request !== latestRequest) {
            return;
        }

        events.value = more ? [...events.value, ...page.events] : page.events;
        nextCursor.value = page.nextCursor;
    } catch (exception) {
        if (request !== latestRequest) {
            return;
        }

        error.value =
            exception instanceof Error
                ? exception.message
                : 'The timeline could not be loaded.';
    } finally {
        if (request === latestRequest) {
            loading.value = false;
        }
    }
}

let searchTimer: ReturnType<typeof setTimeout> | undefined;

watch([selected, keyOnly], () => load(), { deep: true });
watch(search, () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => load(), 300);
});

// Any change saved on the page (a note, a payment, a contact) is a new event: reload.
let stopListening: (() => void) | undefined;

onMounted(() => {
    load();
    stopListening = router.on('success', () => load());
});

onBeforeUnmount(() => {
    stopListening?.();
    clearTimeout(searchTimer);
});

function toggle(category: string) {
    selected.value = selected.value.includes(category)
        ? selected.value.filter((value) => value !== category)
        : [...selected.value, category];
}

type Group = {
    year: number;
    months: Array<{
        key: string;
        label: string;
        events: App.Data.ClientEventData[];
    }>;
};

const groups = computed<Group[]>(() => {
    const result: Group[] = [];

    for (const event of events.value) {
        let year = result.find((group) => group.year === event.year);

        if (!year) {
            year = { year: event.year, months: [] };
            result.push(year);
        }

        // Known only to the year: no month heading, which would claim a precision it lacks.
        const yearOnly = event.precision === 'year';
        const key = yearOnly ? `${event.year}` : event.month;
        let month = year.months.find((entry) => entry.key === key);

        if (!month) {
            month = {
                key,
                label: yearOnly
                    ? 'During the year'
                    : new Date(`${event.month}-01T00:00:00`).toLocaleDateString(
                          'en-GB',
                          { month: 'long' },
                      ),
                events: [],
            };
            year.months.push(month);
        }

        month.events.push(event);
    }

    return result;
});

// The event being pinned or unpinned: its button waits for the answer.
const pinning = ref<number | null>(null);

function pin(event: App.Data.ClientEventData) {
    if (pinning.value !== null) {
        return;
    }

    pinning.value = event.id;

    router.post(
        `/timeline/${event.id}/pin`,
        { pinned: !event.pinned },
        {
            preserveScroll: true,
            ...toastOnFailure(),
            onFinish: () => (pinning.value = null),
        },
    );
}

const redacting = ref<App.Data.ClientEventData | null>(null);
const redactOpen = ref(false);
const redactForm = useForm({ reason: '' });

function openRedact(event: App.Data.ClientEventData) {
    redacting.value = event;
    redactForm.defaults({ reason: '' });
    redactForm.reset();
    redactForm.clearErrors();
    redactOpen.value = true;
}

function redact() {
    if (!redacting.value) {
        return;
    }

    redactForm.post(`/timeline/${redacting.value.id}/redact`, {
        preserveScroll: true,
        onSuccess: () => (redactOpen.value = false),
    });
}
</script>

<template>
    <div class="space-y-4">
        <div
            class="flex flex-col gap-2 lg:flex-row lg:items-center lg:justify-between"
        >
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="category in props.categories"
                    :key="category.value"
                    type="button"
                    class="rounded-full border px-2.5 py-1 text-xs transition-colors"
                    :class="
                        selected.includes(category.value)
                            ? 'border-primary bg-primary text-primary-foreground'
                            : 'hover:bg-muted'
                    "
                    :aria-pressed="selected.includes(category.value)"
                    @click="toggle(category.value)"
                >
                    {{ category.label }}
                </button>
                <button
                    type="button"
                    class="rounded-full border px-2.5 py-1 text-xs transition-colors"
                    :class="
                        keyOnly
                            ? 'border-amber-500 bg-amber-500 text-white'
                            : 'hover:bg-muted'
                    "
                    :aria-pressed="keyOnly"
                    @click="keyOnly = !keyOnly"
                >
                    Key moments only
                </button>
            </div>
            <div class="w-full lg:w-64">
                <Label for="timeline-search" class="sr-only"
                    >Search the timeline</Label
                >
                <Input
                    id="timeline-search"
                    v-model="search"
                    placeholder="Search the timeline"
                />
            </div>
        </div>

        <div
            v-if="props.pinned.length > 0"
            class="space-y-2 rounded-lg border border-amber-300/60 bg-amber-50/50 p-3 dark:bg-amber-500/5"
        >
            <p
                class="flex items-center gap-1 text-xs font-semibold text-amber-800 dark:text-amber-300"
            >
                <Pin class="size-3.5" /> Pinned
            </p>
            <p v-for="event in props.pinned" :key="event.id" class="text-sm">
                <span class="text-muted-foreground"
                    >{{ event.dateLabel }} ·</span
                >
                {{ event.summary }}
            </p>
        </div>

        <p
            v-if="error"
            class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive"
        >
            {{ error }}
        </p>

        <EmptyState
            v-if="!loading && events.length === 0 && !error"
            title="Nothing here yet"
            :description="
                props.serviceId
                    ? 'Everything that happens to this service, from its order to its end, appears here as it happens.'
                    : 'Everything that happens with this client, from contracts to calls, appears here as it happens.'
            "
        />

        <div v-for="group in groups" :key="group.year" class="space-y-3">
            <h3
                class="sticky top-0 z-10 bg-background/95 py-1 text-sm font-semibold backdrop-blur"
            >
                {{ group.year }}
            </h3>
            <div
                v-for="month in group.months"
                :key="month.key"
                class="space-y-1"
            >
                <p
                    class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
                >
                    {{ month.label }}
                </p>
                <ol class="relative space-y-1 border-l pl-5">
                    <li
                        v-for="event in month.events"
                        :key="event.id"
                        class="group relative rounded-md py-1.5 pr-2"
                        :class="event.importance >= 3 ? 'font-medium' : ''"
                    >
                        <span
                            class="absolute top-2 -left-[29px] flex size-[17px] items-center justify-center rounded-full border bg-background"
                            :class="
                                event.importance >= 3
                                    ? 'border-amber-500 text-amber-600'
                                    : 'text-muted-foreground'
                            "
                        >
                            <component
                                :is="
                                    event.type === 'history.milestone'
                                        ? History
                                        : event.type === 'warning.added'
                                          ? ShieldAlert
                                          : (icons[event.category] ?? FileText)
                                "
                                class="size-2.5"
                            />
                        </span>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p
                                    class="text-sm"
                                    :class="
                                        event.redacted
                                            ? 'text-muted-foreground italic'
                                            : ''
                                    "
                                >
                                    <a
                                        v-if="event.link"
                                        :href="event.link"
                                        class="hover:underline"
                                        >{{ event.summary }}</a
                                    >
                                    <template v-else>{{
                                        event.summary
                                    }}</template>
                                </p>
                                <p
                                    v-if="event.body"
                                    class="mt-0.5 text-sm font-normal whitespace-pre-line text-muted-foreground"
                                >
                                    {{ event.body }}
                                </p>
                                <p
                                    class="mt-0.5 text-xs font-normal text-muted-foreground"
                                >
                                    {{ event.dateLabel }}
                                    <template
                                        v-if="
                                            event.actorType === 'user' &&
                                            event.actorName
                                        "
                                    >
                                        · {{ event.actorName }}</template
                                    >
                                    <template
                                        v-else-if="event.actorType === 'system'"
                                    >
                                        · Khazna</template
                                    >
                                    <template
                                        v-else-if="event.actorType === 'import'"
                                    >
                                        · imported from earlier
                                        records</template
                                    >
                                    <template v-if="event.recordedLater">
                                        · recorded
                                        {{ event.recordedLater }}</template
                                    >
                                </p>
                            </div>
                            <div
                                v-if="
                                    event.abilities.pin ||
                                    event.abilities.redact
                                "
                                class="flex shrink-0 gap-0.5 opacity-0 transition-opacity group-focus-within:opacity-100 group-hover:opacity-100"
                            >
                                <Button
                                    v-if="event.abilities.pin"
                                    variant="ghost"
                                    size="icon-sm"
                                    :aria-label="
                                        event.pinned
                                            ? 'Unpin'
                                            : 'Pin to the top'
                                    "
                                    :disabled="pinning !== null"
                                    @click="pin(event)"
                                >
                                    <PinOff
                                        v-if="event.pinned"
                                        class="size-3.5"
                                    />
                                    <Pin v-else class="size-3.5" />
                                </Button>
                                <Button
                                    v-if="event.abilities.redact"
                                    variant="ghost"
                                    size="icon-sm"
                                    class="text-destructive"
                                    aria-label="Remove from the timeline"
                                    @click="openRedact(event)"
                                >
                                    <Trash2 class="size-3.5" />
                                </Button>
                            </div>
                        </div>
                    </li>
                </ol>
            </div>
        </div>

        <div class="flex justify-center">
            <Button
                v-if="nextCursor"
                variant="outline"
                :disabled="loading"
                @click="load(true)"
            >
                {{ loading ? 'Loading…' : 'Older events' }}
            </Button>
            <p v-else-if="loading" class="text-sm text-muted-foreground">
                Loading…
            </p>
        </div>
    </div>

    <FormDialog
        v-model:open="redactOpen"
        title="Remove from the timeline"
        description="The entry's text and details are erased. Its type, date and author stay, so the history still shows something happened. Use this for personal data entered by mistake."
        submit-label="Remove"
        :processing="redactForm.processing"
        :errors="redactForm.errors"
        @submit="redact"
    >
        <div class="space-y-2">
            <Label for="redact-reason">Why</Label>
            <textarea
                id="redact-reason"
                v-model="redactForm.reason"
                rows="2"
                class="flex min-h-16 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
            />
        </div>
    </FormDialog>
</template>
