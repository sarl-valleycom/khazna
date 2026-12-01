<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import LoginCodeController from '@/actions/App/Http/Controllers/Settings/LoginCodeController';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';

export type Props = {
    loginCode: {
        enabled: boolean;
        setAt: string | null;
        /** Only right after the code is made; it is never shown again. */
        newCode: string | null;
    };
};

defineProps<Props>();
</script>

<template>
    <div class="space-y-6">
        <Heading
            variant="small"
            title="Login code"
            description="Log in by typing just a 4-digit code, without your email and password"
        />

        <div
            v-if="loginCode.newCode"
            role="status"
            class="space-y-2 rounded-lg border border-primary/30 bg-primary/5 p-4"
            data-test="new-login-code"
        >
            <p class="text-sm font-medium">Your login code</p>
            <p class="font-mono text-4xl font-semibold tracking-[0.4em]">
                {{ loginCode.newCode }}
            </p>
            <p class="text-sm text-muted-foreground">
                Remember it now: it will not be shown again. If you forget it,
                log in with your email and password and make a new one.
            </p>
        </div>

        <p v-else-if="loginCode.enabled" class="text-sm text-muted-foreground">
            Your login code is on<template v-if="loginCode.setAt"
                >, made {{ loginCode.setAt }}</template
            >. Forgot it? Make a new one; the old code stops working.
        </p>

        <p v-else class="text-sm text-muted-foreground">
            You have no login code yet. The app picks one for you, different
            from everyone else's, and shows it to you once.
        </p>

        <div class="flex flex-wrap items-center gap-3">
            <Form
                v-bind="LoginCodeController.store.form()"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    :disabled="processing"
                    data-test="make-login-code-button"
                >
                    {{ loginCode.enabled ? 'Make a new code' : 'Make my code' }}
                </Button>
            </Form>

            <Form
                v-if="loginCode.enabled"
                v-bind="LoginCodeController.destroy.form()"
                :options="{ preserveScroll: true }"
                v-slot="{ processing }"
            >
                <Button
                    type="submit"
                    variant="outline"
                    :disabled="processing"
                    data-test="remove-login-code-button"
                >
                    Remove code
                </Button>
            </Form>
        </div>
    </div>
</template>
