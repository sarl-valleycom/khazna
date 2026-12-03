<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { CheckCircle2, Circle } from '@lucide/vue';
import { computed } from 'vue';
import EmptyState from '@/components/kit/EmptyState.vue';
import PageHeader from '@/components/kit/PageHeader.vue';
import { Card, CardContent } from '@/components/ui/card';
import { formatDate, formatDateTime } from '@/lib/format';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Vault access log', href: '/vault/access-log' }],
    },
});

/**
 * VLT-14: every secret this person knew in the last 12 months: revealed, or typed in by them
 * (added or changed). A line is done once someone else changed the secret after the last
 * time they saw or set it, or once it was removed.
 */
type Row = {
    id: number;
    label: string;
    kind: string;
    clientId: number;
    client: string | null;
    serviceId: number | null;
    service: string | null;
    reveals: number;
    typed: number;
    lastKnownAt: string;
    rotatedAt: string | null;
    removed: boolean;
    done: boolean;
};
type Props = {
    person: { id: number; name: string; active: boolean; hasAccess: boolean };
    rows: Row[];
};

const props = defineProps<Props>();
const left = computed(() => props.rows.filter((row) => !row.done).length);

function known(row: Row): string {
    const parts: string[] = [];

    if (row.reveals > 0) {
        parts.push(
            row.reveals === 1
                ? 'Revealed once'
                : `Revealed ${row.reveals} times`,
        );
    }

    if (row.typed > 0) {
        parts.push(parts.length ? 'set by them' : 'Set by them');
    }

    return parts.join(', ');
}

function where(row: Row): string {
    return row.serviceId !== null
        ? `/services/${row.serviceId}?tab=credentials`
        : `/clients/${row.clientId}?tab=credentials`;
}
</script>

<template>
    <Head :title="`Vault offboarding: ${props.person.name}`" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            :title="`Secrets ${props.person.name} saw`"
            :description="
                props.person.hasAccess
                    ? `${props.person.name} still has vault access. These are the secrets they saw or set in the last 12 months.`
                    : `${props.person.name} no longer has vault access. Change each secret they saw or set in the last 12 months, or remove the credential.`
            "
        />

        <p v-if="props.rows.length" class="text-sm text-muted-foreground">
            {{
                left === 0
                    ? 'All done: every secret was changed or removed.'
                    : `${left} of ${props.rows.length} left to change.`
            }}
        </p>

        <Card>
            <CardContent v-if="props.rows.length" class="p-0">
                <ul class="divide-y">
                    <li
                        v-for="row in props.rows"
                        :key="row.id"
                        class="flex items-start gap-3 p-3"
                    >
                        <CheckCircle2
                            v-if="row.done"
                            class="mt-0.5 size-4 shrink-0 text-success"
                        />
                        <Circle
                            v-else
                            class="mt-0.5 size-4 shrink-0 text-muted-foreground"
                        />
                        <div class="min-w-0 text-sm">
                            <Link
                                v-if="!row.removed"
                                :href="where(row)"
                                class="font-medium hover:underline"
                                >{{ row.label }}</Link
                            >
                            <span v-else class="font-medium">{{
                                row.label
                            }}</span>
                            <span class="text-muted-foreground">
                                · {{ row.kind }} · {{ row.client ?? '—'
                                }}{{ row.service ? `, ${row.service}` : '' }}
                            </span>
                            <p class="text-xs text-muted-foreground">
                                {{ known(row) }}, last
                                {{ formatDateTime(row.lastKnownAt) }}.
                                <template v-if="row.removed">Removed.</template>
                                <template v-else-if="row.done && row.rotatedAt"
                                    >Changed on
                                    {{ formatDate(row.rotatedAt) }}.</template
                                >
                            </p>
                        </div>
                    </li>
                </ul>
            </CardContent>
            <CardContent v-else class="p-0">
                <EmptyState
                    title="Nothing to change"
                    description="They saw or set no secret in the last 12 months."
                />
            </CardContent>
        </Card>
    </div>
</template>
