<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useAbilities } from '@/composables/useAbilities';

const page = usePage();
const { can } = useAbilities();

const allItems = [
    { label: 'Sessions', href: '/attendance/sessions' },
    { label: 'Who is working', href: '/attendance/presence' },
    {
        label: 'Corrections',
        href: '/attendance/corrections',
        ability: 'manage-attendance',
    },
    { label: 'Monthly summary', href: '/attendance/summary' },
    { label: 'Holidays', href: '/attendance/holidays' },
    { label: 'Leave', href: '/attendance/leave' },
    { label: 'Settings', href: '/attendance/settings' },
];

// Finance reads attendance but does not decide corrections, so that tab is owner-only.
const items = computed(() =>
    allItems.filter((item) => !item.ability || can(item.ability)),
);

function active(href: string): boolean {
    return page.url.split('?')[0] === href;
}
</script>

<template>
    <nav
        class="flex flex-wrap items-center gap-1 rounded-xl border bg-card p-1"
        aria-label="Attendance"
    >
        <Link
            v-for="item in items"
            :key="item.href"
            :href="item.href"
            class="rounded-lg px-3 py-1.5 text-sm font-medium transition-colors"
            :class="
                active(item.href)
                    ? 'bg-primary text-primary-foreground'
                    : 'text-muted-foreground hover:bg-muted hover:text-foreground'
            "
        >
            {{ item.label }}
        </Link>
    </nav>
</template>
