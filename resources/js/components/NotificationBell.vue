<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { Bell } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { formatDateTime } from '@/lib/format';
import { getJson, postJson } from '@/lib/http';

type Item = {
    id: string;
    type: string;
    typeLabel: string;
    title: string;
    body: string | null;
    url: string | null;
    action: string | null;
    createdAt: string | null;
    read: boolean;
};

const page = usePage();
const unread = computed(() => page.props.counts?.notifications ?? 0);
const open = ref(false);
const loading = ref(false);
const failed = ref(false);
const items = ref<Item[]>([]);

async function load() {
    loading.value = true;
    failed.value = false;

    try {
        const answer = await getJson<{ unread: number; items: Item[] }>(
            '/notifications',
        );
        items.value = answer.items;
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

watch(open, (value) => {
    if (value) {
        load();
    }
});

function refreshCount() {
    router.reload({ only: ['counts'] });
}

async function follow(item: Item) {
    if (!item.read) {
        await postJson(`/notifications/${item.id}/read`).catch(() => null);
        item.read = true;
    }

    open.value = false;

    if (item.url) {
        router.visit(item.url);
    } else {
        refreshCount();
    }
}

async function readAll() {
    await postJson('/notifications/read-all').catch(() => null);
    items.value = items.value.map((item) => ({ ...item, read: true }));
    refreshCount();
}
</script>

<template>
    <Popover v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                variant="ghost"
                size="icon"
                class="relative"
                :aria-label="
                    unread > 0
                        ? `Notifications, ${unread} unread`
                        : 'Notifications'
                "
            >
                <Bell class="size-5" />
                <span
                    v-if="unread > 0"
                    class="absolute -top-0.5 -right-0.5 grid min-w-4 place-items-center rounded-full bg-destructive px-1 text-[10px] leading-4 font-semibold text-white"
                    >{{ unread > 99 ? '99+' : unread }}</span
                >
            </Button>
        </PopoverTrigger>
        <PopoverContent align="end" class="w-96 p-0">
            <div class="flex items-center justify-between border-b px-4 py-2">
                <p class="text-sm font-semibold">Notifications</p>
                <Button
                    v-if="items.some((item) => !item.read)"
                    variant="ghost"
                    size="sm"
                    class="h-7 px-2 text-xs"
                    @click="readAll"
                >
                    Mark all as read
                </Button>
            </div>
            <div class="max-h-96 overflow-y-auto">
                <p
                    v-if="loading && items.length === 0"
                    class="px-4 py-6 text-sm text-muted-foreground"
                >
                    Loading…
                </p>
                <p
                    v-else-if="failed"
                    class="px-4 py-6 text-sm text-destructive"
                >
                    The notifications could not be loaded.
                </p>
                <p
                    v-else-if="items.length === 0"
                    class="px-4 py-6 text-sm text-muted-foreground"
                >
                    Nothing new.
                </p>
                <button
                    v-for="item in items"
                    :key="item.id"
                    type="button"
                    class="flex w-full flex-col gap-0.5 border-b px-4 py-3 text-left text-sm last:border-b-0 hover:bg-muted"
                    :class="item.read ? 'opacity-70' : ''"
                    @click="follow(item)"
                >
                    <span class="flex items-center gap-2">
                        <span
                            v-if="!item.read"
                            class="size-2 shrink-0 rounded-full bg-primary"
                            aria-hidden="true"
                        />
                        <span class="font-medium">{{ item.title }}</span>
                    </span>
                    <span v-if="item.body" class="text-muted-foreground">{{
                        item.body
                    }}</span>
                    <span class="text-xs text-muted-foreground">
                        {{ item.typeLabel }}
                        <template v-if="item.createdAt">
                            · {{ formatDateTime(item.createdAt) }}</template
                        >
                        <template v-if="item.action">
                            ·
                            <span class="text-primary">{{ item.action }}</span>
                        </template>
                    </span>
                </button>
            </div>
            <div class="border-t px-4 py-2 text-right">
                <Link
                    href="/settings/notifications"
                    class="text-xs text-primary hover:underline"
                    @click="open = false"
                    >Notification preferences</Link
                >
            </div>
        </PopoverContent>
    </Popover>
</template>
