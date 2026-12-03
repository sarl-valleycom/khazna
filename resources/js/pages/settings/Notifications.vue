<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Notification settings', href: '/settings/notifications' },
        ],
    },
});

type Type = {
    value: string;
    label: string;
    description: string;
    inApp: boolean;
    digest: boolean;
};

const props = defineProps<{ types: Type[]; hasEmail: boolean }>();

const form = useForm({
    preferences: Object.fromEntries(
        props.types.map((type) => [
            type.value,
            { in_app: type.inApp, digest: type.digest },
        ]),
    ) as Record<string, { in_app: boolean; digest: boolean }>,
});

function submit() {
    form.patch('/settings/notifications', { preserveScroll: true });
}
</script>

<template>
    <Head title="Notification settings" />

    <h1 class="sr-only">Notification settings</h1>

    <div class="space-y-6">
        <Heading
            variant="small"
            title="Notifications"
            description="Choose what reaches you in the bell and in the daily email at 07:30. The email is sent only on days with something in it."
        />

        <p v-if="!props.hasEmail" class="text-sm text-destructive">
            Your account has no email address, so no digest can reach you.
        </p>

        <form class="space-y-4" @submit.prevent="submit">
            <div class="overflow-hidden rounded-xl border">
                <table class="w-full text-sm">
                    <thead class="bg-muted/50 text-left">
                        <tr>
                            <th class="px-4 py-2 font-medium">Type</th>
                            <th class="w-20 px-2 py-2 text-center font-medium">
                                Bell
                            </th>
                            <th class="w-24 px-2 py-2 text-center font-medium">
                                Daily email
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y">
                        <tr v-for="type in props.types" :key="type.value">
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ type.label }}</p>
                                <p class="text-xs text-muted-foreground">
                                    {{ type.description }}
                                </p>
                            </td>
                            <td class="px-2 py-3 text-center">
                                <Checkbox
                                    v-model="
                                        form.preferences[type.value].in_app
                                    "
                                    :aria-label="`${type.label} in the bell`"
                                />
                            </td>
                            <td class="px-2 py-3 text-center">
                                <Checkbox
                                    v-model="
                                        form.preferences[type.value].digest
                                    "
                                    :aria-label="`${type.label} in the daily email`"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Button type="submit" :disabled="form.processing">
                {{ form.processing ? 'Saving…' : 'Save preferences' }}
            </Button>
        </form>
    </div>
</template>
