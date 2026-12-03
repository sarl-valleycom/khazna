<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import ConfirmDialog from '@/components/kit/ConfirmDialog.vue';
import PageHeader from '@/components/kit/PageHeader.vue';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Clients', href: '/clients' },
            { title: 'Data quality', href: '/clients/data-quality' },
        ],
    },
});

type Props = {
    placeholderPhones: Array<{
        phone: string;
        display: string;
        clients: number;
    }>;
    withoutPhone: Array<{
        id: number;
        name: string;
        code: string | null;
        phone: string | null;
    }>;
    withoutContactsCount: number;
    withoutNifCount: number | null;
    duplicates: Array<Array<{ id: number; name: string; code: string | null }>>;
};

const props = defineProps<Props>();

const clearing = ref<{
    phone: string;
    display: string;
    clients: number;
} | null>(null);
const clearOpen = ref(false);
const processing = ref(false);

function clearPhone() {
    if (!clearing.value) {
        return;
    }

    processing.value = true;
    router.post(
        '/clients/data-quality/clear-phone',
        { phone: clearing.value.phone },
        {
            preserveScroll: true,
            onSuccess: () => (clearOpen.value = false),
            onFinish: () => (processing.value = false),
        },
    );
}
</script>

<template>
    <Head title="Data quality" />

    <div class="flex flex-1 flex-col gap-4 p-4">
        <PageHeader
            title="Data quality"
            description="What is missing or doubtful in the client data. Each line links to where it is fixed."
        />

        <Card v-if="props.placeholderPhones.length > 0">
            <CardHeader>
                <CardTitle>Numbers shared by several clients</CardTitle>
                <p class="text-sm text-muted-foreground">
                    The same number on three or more clients was almost
                    certainly typed to fill the form. A missing number is better
                    than a wrong one: it shows up here until the real one is
                    entered.
                </p>
            </CardHeader>
            <CardContent class="p-0">
                <div class="divide-y">
                    <div
                        v-for="item in props.placeholderPhones"
                        :key="item.phone"
                        class="flex items-center justify-between gap-3 p-3 text-sm"
                    >
                        <p>
                            <span class="font-mono">{{ item.display }}</span> ·
                            on {{ item.clients }} clients
                        </p>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="
                                clearing = item;
                                clearOpen = true;
                            "
                            >Remove from all</Button
                        >
                    </div>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-4 sm:grid-cols-3">
            <Link
                href="/clients?missing=phone"
                class="rounded-lg border p-4 hover:bg-muted/40"
            >
                <p class="text-2xl font-semibold">
                    {{ props.withoutPhone.length }}
                </p>
                <p class="text-sm text-muted-foreground">
                    without a real phone number
                </p>
            </Link>
            <Link
                href="/clients?missing=contacts"
                class="rounded-lg border p-4 hover:bg-muted/40"
            >
                <p class="text-2xl font-semibold">
                    {{ props.withoutContactsCount }}
                </p>
                <p class="text-sm text-muted-foreground">
                    without a contact person
                </p>
            </Link>
            <Link
                v-if="props.withoutNifCount !== null"
                href="/clients?missing=nif"
                class="rounded-lg border p-4 hover:bg-muted/40"
            >
                <p class="text-2xl font-semibold">
                    {{ props.withoutNifCount }}
                </p>
                <p class="text-sm text-muted-foreground">
                    companies without a NIF
                </p>
            </Link>
        </div>

        <Card v-if="props.duplicates.length > 0">
            <CardHeader>
                <CardTitle>Possibly entered twice</CardTitle>
                <p class="text-sm text-muted-foreground">
                    Clients whose names are the same once spaces and punctuation
                    are ignored.
                </p>
            </CardHeader>
            <CardContent class="space-y-2 text-sm">
                <p
                    v-for="(group, index) in props.duplicates"
                    :key="index"
                    class="flex flex-wrap gap-2"
                >
                    <Link
                        v-for="client in group"
                        :key="client.id"
                        :href="`/clients/${client.id}`"
                        class="rounded bg-muted px-2 py-0.5 hover:underline"
                    >
                        {{ client.name }}
                        <span class="text-xs text-muted-foreground">{{
                            client.code
                        }}</span>
                    </Link>
                </p>
            </CardContent>
        </Card>
    </div>

    <ConfirmDialog
        v-model:open="clearOpen"
        title="Remove this number"
        :description="`Remove ${clearing?.display ?? ''} from the ${clearing?.clients ?? 0} clients that have it? Each change is recorded on their timeline.`"
        confirm-label="Remove"
        :processing="processing"
        @confirm="clearPhone"
    />
</template>
