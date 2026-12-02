<script setup lang="ts">
type Props = { tags: App.Data.TagData[] };

const props = defineProps<Props>();
</script>

<template>
    <div v-if="props.tags.length > 0" class="flex flex-wrap gap-1">
        <span
            v-for="tag in props.tags"
            :key="tag.id"
            class="rounded-full bg-muted px-1.5 py-0.5 text-[11px] leading-none text-muted-foreground"
        >
            {{ tag.name }}
        </span>
    </div>
</template>
