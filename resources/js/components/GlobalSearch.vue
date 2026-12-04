<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { getJson, HttpError } from '@/lib/http';

type Result = {
    clients: Array<{
        id: number;
        name: string;
        code: string | null;
        lifecycle: string;
        url: string;
    }>;
    services: Array<{
        id: number;
        name: string;
        reference: string | null;
        target: string | null;
        clientName: string;
        status: string;
        url: string;
    }>;
    contacts: Array<{
        id: number;
        name: string;
        clientName: string;
        phone: string | null;
        left: boolean;
        url: string;
    }>;
};

const empty = (): Result => ({ clients: [], services: [], contacts: [] });

const open = ref(false);
const query = ref('');
const results = ref<Result>(empty());
const active = ref(0);
const problem = ref<string | null>(null);
const loading = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

const nothing = computed(
    () =>
        results.value.clients.length === 0 &&
        results.value.services.length === 0 &&
        results.value.contacts.length === 0,
);

function items(): string[] {
    return [
        ...results.value.clients.map((item) => item.url),
        ...results.value.services.map((item) => item.url),
        ...results.value.contacts.map((item) => item.url),
    ];
}

// Only the answer to the latest query may be shown: an older, slower one must not
// replace newer results.
let latestRequest = 0;

watch(query, (value) => {
    clearTimeout(timer);
    active.value = 0;
    const request = ++latestRequest;

    if (value.trim().length < 2) {
        results.value = empty();
        problem.value = null;
        loading.value = false;
        return;
    }

    problem.value = null;
    loading.value = true;

    timer = setTimeout(async () => {
        try {
            const found = await getJson<Partial<Result>>(
                `/search?q=${encodeURIComponent(value.trim())}`,
            );

            if (request !== latestRequest) {
                return;
            }

            results.value = { ...empty(), ...found };
        } catch (exception) {
            if (request !== latestRequest) {
                return;
            }

            results.value = empty();
            // Say why, instead of a misleading "Nothing found".
            problem.value =
                exception instanceof HttpError && exception.status === 401
                    ? 'Your session has ended. Reload the page to sign in again.'
                    : 'Search is not available right now. Try again.';
        } finally {
            if (request === latestRequest) {
                loading.value = false;
            }
        }
    }, 200);
});

function go(url: string) {
    open.value = false;
    query.value = '';
    router.visit(url);
}

function onKeydown(event: KeyboardEvent) {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
    }
}

function onInputKey(event: KeyboardEvent) {
    const list = items();

    if (event.key === 'ArrowDown') {
        event.preventDefault();
        active.value = Math.min(active.value + 1, list.length - 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        active.value = Math.max(active.value - 1, 0);
    } else if (event.key === 'Enter' && list[active.value]) {
        event.preventDefault();
        go(list[active.value]);
    }
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKeydown);
    clearTimeout(timer);
});
</script>

<template>
    <button
        type="button"
        class="flex h-8 items-center gap-2 rounded-md border px-2.5 text-sm text-muted-foreground hover:bg-muted"
        @click="open = true"
    >
        <Search class="size-4" />
        <span class="hidden sm:inline">Search</span>
        <kbd class="hidden rounded border px-1 text-[10px] sm:inline"
            >Ctrl K</kbd
        >
    </button>

    <Dialog v-model:open="open">
        <DialogContent class="gap-0 p-0 sm:max-w-lg">
            <DialogTitle class="sr-only">Search</DialogTitle>
            <DialogDescription class="sr-only"
                >Find a client, a service or a person by name, code, domain, NIF
                or phone.</DialogDescription
            >
            <div class="flex items-center gap-2 border-b px-3">
                <Search class="size-4 text-muted-foreground" />
                <input
                    v-model="query"
                    autofocus
                    class="h-11 w-full bg-transparent text-sm outline-none"
                    placeholder="Client, service, person, domain, code or phone"
                    aria-label="Search"
                    @keydown="onInputKey"
                />
            </div>
            <div class="max-h-[60vh] overflow-y-auto p-1">
                <p v-if="problem" class="p-3 text-sm text-destructive">
                    {{ problem }}
                </p>
                <!-- Until the answer comes, earlier results stay; with none, say it is looking. -->
                <p
                    v-else-if="loading && nothing"
                    role="status"
                    class="p-3 text-sm text-muted-foreground"
                >
                    Searching…
                </p>
                <p
                    v-else-if="query.trim().length >= 2 && nothing"
                    role="status"
                    class="p-3 text-sm text-muted-foreground"
                >
                    Nothing found.
                </p>
                <template v-if="results.clients.length > 0">
                    <p
                        class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                    >
                        Clients
                    </p>
                    <button
                        v-for="(client, index) in results.clients"
                        :key="`c${client.id}`"
                        type="button"
                        class="flex w-full items-center justify-between rounded px-2 py-1.5 text-left text-sm"
                        :class="
                            active === index ? 'bg-muted' : 'hover:bg-muted'
                        "
                        @click="go(client.url)"
                    >
                        <span
                            >{{ client.name }}
                            <span class="text-xs text-muted-foreground">{{
                                client.code
                            }}</span></span
                        >
                        <span class="text-xs text-muted-foreground">{{
                            client.lifecycle
                        }}</span>
                    </button>
                </template>
                <template v-if="results.services.length > 0">
                    <p
                        class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                    >
                        Services
                    </p>
                    <button
                        v-for="(service, index) in results.services"
                        :key="`s${service.id}`"
                        type="button"
                        class="flex w-full items-center justify-between gap-3 rounded px-2 py-1.5 text-left text-sm"
                        :class="
                            active === results.clients.length + index
                                ? 'bg-muted'
                                : 'hover:bg-muted'
                        "
                        @click="go(service.url)"
                    >
                        <span class="min-w-0 truncate"
                            >{{ service.name }}
                            <span
                                v-if="service.target"
                                class="font-mono text-xs text-muted-foreground"
                                >{{ service.target }}</span
                            ></span
                        >
                        <span class="shrink-0 text-xs text-muted-foreground"
                            >{{ service.clientName }} ·
                            {{ service.status }}</span
                        >
                    </button>
                </template>
                <template v-if="results.contacts.length > 0">
                    <p
                        class="px-2 pt-2 pb-1 text-xs font-medium text-muted-foreground"
                    >
                        People
                    </p>
                    <button
                        v-for="(contact, index) in results.contacts"
                        :key="`p${contact.id}`"
                        type="button"
                        class="flex w-full items-center justify-between rounded px-2 py-1.5 text-left text-sm"
                        :class="
                            active ===
                            results.clients.length +
                                results.services.length +
                                index
                                ? 'bg-muted'
                                : 'hover:bg-muted'
                        "
                        @click="go(contact.url)"
                    >
                        <span
                            :class="
                                contact.left
                                    ? 'text-muted-foreground line-through'
                                    : ''
                            "
                            >{{ contact.name }}</span
                        >
                        <span class="text-xs text-muted-foreground"
                            >{{ contact.clientName
                            }}<template v-if="contact.phone">
                                · {{ contact.phone }}</template
                            ></span
                        >
                    </button>
                </template>
            </div>
        </DialogContent>
    </Dialog>
</template>
