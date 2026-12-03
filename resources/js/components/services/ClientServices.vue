<script setup lang="ts">
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Plus, Smartphone } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import EmptyState from '@/components/kit/EmptyState.vue';
import StatusBadge from '@/components/kit/StatusBadge.vue';
import ServiceFormDialog from '@/components/services/ServiceFormDialog.vue';
import type { ServiceFormOptions } from '@/components/services/types';
import { formatDate } from '@/lib/format';

/**
 * A client's services (SVC-08): what runs on one domain together (its domain, hosting,
 * email and website), then the apps, then the rest. Ended services are folded away.
 */
type Props = {
    clientId: number;
    services: App.Data.ServiceRowData[];
    form: ServiceFormOptions | null;
};

const props = defineProps<Props>();
const addOpen = ref(false);

// The order inside a domain: what it is, where it runs, what it carries.
const kindOrder: App.Enums.ServiceKind[] = [
    'domain',
    'hosting',
    'email',
    'website',
    'web_app',
    'seo_marketing',
    'maintenance',
    'software',
    'other',
    'android_app',
    'ios_app',
];

const byKind = (a: App.Data.ServiceRowData, b: App.Data.ServiceRowData) =>
    kindOrder.indexOf(a.kind) - kindOrder.indexOf(b.kind) ||
    a.name.localeCompare(b.name);

const live = computed(() =>
    props.services.filter((service) => service.status !== 'ended'),
);
const ended = computed(() =>
    props.services
        .filter((service) => service.status === 'ended')
        .sort((a, b) => (b.endedOn ?? '').localeCompare(a.endedOn ?? '')),
);

const groups = computed(() => {
    const domains = new Map<string, App.Data.ServiceRowData[]>();
    const apps: App.Data.ServiceRowData[] = [];
    const rest: App.Data.ServiceRowData[] = [];

    for (const service of live.value) {
        if (service.hostname) {
            domains.set(service.hostname, [
                ...(domains.get(service.hostname) ?? []),
                service,
            ]);
        } else if (
            service.kind === 'android_app' ||
            service.kind === 'ios_app'
        ) {
            apps.push(service);
        } else {
            rest.push(service);
        }
    }

    return [
        ...[...domains.entries()]
            .sort(([a], [b]) => a.localeCompare(b))
            .map(([hostname, services]) => ({
                key: `host:${hostname}`,
                title: hostname,
                mono: true,
                services: services.sort(byKind),
            })),
        ...(apps.length > 0
            ? [
                  {
                      key: 'apps',
                      title: 'Apps',
                      mono: false,
                      services: apps.sort(byKind),
                  },
              ]
            : []),
        ...(rest.length > 0
            ? [
                  {
                      key: 'rest',
                      title:
                          domains.size + apps.length > 0
                              ? 'Other services'
                              : 'Services',
                      mono: false,
                      services: rest.sort(byKind),
                  },
              ]
            : []),
    ];
});
</script>

<template>
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3">
            <p class="text-sm text-muted-foreground">
                {{ live.length }}
                {{ live.length === 1 ? 'service' : 'services' }} running or on
                the way<template v-if="ended.length > 0"
                    >, {{ ended.length }} ended</template
                >.
            </p>
            <Button v-if="props.form" size="sm" @click="addOpen = true">
                <Plus class="mr-1 size-4" /> Add service
            </Button>
        </div>

        <EmptyState
            v-if="props.services.length === 0"
            title="No services yet"
            description="Domains, hosting, email, websites and apps we run for this client appear here, with who looks after them and what pays for them."
        />

        <section
            v-for="group in groups"
            :key="group.key"
            class="overflow-hidden rounded-lg border"
        >
            <h3
                class="flex items-center gap-2 border-b bg-muted/40 px-4 py-2 text-sm font-medium"
                :class="group.mono ? 'font-mono' : ''"
            >
                <Smartphone v-if="group.key === 'apps'" class="size-4" />
                {{ group.title }}
            </h3>
            <ul class="divide-y">
                <li
                    v-for="service in group.services"
                    :key="service.id"
                    class="flex flex-col gap-1 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between"
                >
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2">
                            <Link
                                :href="`/services/${service.id}`"
                                class="font-medium hover:underline"
                                >{{ service.name }}</Link
                            >
                            <StatusBadge
                                :status="service.status"
                                :labels="{
                                    [service.status]: service.statusLabel,
                                }"
                            />
                            <span
                                v-if="service.isLegacy"
                                class="text-xs text-amber-700 dark:text-amber-400"
                                >to classify</span
                            >
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ service.kindLabel }} · {{ service.reference }}
                            <template v-if="service.identifier">
                                ·
                                <span class="font-mono">{{
                                    service.identifier
                                }}</span></template
                            >
                            · {{ service.managedByLabel }}
                            <template v-if="service.supplierName">
                                · {{ service.supplierName }}</template
                            >
                        </p>
                    </div>
                    <div
                        class="flex shrink-0 flex-wrap gap-x-3 text-xs text-muted-foreground sm:justify-end"
                    >
                        <span v-if="service.paidThrough"
                            >paid through
                            {{ formatDate(service.paidThrough) }}</span
                        >
                        <span>{{
                            service.assigneeName ?? 'Nobody assigned'
                        }}</span>
                    </div>
                </li>
            </ul>
        </section>

        <details v-if="ended.length > 0" class="rounded-lg border">
            <summary
                class="cursor-pointer px-4 py-2 text-sm text-muted-foreground"
            >
                {{ ended.length }} ended
                {{ ended.length === 1 ? 'service' : 'services' }}
            </summary>
            <ul class="divide-y border-t">
                <li
                    v-for="service in ended"
                    :key="service.id"
                    class="flex flex-col gap-1 px-4 py-2 text-sm sm:flex-row sm:items-center sm:justify-between"
                >
                    <Link
                        :href="`/services/${service.id}`"
                        class="text-muted-foreground hover:underline"
                        >{{ service.name }}
                        <span
                            v-if="service.hostname"
                            class="font-mono text-xs"
                            >{{ service.hostname }}</span
                        ></Link
                    >
                    <span class="text-xs text-muted-foreground"
                        >{{ service.endReasonLabel ?? 'Ended' }}
                        <template v-if="service.endedOn">
                            · {{ formatDate(service.endedOn) }}</template
                        ></span
                    >
                </li>
            </ul>
        </details>
    </div>

    <ServiceFormDialog
        v-if="props.form"
        v-model:open="addOpen"
        mode="create"
        :client-id="props.clientId"
        :options="props.form"
    />
</template>
