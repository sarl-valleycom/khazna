<script setup lang="ts">
import { computed } from 'vue';

type Props = { lifecycle: string; label: string };

const props = defineProps<Props>();

const tone = computed(
    () =>
        ({
            active: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20 dark:bg-emerald-500/10 dark:text-emerald-300',
            former: 'bg-muted text-muted-foreground ring-border',
            prospect:
                'bg-sky-50 text-sky-700 ring-sky-600/20 dark:bg-sky-500/10 dark:text-sky-300',
        })[props.lifecycle] ?? 'bg-muted text-muted-foreground ring-border',
);
</script>

<template>
    <span
        class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset"
        :class="tone"
    >
        {{ props.label }}
    </span>
</template>
